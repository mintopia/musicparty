<script setup lang="ts">
import {usePage} from '@inertiajs/vue3';
import type {LoadAction} from '@ts-pro/vue-eternal-loading';
import axios from 'axios';
import {computed, nextTick, onBeforeUnmount, ref, shallowRef, watch, watchEffect} from 'vue';
import ScheduleSheet from '@/components/Dashboard/ScheduleSheet.vue';
import {useEcho} from '@/composables/useEcho';
import QueueEmpty from '@/components/Upcoming/QueueEmpty.vue';
import QueueLoader from '@/components/Upcoming/QueueLoader.vue';
import QueueRow from '@/components/Upcoming/QueueRow.vue';
import Toast from '@/components/Toast.vue';
import {createCoalescer} from '@/lib/coalesce';
import {handoffActive} from '@/lib/motionGate';
import {flushHandoff, submitHandoff} from '@/lib/trackHandoff';
import {rememberOwnRequest} from '@/lib/ownRequests';
import {applyQueueUpdate, createVersionGuard, placeItem, sortQueue, upsertItem, withoutItem} from '@/lib/queueEvents';
import {motionEnabled, playFlip, snapshotRows} from '@/lib/springFlip';
import {destroy, index, version as queueVersionCheck} from '@/routes/api/v1/parties/upcomingsongs';
import {store as storeVote} from '@/routes/api/v1/parties/upcomingsongs/vote';
import type {LegacyUpcomingSong, SharedProps} from '@/types';

const props = withDefaults(
    defineProps<{
        party: string;
        canManage?: boolean;
        canDownvote?: boolean;
        timezone?: string;
        initialState: LegacyUpcomingSong[] | null;
        queueVersion?: string | null;
    }>(),
    {canManage: false, canDownvote: false, timezone: 'UTC', queueVersion: null},
);

const currentUserId = usePage<SharedProps>().props.auth?.user?.id ?? null;
const isMine = (song: LegacyUpcomingSong): boolean => currentUserId !== null && song.user_id === currentUserId;

const INITIAL_PAGE_SIZE = 20;
// Follow-up pages restart at page 1 so offsets stay aligned to this size; the overlap with the initial rows is deduped.
const PAGE_SIZE = 50;
const initialCount = props.initialState?.length ?? null;
const listComplete = ref(initialCount !== null && initialCount < INITIAL_PAGE_SIZE);
const page = ref(1);
// Shallow: songs are replaced wholesale, never mutated, so per-song proxies would only slow every sort and read.
const upcoming = shallowRef<LegacyUpcomingSong[]>([]);

watchEffect(() => {
    upcoming.value.filter(isMine).forEach((song) => rememberOwnRequest(song.id));
});
const UNDO_WINDOW_MS = 8000;

type Notice = {kind: 'error' | 'undo' | 'failed'; text: string; name?: string; id?: number};

const notice = ref<Notice | null>(null);
const failedIds = ref(new Set<number>());
const openMenuId = ref<number | null>(null);
const scheduling = ref<LegacyUpcomingSong | null>(null);
const scheduleAnchor = ref<{bottom: number; right: number} | null>(null);
const message = computed(() => notice.value?.text ?? '');
let messageTimer: ReturnType<typeof setTimeout> | null = null;
let pending: {song: LegacyUpcomingSong; timer: ReturnType<typeof setTimeout> | null} | null = null;

function showMessage(text: string): void {
    notice.value = {kind: 'error', text};
    if (messageTimer !== null) {
        clearTimeout(messageTimer);
    }
    messageTimer = setTimeout(() => {
        notice.value = null;
        messageTimer = null;
    }, 5000);
}

function clearNoticeTimer(): void {
    if (messageTimer !== null) {
        clearTimeout(messageTimer);
        messageTimer = null;
    }
}

function openSchedule(song: LegacyUpcomingSong, event?: MouseEvent): void {
    openMenuId.value = null;
    const rect = (event?.currentTarget as HTMLElement | null)?.getBoundingClientRect();
    scheduleAnchor.value = rect ? {bottom: rect.bottom, right: rect.right} : null;
    scheduling.value = song;
}

const isStale = createVersionGuard();
let resyncSequence = 0;
let resyncTimer: ReturnType<typeof setTimeout> | null = null;

const listRef = ref<{$el: HTMLElement} | null>(null);
const queuedChanges: Array<() => void> = [];
let flipping = false;

