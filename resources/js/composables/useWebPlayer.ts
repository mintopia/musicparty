import {router} from '@inertiajs/vue3';
import axios from 'axios';
import {computed, onBeforeUnmount, onMounted, ref} from 'vue';
import {useEcho} from '@/composables/useEcho';
import {useTicker} from '@/composables/useProgress';
import {useTransportShortcuts} from '@/composables/useTransportShortcuts';
import type {SpotifyGlobal, SpotifyPlayer, SpotifyState, SpotifyTrack, WhisperChannel} from '@/lib/spotifyPlayer';
import type {PlayerErrorKind} from '@/composables/useWebPlayerChecks';

const SDK_URL = 'https://sdk.scdn.co/spotify-player.js';
const REPEAT_MODES = ['off', 'context', 'track'] as const;
const MAX_RECONNECT_DELAY_MS = 30000;
export const WEB_PLAYER_KEEPALIVE_MS = 8000;
export const WEB_PLAYER_STATE_COALESCE_MS = 300;

export type WebPlayerOptions = {
    partyCode: string;
    tokenUrl: string;
    activateUrl: string;
    previousUrl: string;
    deviceName: string;
    leaveUrl: string;
};

function wantsAutoplay(): boolean {
    const value = new URLSearchParams(window.location.search).get('autoplay');

    return value !== null && !['0', 'false'].includes(value.toLowerCase());
}

