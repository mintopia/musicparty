<script setup lang="ts">
import {computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch} from 'vue';
import {errorCode, fetchDevices, reloadDashboard, transferPlayback} from '@/lib/dashboard';
import type {DashboardDevice} from '@/types';

const props = withDefaults(
    defineProps<{
        code: string;
        device: {id: string | null; name: string | null};
        playerLabel: string;
        playing: boolean;
        devices: DashboardDevice[];
        interactive?: boolean;
    }>(),
    {interactive: false},
);

const menuId = `device-menu-${useId()}`;
const root = ref<HTMLElement | null>(null);
const toggle = ref<HTMLButtonElement | null>(null);
const menu = ref<HTMLElement | null>(null);
const open = ref(false);
const busy = ref(false);
const refreshing = ref(false);
const error = ref<string | null>(null);
const devices = ref<DashboardDevice[]>(props.devices);

watch(
    () => props.devices,
    (next) => {
        devices.value = next;
    },
);

const currentName = computed(() => props.device.name ?? 'No device');
const currentDevice = computed(
    () =>
        devices.value.find((candidate) => props.device.id !== null && candidate.id === props.device.id) ??
        devices.value.find((candidate) => candidate.name === props.device.name) ??
        null,
);
const currentIcon = computed(
    () => currentDevice.value?.icon ?? (props.playerLabel === 'Web Player' ? 'ti-device-laptop' : 'ti-device-speaker'),
);
const others = computed(() => devices.value.filter((candidate) => candidate !== currentDevice.value));
const deviceType = computed(
    () => currentDevice.value?.type ?? (props.playerLabel === 'Web Player' ? 'Web Player' : null),
);
const chipSub = computed(
    () => `${props.playing ? 'Playing' : 'Paused'}${deviceType.value ? ` · ${deviceType.value}` : ''}`,
);
const hint = computed(() =>
    props.playing
        ? 'Playback moves to the device you pick.'
        : 'The party moves to the device you pick. Press play to start it there.',
);

function items(): HTMLElement[] {
    return Array.from(menu.value?.querySelectorAll<HTMLElement>('[role="menuitem"]:not([disabled])') ?? []);
}

async function focusFirst(): Promise<void> {
    await nextTick();
    (items()[0] ?? menu.value)?.focus();
}

async function refresh(): Promise<void> {
    refreshing.value = true;
    error.value = null;
    try {
        devices.value = await fetchDevices(props.code);
    } catch (failure) {
        error.value = errorCode(failure).message;
    } finally {
        refreshing.value = false;
    }
}

function close(returnFocus: boolean): void {
    open.value = false;
    if (returnFocus) {
        void nextTick(() => toggle.value?.focus());
    }
}

async function openMenu(): Promise<void> {
    open.value = true;
    error.value = null;
    await focusFirst();
    await refresh();
}

function onToggle(): void {
    if (open.value) {
        close(false);
        return;
    }
    void openMenu();
}

async function pick(device: DashboardDevice): Promise<void> {
    if (device.id === null || device.isRestricted || busy.value) {
        return;
    }
    busy.value = true;
    error.value = null;
    try {
        await transferPlayback(props.code, device.id);
        close(true);
        reloadDashboard();
    } catch (failure) {
        const result = errorCode(failure);
        error.value = result.message;
        if (result.code === 'device_not_found') {
            void refresh();
        }
    } finally {
        busy.value = false;
    }
}

function onMenuKeydown(event: KeyboardEvent): void {
    const focusable = items();
    const index = focusable.indexOf(document.activeElement as HTMLElement);
    const move = (target: number): void => {
        event.preventDefault();
        focusable[(target + focusable.length) % focusable.length]?.focus();
    };
    switch (event.key) {
        case 'ArrowDown':
            move(index + 1);
            break;
        case 'ArrowUp':
            move(index < 0 ? -1 : index - 1);
            break;
        case 'Home':
            move(0);
            break;
        case 'End':
            move(-1);
            break;
        case 'Tab':
            close(false);
            break;
    }
}

function onRootKeydown(event: KeyboardEvent): void {
    if (event.key === ' ' || event.code === 'Space') {
        event.stopPropagation();
    }
    if (event.key === 'Escape' && open.value) {
        event.stopPropagation();
        close(true);
    }
}

function onDocumentClick(event: MouseEvent): void {
    if (open.value && root.value && !root.value.contains(event.target as Node)) {
        close(false);
    }
}