async function flushChanges(): Promise<void> {
    if (flipping) {
        coalescer.touch();

        return;
    }
    coalescer.cancel();
    const changes = queuedChanges.splice(0);
    const container = listRef.value?.$el;
    if (container === undefined || !motionEnabled()) {
        changes.forEach((change) => change());

        return;
    }
    flipping = true;
    try {
        const before = snapshotRows(container);
        changes.forEach((change) => change());
        await nextTick();
        playFlip(container, before);
    } finally {
        flipping = false;
    }
}

const coalescer = createCoalescer(() => void flushChanges());

function applyChange(change: () => void, immediate = false): void {
    if (!motionEnabled() && queuedChanges.length === 0) {
        change();

        return;
    }
    queuedChanges.push(change);
    if (immediate) {
        void flushChanges();
    } else {
        coalescer.touch();
    }
}

watch(handoffActive, (active) => {
    if (active) {
        void flushChanges();
    }
});

function freezeLeavingRow(element: Element): void {
    const row = element as HTMLElement;
    row.style.inlineSize = `${row.offsetWidth}px`;
    row.style.insetBlockStart = `${row.offsetTop}px`;
    row.style.insetInlineStart = `${row.offsetLeft}px`;
}

// Versions are time-ordered, so a plain string compare keeps the newest one seen.
let knownVersion: string | null = props.queueVersion;

function adoptVersion(version: string | undefined): void {
    if (version !== undefined && (knownVersion === null || version > knownVersion)) {
        knownVersion = version;
    }
}

function applyUpdate(payload: LegacyUpcomingSong & {queue_version?: string}): void {
    flushHandoff();
    if (isStale(payload.id, payload.version)) {
        return;
    }
    adoptVersion(payload.queue_version);
    applyChange(() => {
        upcoming.value = applyQueueUpdate(upcoming.value, payload, listComplete.value);
    });
}

function applyRemoval(payload: {id: number; version?: number; played?: boolean; queue_version?: string}): void {
    if (isStale(payload.id, payload.version)) {
        return;
    }
    adoptVersion(payload.queue_version);
    if (payload.played && upcoming.value[0]?.id === payload.id) {
        submitHandoff('queue', () => removeItem(payload.id));

        return;
    }
    flushHandoff();
    applyChange(() => removeItem(payload.id));
}

function scheduleResync(): void {
    if (resyncTimer !== null) {
        clearTimeout(resyncTimer);
    }
    resyncTimer = setTimeout(() => {
        resyncTimer = null;
        void resync();
    }, 150);
}

function addOrUpdateItem(newItem: LegacyUpcomingSong): void {
    upcoming.value = upsertItem(upcoming.value, newItem);
}

function placeAtPosition(item: LegacyUpcomingSong): void {
    upcoming.value = placeItem(upcoming.value, item);
}

function sortUpcoming(): void {
    const sorted = [...upcoming.value];
    sortQueue(sorted);
    upcoming.value = sorted;
}

function removeItem(id: number): void {
    upcoming.value = withoutItem(upcoming.value, id);
}

async function vote(songId: number, value: number): Promise<void> {
    const route = storeVote({party: props.party, upcomingsong: songId});
    try {
        const response = await axios.request({url: route.url, method: route.method, data: {vote: value}});
        const updated = response.data.data as LegacyUpcomingSong;
        applyChange(() => {
            addOrUpdateItem(updated);
            placeAtPosition(updated);
        }, true);
    } catch (error) {
        if (axios.isAxiosError(error) && [400, 403, 429].includes(error.response?.status ?? 0)) {
            showMessage((error.response?.data as {message: string}).message);
        }
    }
}

function startRemoval(song: LegacyUpcomingSong): void {
    void commitPending();
    openMenuId.value = null;
    failedIds.value.delete(song.id);
    applyChange(() => removeItem(song.id), true);
    clearNoticeTimer();
    notice.value = {kind: 'undo', text: `Removed ${song.name} from the queue.`, name: song.name, id: song.id};
    pending = {song, timer: null};
    armUndoTimer();
}

function armUndoTimer(): void {
    if (pending === null) {
        return;
    }
    if (pending.timer !== null) {
        clearTimeout(pending.timer);
    }
    pending.timer = setTimeout(() => void commitPending(), UNDO_WINDOW_MS);
}