export function useWebPlayer(props: WebPlayerOptions) {
    const status = ref('Connecting...');
    const error = ref<string | null>(null);
    const errorKind = ref<PlayerErrorKind>('generic');
    const track = ref<SpotifyTrack | null>(null);
    const paused = ref(true);
    const position = ref(0);
    const duration = ref(0);
    const autoplayBlocked = ref(false);
    const autoplayNote = ref(false);
    const takenOver = ref(false);
    const active = ref(false);
    const deviceReady = ref(false);
    const tokenOk = ref(false);
    const lastUpdateAt = ref<number | null>(null);
    const positionStamp = ref(Date.now());

    const artists = computed(() => track.value?.artists.map((artist) => artist.name).join(', ') ?? '');
    const art = computed(() => track.value?.album?.images?.[0]?.url ?? null);
    const now = useTicker(
        () => track.value !== null && !paused.value,
        () => positionStamp.value,
    );
    const livePosition = computed(() => {
        if (paused.value || track.value === null) {
            return position.value;
        }

        return Math.min(duration.value, position.value + Math.max(0, now.value - positionStamp.value));
    });
    const seekPercent = computed(() =>
        duration.value > 0 ? Math.min(100, (livePosition.value / duration.value) * 100) : 0,
    );
    const showTransport = computed(() => !takenOver.value && (error.value === null || deviceReady.value));

    const instanceId = Math.random().toString(36).slice(2);
    let claimedAt = Date.now();
    let currentToken = '';
    let deviceId: string | null = null;
    let player: SpotifyPlayer | null = null;
    let reconnectAttempts = 0;
    let authFailures = 0;
    let reconnectTimer: ReturnType<typeof setTimeout> | null = null;
    let keepaliveTimer: ReturnType<typeof setInterval> | null = null;
    let coalesceTimer: ReturnType<typeof setTimeout> | null = null;
    let pendingState: Record<string, unknown> | null = null;
    let disposed = false;
    const attachedEvents: string[] = [];
    const autoplayRequested = wantsAutoplay();
    let autoplayAttempted = false;

    const channel = useEcho().privateChannel(`webplayer.${props.partyCode}`) as WhisperChannel;

    channel.listen('.WebPlayerTokenRefreshed', () => {
        void fetchToken();
    });

    function claim(): void {
        channel.whisper('claim', {instanceId, claimedAt});
    }

    function stopKeepalive(): void {
        if (keepaliveTimer !== null) {
            clearInterval(keepaliveTimer);
            keepaliveTimer = null;
        }
    }

    async function keepalive(): Promise<void> {
        if (player === null || takenOver.value || !deviceReady.value) {
            return;
        }
        onStateChanged(await player.getCurrentState());
    }

    function pushState(frame: Record<string, unknown>): void {
        if (coalesceTimer === null) {
            channel.whisper('state', frame);
        } else {
            pendingState = frame;
            clearTimeout(coalesceTimer);
        }
        coalesceTimer = setTimeout(flushState, WEB_PLAYER_STATE_COALESCE_MS);
    }

    function flushState(): void {
        coalesceTimer = null;
        if (pendingState !== null && !takenOver.value && !disposed) {
            channel.whisper('state', pendingState);
        }
        pendingState = null;
    }

    function dropPendingState(): void {
        if (coalesceTimer !== null) {
            clearTimeout(coalesceTimer);
            coalesceTimer = null;
        }
        pendingState = null;
    }

    function startKeepalive(): void {
        stopKeepalive();
        keepaliveTimer = setInterval(() => void keepalive(), WEB_PLAYER_KEEPALIVE_MS);
    }

    function takeOver(): void {
        stopKeepalive();
        dropPendingState();
        takenOver.value = true;
        active.value = false;
        deviceReady.value = false;
        status.value = 'Taken over elsewhere';
        if (reconnectTimer !== null) {
            clearTimeout(reconnectTimer);
            reconnectTimer = null;
        }
        player?.disconnect();
    }

    channel.listenForWhisper<{instanceId: string; claimedAt: number}>('claim', (payload) => {
        if (takenOver.value || payload.instanceId === instanceId) {
            return;
        }
        const newer =
            payload.claimedAt > claimedAt || (payload.claimedAt === claimedAt && payload.instanceId > instanceId);
        if (newer) {
            takeOver();
        } else {
            claim();
        }
    });

    function command(action: (sdk: SpotifyPlayer) => Promise<void>): void {
        if (player !== null && !takenOver.value) {
            void action(player);
        }
    }

    channel.listen('.play', () => command(resumeCurrent));
    channel.listen('.pause', () => command((sdk) => sdk.pause()));
    channel.listen('.next', () => command((sdk) => sdk.nextTrack()));
    channel.listen<{position_ms: number}>('.seek', (payload) => command((sdk) => sdk.seek(payload.position_ms)));

    function useThisTab(): void {
        takenOver.value = false;
        status.value = 'Connecting...';
        claimedAt = Date.now();
        reconnectAttempts = 0;
        player = null;
        void fetchToken().then((ok) => {
            if (disposed) {
                return;
            }
            if (ok) {
                createPlayer();
            } else {
                failToken();
            }
        });
    }

    function fail(message: string, kind: PlayerErrorKind = 'generic'): void {
        error.value = message;
        errorKind.value = kind;
        deviceReady.value = deviceReady.value && kind === 'generic';
        status.value = 'Unavailable';
        active.value = false;
    }

    let tokenRejected = false;

    function failToken(): void {
        if (tokenRejected) {
            fail('Spotify needs re-linking.', 'login');
        } else {
            fail('Could not fetch a Spotify access token.');
        }
    }

    async function fetchToken(): Promise<boolean> {
        try {
            const response = await axios.get<{accessToken: string}>(props.tokenUrl);
            currentToken = response.data.accessToken;
            tokenOk.value = true;

            return true;
        } catch (caught) {
            const code = (caught as {response?: {status?: number}}).response?.status;
            tokenRejected = code === 401 || code === 404 || code === 409;
            tokenOk.value = false;

            return false;
        }
    }

    async function reconnect(): Promise<void> {
        reconnectTimer = null;
        if (takenOver.value || player === null) {
            return;
        }
        const fetched = await fetchToken();
        if (disposed) {
            return;
        }
        if (!fetched) {
            if (tokenRejected) {
                failToken();
            } else {
                scheduleReconnect();
            }

            return;
        }
        player.disconnect();
        void player.connect();
    }

    function scheduleReconnect(): void {
        if (takenOver.value || reconnectTimer !== null) {
            return;
        }
        const delay = Math.min(MAX_RECONNECT_DELAY_MS, 1000 * 2 ** reconnectAttempts);
        reconnectAttempts++;
        reconnectTimer = setTimeout(() => void reconnect(), delay);
    }

    function onStateChanged(state: SpotifyState | null): void {
        if (state === null || takenOver.value) {
            return;
        }
        const current = state.track_window.current_track;
        track.value = current;
        paused.value = state.paused;
        position.value = state.position;
        duration.value = state.duration;
        positionStamp.value = Date.now();
        lastUpdateAt.value = Date.now();
        if (!state.paused) {
            autoplayBlocked.value = false;
            autoplayNote.value = false;
        }
        pushState({
            uri: current.uri,
            paused: state.paused,
            position: state.position,
            duration: state.duration,
            timestamp: state.timestamp,
            shuffle: state.shuffle,
            repeat: REPEAT_MODES[state.repeat_mode] ?? 'off',
            deviceId,
            next: state.track_window.next_tracks[0]?.uri ?? null,
        });
    }

    function createPlayer(): void {
        if (takenOver.value || disposed || player !== null) {
            return;
        }
        const spotify = (window as unknown as {Spotify: SpotifyGlobal}).Spotify;
        player = new spotify.Player({
            name: props.deviceName,
            getOAuthToken: (cb) => cb(currentToken),
            volume: 0.5,
        });
        const sdk = player;
        const listen = (event: string, cb: (payload: never) => void): void => {
            attachedEvents.push(event);
            sdk.addListener(event, cb);
        };
        listen('ready', ({device_id}: {device_id: string}) => {
            deviceId = device_id;
            status.value = 'Ready';
            error.value = null;
            active.value = true;
            deviceReady.value = true;
            reconnectAttempts = 0;
            authFailures = 0;
            startKeepalive();
            claim();
            if (autoplayRequested && !autoplayAttempted) {
                autoplayAttempted = true;
                if (track.value === null || paused.value) {
                    void startPlayback();
                }
            }
        });
        listen('not_ready', () => {
            stopKeepalive();
            deviceReady.value = false;
            status.value = 'Device offline';
            scheduleReconnect();
        });
        listen('authentication_error', () => {
            authFailures++;
            if (authFailures > 1) {
                fail('Spotify no longer accepts the saved login.', 'login');

                return;
            }
            status.value = 'Refreshing session...';
            scheduleReconnect();
        });
        listen('autoplay_failed', () => {
            autoplayBlocked.value = true;
            autoplayNote.value = autoplayAttempted;
        });
        listen('account_error', ({message}: {message: string}) => fail(message, 'premium'));
        listen('initialization_error', ({message}: {message: string}) => fail(message));
        listen('player_state_changed', onStateChanged);
        void player.connect();
    }

    function loadSdk(): void {
        (window as unknown as {onSpotifyWebPlaybackSDKReady?: () => void}).onSpotifyWebPlaybackSDKReady = createPlayer;
        if (document.querySelector(`script[src="${SDK_URL}"]`) !== null) {
            if ((window as unknown as {Spotify?: SpotifyGlobal}).Spotify) {
                createPlayer();
            }
            return;
        }
        const script = document.createElement('script');
        script.src = SDK_URL;
        script.async = true;
        document.body.appendChild(script);
    }

    async function activateOnServer(): Promise<void> {
        if (deviceId === null) {
            return;
        }
        try {
            await axios.post(props.activateUrl, {device_id: deviceId});
        } catch (caught) {
            if ((caught as {response?: {status?: number}}).response?.status === 409) {
                fail('Spotify needs re-linking.', 'login');
            } else {
                fail('Could not start playback.');
            }
        }
    }

    async function previousTrack(): Promise<void> {
        try {
            await axios.post(props.previousUrl);
        } catch {
            fail('Could not go back.');
        }
    }

    async function resumeCurrent(sdk: SpotifyPlayer): Promise<void> {
        if ((await sdk.getCurrentState()) === null) {
            await activateOnServer();

            return;
        }
        await sdk.resume();
    }

    async function startPlayback(): Promise<void> {
        await player?.activateElement();
        if (track.value === null) {
            await activateOnServer();

            return;
        }
        if (paused.value && player !== null) {
            await resumeCurrent(player);

            return;
        }
        await player?.togglePlay();
    }

    async function resumePlayback(): Promise<void> {
        await player?.activateElement();
        if (player !== null) {
            await resumeCurrent(player);
        }
        autoplayBlocked.value = false;
    }

    function seekTo(event: Event): void {
        command((sdk) => sdk.seek(Number((event.target as HTMLInputElement).value)));
    }

    function togglePlayback(): void {
        if (showTransport.value) {
            void startPlayback();
        }
    }

    useTransportShortcuts(
        {
            toggle: togglePlayback,
            next: () => command((sdk) => sdk.nextTrack()),
            previous: () => void previousTrack(),
        },
        () => !takenOver.value,
    );

    function warnBeforeUnload(event: BeforeUnloadEvent): void {
        if (active.value) {
            event.preventDefault();
            event.returnValue = '';
        }
    }

    let removeNavigationGuard: (() => void) | null = null;
    const leavePromptOpen = ref(false);
    let pendingLeave: (() => void) | null = null;
    let leaveConfirmed = false;
    let sentinels = 0;
    let afterStepBack: (() => void) | null = null;

    function visitAfterConfirm(url: string | URL, options: Parameters<typeof router.visit>[1]): () => void {
        return () => {
            leaveConfirmed = true;
            router.visit(url, options);
        };
    }

    function askToLeave(leave: () => void): void {
        pendingLeave = leave;
        leavePromptOpen.value = true;
    }

    function requestLeave(): void {
        askToLeave(() => {
            const hasEntryBefore = window.history.length > sentinels + 1;
            afterStepBack = () => {
                leaveConfirmed = true;
                router.visit(props.leaveUrl, {replace: !hasEntryBefore});
            };
            window.history.go(-(hasEntryBefore ? sentinels + 1 : sentinels));
        });
    }

    function confirmLeave(): void {
        const leave = pendingLeave;
        pendingLeave = null;
        leave?.();
    }

    function stayOnPage(): void {
        pendingLeave = null;
    }

    function onPopState(event: PopStateEvent): void {
        event.stopImmediatePropagation();
        if (afterStepBack !== null) {
            const next = afterStepBack;
            afterStepBack = null;
            window.removeEventListener('popstate', onPopState, true);
            next();

            return;
        }
        if (!active.value) {
            window.removeEventListener('popstate', onPopState, true);
            history.go(-1);

            return;
        }
        history.pushState(history.state, '', window.location.href);
        sentinels++;
        askToLeave(() => {
            window.removeEventListener('popstate', onPopState, true);
            history.go(-(sentinels + 1));
        });
    }

    onMounted(async () => {
        window.addEventListener('beforeunload', warnBeforeUnload);
        history.pushState(history.state, '', window.location.href);
        sentinels = 1;
        window.addEventListener('popstate', onPopState, true);
        removeNavigationGuard = router.on('before', (event) => {
            if (leaveConfirmed) {
                leaveConfirmed = false;

                return;
            }
            if (active.value) {
                event.preventDefault();
                const {url, method, data} = event.detail.visit;
                askToLeave(visitAfterConfirm(url, {method, data}));
            }
        });
        const fetched = await fetchToken();
        if (disposed) {
            return;
        }
        if (!fetched) {
            failToken();
            return;
        }
        loadSdk();
    });

    onBeforeUnmount(() => {
        disposed = true;
        const sdkWindow = window as unknown as {onSpotifyWebPlaybackSDKReady?: () => void};
        if (sdkWindow.onSpotifyWebPlaybackSDKReady === createPlayer) {
            delete sdkWindow.onSpotifyWebPlaybackSDKReady;
        }
        window.removeEventListener('beforeunload', warnBeforeUnload);
        window.removeEventListener('popstate', onPopState, true);
        removeNavigationGuard?.();
        stopKeepalive();
        dropPendingState();
        if (reconnectTimer !== null) {
            clearTimeout(reconnectTimer);
        }
        attachedEvents.forEach((event) => player?.removeListener(event));
        player?.disconnect();
        player = null;
    });

    return {
        status,
        error,
        errorKind,
        track,
        paused,
        duration,
        autoplayBlocked,
        autoplayNote,
        takenOver,
        active,
        deviceReady,
        tokenOk,
        lastUpdateAt,
        artists,
        art,
        livePosition,
        seekPercent,
        showTransport,
        command,
        useThisTab,
        startPlayback,
        resumePlayback,
        previousTrack,
        seekTo,
        leavePromptOpen,
        confirmLeave,
        stayOnPage,
        requestLeave,
    };
}