onMounted(() => document.addEventListener('click', onDocumentClick));
onBeforeUnmount(() => document.removeEventListener('click', onDocumentClick));
</script>

<template>
    <div ref="root" class="dmenu" data-test="device-menu-root" @keydown="onRootKeydown">
        <button
            v-if="interactive"
            ref="toggle"
            type="button"
            class="devchip"
            aria-haspopup="menu"
            :aria-expanded="open"
            :aria-controls="open ? menuId : undefined"
            data-test="device-chip"
            @click="onToggle"
        >
            <i class="ti" :class="currentIcon" aria-hidden="true"></i>
            <span class="devchip-text">
                <span class="nm" data-test="device-name">{{ currentName }}</span>
                <span class="sub" data-test="device-sub">{{ chipSub }}</span>
            </span>
            <i class="ti ti-chevron-up chev" aria-hidden="true"></i>
        </button>
        <div v-else class="devchip is-static" data-test="device-chip-static">
            <i class="ti" :class="currentIcon" aria-hidden="true"></i>
            <span class="devchip-text">
                <span class="nm" data-test="device-name">{{ currentName }}</span>
                <span class="sub" data-test="device-sub">{{ chipSub }}</span>
            </span>
        </div>

        <div
            v-if="interactive && open"
            :id="menuId"
            ref="menu"
            class="dm"
            role="menu"
            aria-label="Playback device"
            tabindex="-1"
            data-test="device-menu"
            @keydown="onMenuKeydown"
        >
            <div class="curdev" :class="{live: playing}" role="presentation" data-test="device-current">
                <i class="ti" :class="currentIcon" aria-hidden="true"></i>
                <span class="curdev-text">
                    <span class="lbl cur-lbl">Current device</span>
                    <span class="nm">{{ currentName }}</span>
                    <span class="sub">
                        <span v-if="playing" class="mp-eq" aria-hidden="true"><i></i><i></i><i></i></span>
                        {{ chipSub }}
                    </span>
                </span>
            </div>
            <div class="lblrow" role="presentation">
                <span class="lbl">Select another device</span>
                <button
                    type="button"
                    role="menuitem"
                    class="iconbtn"
                    aria-label="Refresh devices"
                    :disabled="refreshing || busy"
                    data-test="refresh-devices"
                    @click="refresh"
                >
                    <span v-if="refreshing" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                    <i v-else class="ti ti-refresh" aria-hidden="true"></i>
                </button>
            </div>
            <div class="devs" role="presentation">
                <button
                    v-for="candidate in others"
                    :key="candidate.id ?? candidate.name"
                    type="button"
                    role="menuitem"
                    class="dev"
                    :class="{off: candidate.isRestricted}"
                    :disabled="candidate.isRestricted || busy"
                    :data-test="`device-option-${candidate.id}`"
                    @click="pick(candidate)"
                >
                    <i class="ti" :class="candidate.icon" aria-hidden="true"></i>
                    <span class="dev-text">
                        <span class="nm">{{ candidate.name }}</span>
                        <span class="sub">{{
                            candidate.isRestricted ? `Can't be controlled remotely` : candidate.type || 'Device'
                        }}</span>
                    </span>
                    <span class="go" aria-hidden="true"><i class="ti ti-player-play-filled"></i></span>
                </button>
                <p v-if="others.length === 0 && !refreshing" class="none" data-test="no-other-devices">
                    No other devices found. Open Spotify on one, then refresh.
                </p>
            </div>
            <p class="hint" data-test="device-hint">{{ hint }}</p>
            <p v-if="error" class="err" role="alert" data-test="device-error">{{ error }}</p>
        </div>
    </div>
</template>