function pauseUndoTimer(): void {
    if (pending?.timer != null) {
        clearTimeout(pending.timer);
        pending.timer = null;
    }
}

function undoRemoval(): void {
    if (pending === null) {
        return;
    }
    const {song, timer} = pending;
    if (timer !== null) {
        clearTimeout(timer);
    }
    pending = null;
    notice.value = null;
    applyChange(() => {
        addOrUpdateItem(song);
        sortUpcoming();
    }, true);
    scheduleResync();
}

async function commitPending(): Promise<void> {
    if (pending === null) {
        return;
    }
    const {song, timer} = pending;
    if (timer !== null) {
        clearTimeout(timer);
    }
    pending = null;
    if (notice.value?.kind === 'undo') {
        notice.value = null;
    }
    const route = destroy({party: props.party, upcomingsong: song.id});
    try {
        await axios.request({url: route.url, method: route.method});
    } catch (error) {
        if (axios.isAxiosError(error) && error.response?.status === 404) {
            return;
        }
        failedIds.value.add(song.id);
        addOrUpdateItem(song);
        sortUpcoming();
        scheduleResync();
        clearNoticeTimer();
        notice.value = {
            kind: 'failed',
            text: `Couldn't remove ${song.name}. It is back in the queue.`,
            name: song.name,
            id: song.id,
        };
    }
}

function retryRemoval(): void {
    const song = upcoming.value.find((candidate) => candidate.id === notice.value?.id);
    if (song !== undefined) {
        startRemoval(song);
        void commitPending();
    }
}

function onNoticeAction(): void {
    if (notice.value?.kind === 'undo') {
        undoRemoval();
    } else if (notice.value?.kind === 'failed') {
        retryRemoval();
    }
}

function dismissNotice(): void {
    if (notice.value?.kind === 'undo') {
        void commitPending();
    }
    notice.value = null;
}

const MAX_RESYNC_ROWS = 200;
let loadInflight: Promise<number> | null = null;

async function fetchPage(
    number: number,
    perPage?: number,
): Promise<{items: LegacyUpcomingSong[]; version: string | undefined}> {
    const params = {page: number, per_page: perPage ?? PAGE_SIZE};
    const response = await axios.get(index(props.party).url, {params});

    return {
        items: response.data.data as LegacyUpcomingSong[],
        version: response.data.queue_version as string | undefined,
    };
}

function loadNextPage(): Promise<number> {
    loadInflight ??= (async () => {
        const sequence = resyncSequence;
        const {items} = await fetchPage(page.value);
        if (sequence === resyncSequence && items.length > 0) {
            page.value += 1;
            const incoming = new Set(items.map((item) => item.id));
            upcoming.value = [...upcoming.value.filter((song) => !incoming.has(song.id)), ...items];
        }
        return items.length;
    })().finally(() => {
        loadInflight = null;
    });

    return loadInflight;
}

async function getPage({loaded, error}: LoadAction): Promise<void> {
    try {
        loaded(await loadNextPage(), PAGE_SIZE);
    } catch {
        error();
    }
}

async function resync(): Promise<void> {
    flushHandoff();
    const sequence = ++resyncSequence;
    const pageCount = Math.min(MAX_RESYNC_ROWS / PAGE_SIZE, Math.max(1, Math.ceil(upcoming.value.length / PAGE_SIZE)));
    const perPage = pageCount * PAGE_SIZE;
    try {
        const {items, version} = await fetchPage(1, perPage);
        if (sequence !== resyncSequence) {
            return;
        }
        knownVersion = version ?? null;
        const votes = new Map(upcoming.value.map((song) => [song.id, song.vote]));
        upcoming.value = items.map((song) => ({...song, vote: votes.get(song.id) ?? song.vote}));
        listComplete.value = items.length < perPage;
        page.value = pageCount + 1;
    } catch {
        if (sequence === resyncSequence) {
            showMessage('Could not refresh the queue.');
        }
    }
}

(props.initialState ?? []).forEach((item) => addOrUpdateItem(item));

function closeMenu(): void {
    openMenuId.value = null;
}

document.addEventListener('click', closeMenu);
onBeforeUnmount(() => document.removeEventListener('click', closeMenu));

const echo = useEcho();
const channel = echo.privateChannel(`party.${props.party}`) as {
    listen<T>(event: string, cb: (payload: T) => void): unknown;
};
channel.listen<LegacyUpcomingSong>('UpcomingSong\\UpdatedEvent', applyUpdate);
channel.listen<{id: number; version?: number; played?: boolean}>('UpcomingSong\\RemovedEvent', applyRemoval);