<style scoped>
.dmenu {
    position: relative;
    justify-self: start;
    min-width: 0;
    max-width: 100%;
}
.devchip {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    max-width: 100%;
    min-width: 0;
    padding: 6px 10px 6px var(--mp-space-2);
    border-radius: 10px;
    border: 1px solid var(--mp-deck-border-strong);
    background: var(--mp-deck-raised);
    color: var(--mp-deck-text);
    text-align: left;
    font: inherit;
}
button.devchip {
    cursor: pointer;
}
button.devchip:hover {
    background: var(--mp-deck-raised-hover);
}
.devchip:focus-visible,
.dev:focus-visible,
.iconbtn:focus-visible {
    outline: 2px solid var(--mp-deck-focus);
    outline-offset: 2px;
}
.devchip.is-static {
    padding-inline-end: var(--mp-space-3);
}
.devchip > .ti:first-child {
    font-size: 1.3rem;
    color: var(--mp-deck-muted);
}
.devchip-text {
    display: grid;
    flex: 0 1 auto;
    min-width: 0;
}
.devchip > .ti {
    flex: none;
}
.devchip .nm {
    font-weight: 600;
    font-size: 0.8125rem;
    line-height: 1.15;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.devchip .sub {
    font-size: 0.72rem;
    color: var(--mp-deck-muted);
    line-height: 1.15;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.chev {
    font-size: 0.8rem;
    opacity: 0.7;
    margin-inline-start: 2px;
}

.dm {
    position: absolute;
    z-index: 5;
    inset-inline-start: 0;
    inset-block-end: calc(100% + 12px);
    width: 320px;
    padding: 10px;
    border-radius: var(--mp-radius-tile);
    background: var(--mp-deck-menu);
    border: 1px solid var(--mp-deck-border-strong);
    box-shadow: 0 16px 40px var(--mp-deck-shadow);
    color: var(--mp-deck-text);
}
.dm:focus {
    outline: none;
}
.lbl {
    font-size: 0.72rem;
    color: var(--mp-deck-muted);
    text-transform: uppercase;
    letter-spacing: 0.06em;
    font-weight: 600;
}
.curdev {
    display: flex;
    align-items: center;
    gap: var(--mp-space-3);
    padding: 10px;
    margin-block-end: 10px;
    border-radius: 10px;
    background: var(--mp-deck-raised);
}
.curdev > .ti {
    font-size: 1.6rem;
    color: var(--mp-deck-muted);
}
.curdev.live > .ti {
    color: var(--mp-deck-accent-live);
}
.curdev-text {
    display: grid;
    min-width: 0;
}
.cur-lbl {
    font-size: 0.65rem;
}
.curdev .nm {
    font-weight: 650;
    font-size: 0.95rem;
}
.curdev .sub {
    display: flex;
    align-items: center;
    gap: 5px;
    font-size: 0.75rem;
    color: var(--mp-deck-muted);
}
.curdev.live .sub {
    color: var(--mp-deck-live-text);
}
.curdev .mp-eq {
    block-size: 9px;
    gap: 2px;
}
.curdev .mp-eq > i {
    inline-size: 3px;
}
.lblrow {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 2px var(--mp-space-1) var(--mp-space-2);
}
.iconbtn {
    display: inline-grid;
    place-items: center;
    width: 28px;
    height: 28px;
    border-radius: var(--mp-radius);
    border: 0;
    background: transparent;
    color: var(--mp-deck-muted);
    font-size: 1rem;
}
.iconbtn:hover:not(:disabled) {
    background: var(--mp-deck-raised);
    color: var(--mp-deck-text);
}
.devs {
    display: grid;
    gap: var(--mp-space-1);
}
.dev {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 7px var(--mp-space-2);
    border-radius: var(--mp-radius-control);
    border: 1px solid transparent;
    background: transparent;
    color: var(--mp-deck-text);
    text-align: left;
    font: inherit;
}
.dev:hover:not(:disabled),
.dev:focus-visible {
    background: var(--mp-deck-raised);
}
.dev > .ti {
    font-size: 1.25rem;
    color: var(--mp-deck-muted);
}
.dev-text {
    display: grid;
    min-width: 0;
}
.dev .nm {
    font-weight: 550;
    font-size: 0.875rem;
    line-height: 1.2;
}
.dev .sub {
    font-size: 0.75rem;
    color: var(--mp-deck-muted);
}
.dev .go {
    margin-inline-start: auto;
    display: inline-grid;
    place-items: center;
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background: var(--tblr-primary);
    font-size: 0.9rem;
    color: var(--mp-deck-text);
    opacity: 0;
}
.dev:hover:not(:disabled) .go,
.dev:focus-visible .go {
    opacity: 1;
}
.dev.off {
    opacity: 0.45;
}
.dev:disabled {
    cursor: not-allowed;
}
.none,
.hint {
    margin: var(--mp-space-2) var(--mp-space-2) 2px;
    font-size: 0.72rem;
    color: var(--mp-deck-muted);
}
.err {
    margin: var(--mp-space-2) var(--mp-space-2) 2px;
    font-size: 0.78rem;
    color: var(--mp-deck-accent-danger);
}
@media (max-width: 700px) {
    .dm {
        inset-inline-start: -8px;
        width: calc(100cqw + 16px);
    }
}
</style>