async function resyncIfChanged(): Promise<void> {
    if (knownVersion !== null) {
        try {
            const response = await axios.get(queueVersionCheck(props.party).url);
            if (response.data.queue_version === knownVersion) {
                return;
            }
        } catch {
            // Version check failed: fall through to a full resync.
        }
    }
    await resync();
}

echo.onReconnect(() => void resyncIfChanged());

onBeforeUnmount(() => {
    coalescer.cancel();
    if (resyncTimer !== null) {
        clearTimeout(resyncTimer);
    }
    clearNoticeTimer();
    void commitPending();
});
</script>
<template>
    <div>
        <div v-if="upcoming.length > 0" class="card queue-card" data-test="queue-card">
            <TransitionGroup
                ref="listRef"
                name="queue"
                :css="!handoffActive"
                tag="div"
                class="list-group list-group-flush"
                @before-leave="freezeLeavingRow"
            >
                <QueueRow
                    v-for="(song, rowIndex) in upcoming"
                    :key="song.id"
                    :song="song"
                    :position="rowIndex + 1"
                    :party="party"
                    :timezone="timezone"
                    :can-manage="canManage"
                    :can-downvote="canDownvote"
                    :is-mine="isMine(song)"
                    :failed="failedIds.has(song.id)"
                    :menu-open="openMenuId === song.id"
                    @vote="(value) => vote(song.id, value)"
                    @schedule="(event) => openSchedule(song, event)"
                    @remove="startRemoval(song)"
                    @toggle-menu="(id) => (openMenuId = openMenuId === id ? null : id)"
                />
            </TransitionGroup>
        </div>
        <div v-if="listComplete && upcoming.length === 0" class="card" data-test="queue-empty">
            <QueueEmpty />
        </div>
        <QueueLoader v-if="!listComplete" :load="getPage" />
        <ScheduleSheet
            v-if="scheduling"
            :key="scheduling.id"
            :title="`Schedule ${scheduling.name}`"
            :party="party"
            :song="scheduling.id"
            :timezone="timezone"
            :scheduled-for="scheduling.scheduled_for"
            :anchor="scheduleAnchor"
            @saved="resync"
            @close="scheduling = null"
        />
        <Toast
            :message="message"
            :variant="notice?.kind === 'undo' ? 'dark' : 'danger'"
            :action-label="notice?.kind === 'undo' ? 'Undo' : notice?.kind === 'failed' ? 'Retry' : undefined"
            data-test="queue-toast"
            @action="onNoticeAction"
            @dismiss="dismissNotice"
            @focusin="pauseUndoTimer"
            @focusout="armUndoTimer"
        >
            <template v-if="notice?.name">
                {{ notice.kind === 'undo' ? 'Removed' : "Couldn't remove" }} <b>{{ notice.name }}</b
                >{{ notice.kind === 'undo' ? ' from the Queue.' : '. It is back in the Queue.' }}
            </template>
            <template v-else>{{ message }}</template>
        </Toast>
    </div>
</template>

<style scoped>
.queue-card {
    border: 0;
    box-shadow: none;
    background: transparent;
}

.list-group-flush > .mp-qrow {
    border: 0;
    border-top: 1px solid var(--tblr-border-color);
    border-radius: 0;
    background: transparent;
}

.list-group-flush > .mp-qrow:first-child {
    border-top: 0;
}

.list-group-flush > .mp-qrow.is-mine {
    background: color-mix(in oklab, var(--tblr-primary) 6%, transparent);
    border-radius: 10px;
    border-color: transparent;
}

.list-group-flush > .mp-qrow.is-mine + .mp-qrow {
    border-top-color: transparent;
}

.list-group-flush {
    position: relative;
}

.list-group-flush > .mp-qrow {
    position: relative;
}

.queue-enter-active,
.queue-leave-active {
    transition:
        opacity 0.25s ease,
        transform 0.25s ease;
}

.queue-leave-active {
    position: absolute !important;
}

.queue-enter-from,
.queue-leave-to {
    opacity: 0;
    transform: translateX(30px);
}

@media (prefers-reduced-motion: reduce) {
    .queue-enter-active,
    .queue-leave-active {
        transition: none;
    }
}
</style>
