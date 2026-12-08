import {flushPromises, mount} from '@vue/test-utils';
import axios from 'axios';
import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import {WEB_PLAYER_KEEPALIVE_MS, WEB_PLAYER_STATE_COALESCE_MS} from '@/composables/useWebPlayer';
import WebPlayer from '@/pages/Parties/WebPlayer.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: {render: () => null},
    usePage: () => ({props: {flash: {}, auth: {user: null}}}),
    router: {
        on: (_event: string, cb: (e: {preventDefault: () => void}) => void) => {
            echo.navGuard = cb;
            return () => {};
        },
        visit: (...args: unknown[]) => echo.visits.push(args),
    },
}));

vi.mock('@/layouts/BareLayout.vue', () => ({default: {template: '<div><slot /></div>'}}));

vi.mock('axios', () => ({default: {get: vi.fn(), post: vi.fn()}}));

const echo = vi.hoisted(() => ({
    channels: [] as string[],
    handlers: {} as Record<string, (payload: never) => void>,
    whispers: [] as Array<[string, Record<string, unknown>]>,
    whisperHandlers: {} as Record<string, (payload: never) => void>,
    navGuard: null as null | ((e: {preventDefault: () => void; detail: {visit: unknown}}) => void),
    visits: [] as unknown[][],
}));

vi.mock('@/composables/useEcho', () => ({
    useEcho: () => {
        const channel = {
            listen: (event: string, cb: (payload: never) => void) => {
                echo.handlers[event] = cb;
                return channel;
            },
            listenForWhisper: (event: string, cb: (payload: never) => void) => {
                echo.whisperHandlers[event] = cb;
                return channel;
            },
            whisper: (event: string, data: Record<string, unknown>) => {
                echo.whispers.push([event, data]);
                return channel;
            },
        };

        return {
            privateChannel: (name: string) => {
                echo.channels.push(name);
                return channel;
            },
        };
    },
}));

type Listener = (payload: unknown) => void;
const spotify = {
    listeners: {} as Record<string, Listener>,
    getOAuthToken: null as null | ((cb: (token: string) => void) => void),
    options: null as null | Record<string, unknown>,
    connect: vi.fn(),
    disconnect: vi.fn(),
    activateElement: vi.fn(),
    togglePlay: vi.fn(),
    resume: vi.fn(),
    pause: vi.fn(),
    nextTrack: vi.fn(),
    previousTrack: vi.fn(),
    seek: vi.fn(),
    removeListener: vi.fn(),
    getCurrentState: vi.fn(),
    created: 0,
};

class FakePlayer {
    constructor(options: Record<string, unknown> & {getOAuthToken: (cb: (token: string) => void) => void}) {
        spotify.created++;
        spotify.options = options;
        spotify.getOAuthToken = options.getOAuthToken;
    }
    addListener(event: string, cb: Listener): boolean {
        spotify.listeners[event] = cb;
        return true;
    }
    connect = spotify.connect;
    disconnect = spotify.disconnect;
    activateElement = spotify.activateElement;
    togglePlay = spotify.togglePlay;
    resume = spotify.resume;
    pause = spotify.pause;
    nextTrack = spotify.nextTrack;
    previousTrack = spotify.previousTrack;
    seek = spotify.seek;
    removeListener = spotify.removeListener;
    getCurrentState = spotify.getCurrentState;
}

function currentToken(): string {
    let token = '';
    spotify.getOAuthToken?.((value) => (token = value));
    return token;
}

const mounted: Array<{unmount: () => void}> = [];

async function mountPlayer() {
    const wrapper = mount(WebPlayer, {
        props: {
            party: {code: 'ABC', name: 'Friday'},
            tokenUrl: '/token',
            activateUrl: '/activate',
            previousUrl: '/previous',
            deviceName: 'Music Party',
            leaveUrl: '/parties/ABC/dashboard',
        },
    });
    await flushPromises();
    (window as unknown as {onSpotifyWebPlaybackSDKReady: () => void}).onSpotifyWebPlaybackSDKReady();
    await flushPromises();
    mounted.push(wrapper);

    return wrapper;
}

function state(overrides: Record<string, unknown> = {}) {
    return {
        paused: false,
        position: 1200,
        duration: 180000,
        timestamp: 1700000000,
        shuffle: true,
        repeat_mode: 2,
        track_window: {
            current_track: {uri: 'spotify:track:1', name: 'Song', artists: [{name: 'A'}, {name: 'B'}]},
            next_tracks: [],
        },
        ...overrides,
    };
}

describe('WebPlayer', () => {
    beforeEach(() => {
        echo.channels.length = 0;
        echo.whispers.length = 0;
        echo.handlers = {};
        echo.whisperHandlers = {};
        echo.navGuard = null;
        echo.visits.length = 0;
        vi.clearAllMocks();
        spotify.listeners = {};
        spotify.getOAuthToken = null;
        spotify.created = 0;
        spotify.getCurrentState.mockReset().mockResolvedValue(state());
        vi.mocked(axios.get)
            .mockReset()
            .mockResolvedValue({data: {accessToken: 'tok1'}});
        vi.mocked(axios.post).mockReset();
        (window as unknown as {Spotify: unknown}).Spotify = {Player: FakePlayer};
    });

    afterEach(() => {
        mounted.splice(0).forEach((wrapper) => wrapper.unmount());
        window.history.replaceState(null, '', '/');
        document.querySelectorAll('script[src*="sdk.scdn.co"]').forEach((el) => el.remove());
    });

    it('fetches the token from tokenUrl, connects, and fetches a fresh token when notified of a refresh', async () => {
        await mountPlayer();

        expect(axios.get).toHaveBeenCalledWith('/token');
        expect(echo.channels).toEqual(['webplayer.ABC']);
        expect(spotify.options).toMatchObject({name: 'Music Party', volume: 0.5});
        expect(spotify.connect).toHaveBeenCalled();
        expect(currentToken()).toBe('tok1');

        vi.mocked(axios.get).mockResolvedValue({data: {accessToken: 'tok2'}});
        echo.handlers['.WebPlayerTokenRefreshed']({} as never);
        await flushPromises();

        expect(axios.get).toHaveBeenCalledTimes(2);
        expect(currentToken()).toBe('tok2');
    });

    it('whispers exactly one mapped state per state change and makes no other requests', async () => {
        const wrapper = await mountPlayer();
        spotify.listeners.ready({device_id: 'dev1'});
        spotify.listeners.player_state_changed(state());
        await flushPromises();

        expect(echo.whispers.filter(([event]) => event === 'state')).toEqual([
            [
                'state',
                {
                    uri: 'spotify:track:1',
                    paused: false,
                    position: 1200,
                    duration: 180000,
                    timestamp: 1700000000,
                    shuffle: true,
                    repeat: 'track',
                    deviceId: 'dev1',
                    next: null,
                },
            ],
        ]);
        expect(axios.get).toHaveBeenCalledTimes(1);
        expect(axios.post).not.toHaveBeenCalled();
        expect(wrapper.get('[data-test="track-name"]').text()).toBe('Song');
        expect(wrapper.get('[data-test="track-artists"]').text()).toBe('A, B');
    });

    it('whispers the next track so a queue change is not a progress-only frame', async () => {
        await mountPlayer();
        spotify.listeners.ready({device_id: 'dev1'});
        spotify.listeners.player_state_changed(
            state({
                track_window: {
                    current_track: {uri: 'spotify:track:1', name: 'Song', artists: []},
                    next_tracks: [{uri: 'spotify:track:2', name: 'Next', artists: []}],
                },
            }),
        );
        await flushPromises();

        expect(echo.whispers.filter(([event]) => event === 'state')[0][1]).toMatchObject({next: 'spotify:track:2'});
    });

    it('ignores a null state', async () => {
        await mountPlayer();
        spotify.listeners.player_state_changed(null);

        expect(echo.whispers).toHaveLength(0);
    });

    it('shows ready and error statuses', async () => {
        const wrapper = await mountPlayer();
        spotify.listeners.ready({device_id: 'dev1'});
        await flushPromises();
        expect(wrapper.get('[data-test="status"]').text()).toBe('Ready');

        spotify.listeners.account_error({message: 'premium required'});
        await flushPromises();
        expect(wrapper.get('[data-test="error"]').text()).toContain('Free plan');
    });

    describe('recovery', () => {
        beforeEach(() => vi.useFakeTimers());
        afterEach(() => vi.useRealTimers());

        it('refreshes the token and reconnects after not_ready and authentication_error', async () => {
            await mountPlayer();
            spotify.connect.mockClear();
            vi.mocked(axios.get).mockResolvedValue({data: {accessToken: 'tok2'}});

            spotify.listeners.not_ready({device_id: 'dev1'});
            await vi.advanceTimersByTimeAsync(1000);

            expect(axios.get).toHaveBeenCalledTimes(2);
            expect(currentToken()).toBe('tok2');
            expect(spotify.disconnect).toHaveBeenCalled();
            expect(spotify.connect).toHaveBeenCalledTimes(1);

            vi.mocked(axios.get).mockResolvedValue({data: {accessToken: 'tok3'}});
            spotify.listeners.authentication_error({message: 'expired'});
            await vi.advanceTimersByTimeAsync(2000);

            expect(currentToken()).toBe('tok3');
            expect(spotify.connect).toHaveBeenCalledTimes(2);
        });

        it('backs off when the token refresh fails', async () => {
            await mountPlayer();
            spotify.connect.mockClear();
            vi.mocked(axios.get).mockRejectedValue(new Error('down'));

            spotify.listeners.not_ready({device_id: 'dev1'});
            await vi.advanceTimersByTimeAsync(1000);
            expect(spotify.connect).not.toHaveBeenCalled();

            vi.mocked(axios.get).mockResolvedValue({data: {accessToken: 'tok2'}});
            await vi.advanceTimersByTimeAsync(2000);
            expect(spotify.connect).toHaveBeenCalledTimes(1);
        });

        it('shows a resume control when autoplay is blocked and hides it once playing', async () => {
            const wrapper = await mountPlayer();
            expect(wrapper.find('[data-test="resume"]').exists()).toBe(false);

            spotify.listeners.autoplay_failed({});
            await flushPromises();
            expect(wrapper.get('[data-test="resume"]').text()).toBe('Click to resume');

            await wrapper.get('[data-test="resume"]').trigger('click');
            await flushPromises();
            expect(spotify.resume).toHaveBeenCalled();
            expect(wrapper.find('[data-test="resume"]').exists()).toBe(false);
        });
    });

    it('maps channel transport commands onto the SDK', async () => {
        await mountPlayer();

        echo.handlers['.play']({} as never);
        echo.handlers['.pause']({} as never);
        echo.handlers['.next']({} as never);
        echo.handlers['.seek']({position_ms: 5000} as never);
        await flushPromises();

        expect(spotify.resume).toHaveBeenCalled();
        expect(spotify.pause).toHaveBeenCalled();
        expect(spotify.nextTrack).toHaveBeenCalled();
        expect(spotify.seek).toHaveBeenCalledWith(5000);
    });

    it('controls the SDK from on-page buttons and the seek bar', async () => {
        const wrapper = await mountPlayer();

        await wrapper.get('[data-test="next"]').trigger('click');
        await wrapper.get('[data-test="previous"]').trigger('click');
        const seek = wrapper.get('[data-test="seek"]');
        (seek.element as HTMLInputElement).value = '0';
        await seek.trigger('change');

        expect(spotify.nextTrack).toHaveBeenCalled();
        expect(axios.post).toHaveBeenCalledWith('/previous');
        expect(spotify.previousTrack).not.toHaveBeenCalled();
        expect(spotify.seek).toHaveBeenCalledWith(0);
    });

    it('starts party playback via the activate endpoint on first play, then toggles the SDK', async () => {
        const wrapper = await mountPlayer();
        spotify.listeners.ready({device_id: 'dev1'});
        await flushPromises();

        await wrapper.get('[data-test="start"]').trigger('click');
        await flushPromises();
        expect(axios.post).toHaveBeenCalledWith('/activate', {device_id: 'dev1'});
        expect(spotify.togglePlay).not.toHaveBeenCalled();

        spotify.listeners.player_state_changed(state());
        await flushPromises();
        vi.mocked(axios.post).mockClear();

        await wrapper.get('[data-test="start"]').trigger('click');
        expect(spotify.togglePlay).toHaveBeenCalled();
        expect(axios.post).not.toHaveBeenCalled();
    });

    describe('autoplay', () => {
        async function readyAt(search: string) {
            window.history.replaceState(null, '', `/parties/ABC/player${search}`);
            const wrapper = await mountPlayer();
            spotify.listeners.ready({device_id: 'dev1'});
            await flushPromises();

            return wrapper;
        }

        it.each(['?autoplay', '?autoplay=1', '?autoplay=true'])('plays on ready with %s', async (search) => {
            await readyAt(search);

            expect(axios.post).toHaveBeenCalledWith('/activate', {device_id: 'dev1'});
        });

        it.each(['', '?autoplay=0', '?autoplay=false'])('does not play on ready with %j', async (search) => {
            await readyAt(search);

            expect(axios.post).not.toHaveBeenCalled();
        });

        it('plays only once across a re-ready', async () => {
            await readyAt('?autoplay');
            spotify.listeners.not_ready({});
            spotify.listeners.ready({device_id: 'dev1'});
            await flushPromises();

            expect(axios.post).toHaveBeenCalledTimes(1);
        });

        it('shows a note and the play button when the browser blocks autoplay', async () => {
            const wrapper = await readyAt('?autoplay');
            expect(wrapper.find('[data-test="autoplay-note"]').exists()).toBe(false);

            spotify.listeners.autoplay_failed({});
            await flushPromises();

            expect(wrapper.get('[data-test="autoplay-note"]').text()).toBe(
                'Your browser blocked autoplay. Press play to start.',
            );
            expect(wrapper.find('[data-test="start"]').exists()).toBe(true);

            spotify.listeners.player_state_changed(state());
            await flushPromises();
            expect(wrapper.find('[data-test="autoplay-note"]').exists()).toBe(false);
        });

        it('shows no note for a blocked resume without ?autoplay', async () => {
            const wrapper = await readyAt('');
            spotify.listeners.autoplay_failed({});
            await flushPromises();

            expect(wrapper.find('[data-test="autoplay-note"]').exists()).toBe(false);
        });
    });

    describe('resuming a paused Player', () => {
        async function pausedPlayer() {
            const wrapper = await mountPlayer();
            spotify.listeners.ready({device_id: 'dev1'});
            spotify.listeners.player_state_changed(state({paused: true}));
            await flushPromises();
            vi.mocked(axios.post).mockClear();

            return wrapper;
        }

        it('resumes through the SDK while Spotify still holds the session', async () => {
            const wrapper = await pausedPlayer();

            await wrapper.get('[data-test="start"]').trigger('click');
            await flushPromises();

            expect(spotify.resume).toHaveBeenCalled();
            expect(spotify.togglePlay).not.toHaveBeenCalled();
            expect(axios.post).not.toHaveBeenCalled();
        });

        it('asks the server to resume the track when Spotify has dropped the session', async () => {
            const wrapper = await pausedPlayer();
            spotify.getCurrentState.mockResolvedValue(null);

            await wrapper.get('[data-test="start"]').trigger('click');
            await flushPromises();

            expect(axios.post).toHaveBeenCalledWith('/activate', {device_id: 'dev1'});
            expect(spotify.resume).not.toHaveBeenCalled();
        });

        it('applies the same rule to a play command from the Dashboard', async () => {
            await pausedPlayer();
            spotify.getCurrentState.mockResolvedValue(null);

            echo.handlers['.play'](undefined as never);
            await flushPromises();

            expect(axios.post).toHaveBeenCalledWith('/activate', {device_id: 'dev1'});
            expect(spotify.resume).not.toHaveBeenCalled();
        });
    });

    it('warns before unload only while it is the active Player', async () => {
        await mountPlayer();
        const unload = () => {
            const event = new Event('beforeunload', {cancelable: true});
            window.dispatchEvent(event);
            return event.defaultPrevented;
        };

        expect(unload()).toBe(false);
        spotify.listeners.ready({device_id: 'dev1'});
        expect(unload()).toBe(true);

        echo.whisperHandlers.claim({instanceId: 'zzz', claimedAt: Date.now() + 1000} as never);
        expect(unload()).toBe(false);
    });

    describe('leave prompt', () => {
        const visit = {url: new URL('http://localhost/parties'), method: 'get', data: {}};
        const navigate = () => {
            const preventDefault = vi.fn();
            echo.navGuard?.({preventDefault, detail: {visit}});
            return preventDefault;
        };

        it('does not block navigation while the Player is not active', async () => {
            const wrapper = await mountPlayer();

            expect(navigate()).not.toHaveBeenCalled();
            expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        });

        it('keeps the SDK untouched and playing while the prompt is open, and after staying', async () => {
            const confirm = vi.spyOn(window, 'confirm');
            const wrapper = await mountPlayer();
            spotify.listeners.ready({device_id: 'dev1'});
            spotify.listeners.player_state_changed(state({paused: false}));
            await flushPromises();
            spotify.disconnect.mockClear();
            spotify.connect.mockClear();

            expect(navigate()).toHaveBeenCalled();
            await flushPromises();
            expect(confirm).not.toHaveBeenCalled();
            expect(wrapper.get('[role="dialog"]').text()).toContain('Leave the Web Player?');
            expect(spotify.disconnect).not.toHaveBeenCalled();
            expect(spotify.pause).not.toHaveBeenCalled();

            await wrapper.get('.modal-footer .btn-link').trigger('click');
            await flushPromises();

            expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
            expect(echo.visits).toEqual([]);
            expect(spotify.disconnect).not.toHaveBeenCalled();
            expect(spotify.connect).not.toHaveBeenCalled();
            expect(wrapper.text()).not.toContain('Taken over');
        });

        it('replays the visit once when leaving is confirmed', async () => {
            const wrapper = await mountPlayer();
            spotify.listeners.ready({device_id: 'dev1'});
            await flushPromises();

            navigate();
            await flushPromises();
            await wrapper.get('.modal-footer .btn-danger').trigger('click');

            expect(echo.visits).toEqual([[visit.url, {method: 'get', data: {}}]]);
            expect(navigate()).not.toHaveBeenCalled();
            expect(navigate()).toHaveBeenCalled();
        });
    });

    describe('leaving and coming back', () => {
        const sdkReady = () =>
            (window as unknown as {onSpotifyWebPlaybackSDKReady?: () => void}).onSpotifyWebPlaybackSDKReady;

        it('connects a fresh Player when the page is mounted again after leaving', async () => {
            const first = await mountPlayer();
            spotify.listeners.ready({device_id: 'dev1'});
            await flushPromises();
            first.unmount();
            spotify.connect.mockClear();

            const second = await mountPlayer();
            spotify.listeners.ready({device_id: 'dev2'});
            await flushPromises();

            expect(spotify.created).toBe(2);
            expect(spotify.connect).toHaveBeenCalledTimes(1);
            expect(second.text()).toContain('Ready');
            expect(echo.whispers.filter(([event]) => event === 'claim')).toHaveLength(2);
        });

        it('detaches the SDK listeners and ready hook when it unmounts', async () => {
            const wrapper = await mountPlayer();
            const attached = Object.keys(spotify.listeners);

            wrapper.unmount();

            expect(spotify.disconnect).toHaveBeenCalled();
            expect(spotify.removeListener.mock.calls.map(([event]) => event).sort()).toEqual(attached.sort());
            expect(sdkReady()).toBeUndefined();
        });

        it('does not create a Player when it unmounts before the token arrives', async () => {
            let resolveToken: (value: unknown) => void = () => {};
            vi.mocked(axios.get)
                .mockReset()
                .mockReturnValue(new Promise((resolve) => (resolveToken = resolve)));
            const wrapper = mount(WebPlayer, {
                props: {
                    party: {code: 'ABC', name: 'Friday'},
                    tokenUrl: '/token',
                    activateUrl: '/activate',
                    previousUrl: '/previous',
                    deviceName: 'Music Party',
                    leaveUrl: '/d',
                },
            });
            await flushPromises();

            wrapper.unmount();
            resolveToken({data: {accessToken: 'tok1'}});
            await flushPromises();
            sdkReady()?.();
            await flushPromises();

            expect(spotify.created).toBe(0);
        });

        it('ignores an SDK that finishes loading after the page was left', async () => {
            delete (window as unknown as {Spotify?: unknown}).Spotify;
            const wrapper = mount(WebPlayer, {
                props: {
                    party: {code: 'ABC', name: 'Friday'},
                    tokenUrl: '/token',
                    activateUrl: '/activate',
                    previousUrl: '/previous',
                    deviceName: 'Music Party',
                    leaveUrl: '/d',
                },
            });
            await flushPromises();
            const hook = sdkReady();
            wrapper.unmount();
            (window as unknown as {Spotify: unknown}).Spotify = {Player: FakePlayer};

            hook?.();

            expect(spotify.created).toBe(0);
        });
    });

    describe('back button and Leave', () => {
        const pop = () => {
            const event = new PopStateEvent('popstate', {cancelable: true});
            const reachedInertia = vi.fn();
            window.addEventListener('popstate', reachedInertia);
            window.dispatchEvent(event);
            window.removeEventListener('popstate', reachedInertia);

            return reachedInertia;
        };

        async function activePlayer() {
            const wrapper = await mountPlayer();
            spotify.listeners.ready({device_id: 'dev1'});
            await flushPromises();

            return wrapper;
        }

        it('pushes one history entry on mount and removes its guard on unmount', async () => {
            const push = vi.spyOn(window.history, 'pushState');
            const wrapper = await mountPlayer();
            expect(push).toHaveBeenCalledTimes(1);

            wrapper.unmount();
            const reached = pop();

            expect(reached).toHaveBeenCalled();
            push.mockRestore();
        });

        it('turns Back into the in-page dialog without letting Inertia handle it', async () => {
            const wrapper = await activePlayer();
            const push = vi.spyOn(window.history, 'pushState');

            const reached = pop();
            await flushPromises();

            expect(reached).not.toHaveBeenCalled();
            expect(push).toHaveBeenCalledTimes(1);
            expect(wrapper.get('[role="dialog"]').text()).toContain('Leave the Web Player?');
            push.mockRestore();
        });

        it('goes back past every pushed entry once leaving is confirmed, and stays put on cancel', async () => {
            const wrapper = await activePlayer();
            const go = vi.spyOn(window.history, 'go').mockImplementation(() => {});
            pop();
            await flushPromises();
            await wrapper.get('.modal-footer .btn-link').trigger('click');
            expect(go).not.toHaveBeenCalled();

            pop();
            await flushPromises();
            await wrapper.get('.modal-footer .btn-danger').trigger('click');

            expect(go).toHaveBeenCalledWith(-4);
            expect(pop()).toHaveBeenCalled();
            go.mockRestore();
        });

        it('lets Back through without a prompt while the Player is not active', async () => {
            await mountPlayer();
            const go = vi.spyOn(window.history, 'go').mockImplementation(() => {});

            pop();
            await flushPromises();

            expect(go).toHaveBeenCalledWith(-1);
            go.mockRestore();
        });

        describe('Leave button', () => {
            const setHistoryLength = (length: number) =>
                Object.defineProperty(window.history, 'length', {value: length, configurable: true});

            afterEach(() => delete (window.history as {length?: number}).length);

            it('opens the same dialog and visits nothing until confirmed', async () => {
                const wrapper = await activePlayer();

                await wrapper.get('[data-test="leave"]').trigger('click');

                expect(wrapper.get('[role="dialog"]').text()).toContain('Leave the Web Player?');
                expect(echo.visits).toEqual([]);
            });

            it('steps back past the duplicate and the Web Player, then pushes the dashboard once history has settled', async () => {
                setHistoryLength(5);
                const wrapper = await activePlayer();
                const go = vi.spyOn(window.history, 'go').mockImplementation(() => {});

                await wrapper.get('[data-test="leave"]').trigger('click');
                await wrapper.get('.modal-footer .btn-danger').trigger('click');

                expect(go).toHaveBeenCalledWith(-2);
                expect(echo.visits).toEqual([]);

                expect(pop()).not.toHaveBeenCalled();
                expect(echo.visits).toEqual([['/parties/ABC/dashboard', {replace: false}]]);
                expect(pop()).toHaveBeenCalled();
                go.mockRestore();
            });

            it('only drops the duplicate and replaces when the Web Player was the first entry', async () => {
                setHistoryLength(2);
                const wrapper = await activePlayer();
                const go = vi.spyOn(window.history, 'go').mockImplementation(() => {});

                await wrapper.get('[data-test="leave"]').trigger('click');
                await wrapper.get('.modal-footer .btn-danger').trigger('click');
                pop();

                expect(go).toHaveBeenCalledWith(-1);
                expect(echo.visits).toEqual([['/parties/ABC/dashboard', {replace: true}]]);
                go.mockRestore();
            });
        });
    });

    it('claims on ready, stands down for a newer claim and stops sending state', async () => {
        const wrapper = await mountPlayer();
        spotify.listeners.ready({device_id: 'dev1'});
        expect(echo.whispers.map(([event]) => event)).toEqual(['claim']);

        echo.whisperHandlers.claim({instanceId: 'zzz', claimedAt: Date.now() + 1000} as never);
        await flushPromises();

        expect(spotify.disconnect).toHaveBeenCalled();
        expect(wrapper.get('[data-test="status"]').text()).toBe('Taken over');
        expect(wrapper.find('[data-test="taken-over"]').exists()).toBe(true);

        spotify.listeners.player_state_changed(state());
        expect(echo.whispers.map(([event]) => event)).toEqual(['claim']);
    });

    it('re-asserts its claim when an older instance claims', async () => {
        await mountPlayer();
        spotify.listeners.ready({device_id: 'dev1'});
        echo.whispers.length = 0;

        echo.whisperHandlers.claim({instanceId: 'old', claimedAt: 1} as never);

        expect(echo.whispers.map(([event]) => event)).toEqual(['claim']);
        expect(spotify.disconnect).not.toHaveBeenCalled();
    });

    it('shows a status pill with a polite live region and labelled transport buttons', async () => {
        const wrapper = await mountPlayer();
        spotify.listeners.ready({device_id: 'dev1'});
        spotify.listeners.player_state_changed(
            state({
                track_window: {
                    current_track: {
                        uri: 'u',
                        name: 'Song',
                        artists: [{name: 'A'}],
                        album: {name: 'Album', images: [{url: 'a.jpg'}]},
                    },
                    next_tracks: [],
                },
            }),
        );
        await flushPromises();

        const status = wrapper.get('[data-test="status"]');
        expect(status.attributes('role')).toBe('status');
        expect(status.attributes('aria-live')).toBe('polite');
        expect(status.text()).toBe('Playing in this tab');
        expect(wrapper.get('[data-test="track-album"]').text()).toBe('Album');
        expect(wrapper.get('[data-test="start"]').attributes('aria-label')).toBe('Pause');
        expect(wrapper.get('[data-test="previous"]').attributes('aria-label')).toBe('Previous track');
        expect(wrapper.get('[data-test="next"]').attributes('aria-label')).toBe('Next track');
        expect(wrapper.get('[data-test="player-checks"]').text()).toContain('Music Party (this tab)');

        spotify.listeners.player_state_changed(state({paused: true}));
        await flushPromises();
        expect(status.text()).toBe('Paused');
    });

    it('toggles and skips from the keyboard', async () => {
        await mountPlayer();
        spotify.listeners.ready({device_id: 'dev1'});
        spotify.listeners.player_state_changed(state());
        await flushPromises();

        window.dispatchEvent(new KeyboardEvent('keydown', {key: 'n', bubbles: true}));
        window.dispatchEvent(new KeyboardEvent('keydown', {key: 'p', bubbles: true}));
        window.dispatchEvent(new KeyboardEvent('keydown', {key: ' ', code: 'Space', bubbles: true}));
        await flushPromises();

        expect(spotify.nextTrack).toHaveBeenCalledTimes(1);
        expect(axios.post).toHaveBeenCalledWith('/previous');
        expect(spotify.previousTrack).not.toHaveBeenCalled();
        expect(spotify.togglePlay).toHaveBeenCalledTimes(1);
    });

    it('reclaims the party with a fresh claim from the taken-over state', async () => {
        const wrapper = await mountPlayer();
        spotify.listeners.ready({device_id: 'dev1'});
        echo.whisperHandlers.claim({instanceId: 'zzz', claimedAt: Date.now() + 1000} as never);
        await flushPromises();
        expect(wrapper.find('[data-test="start"]').exists()).toBe(false);

        await wrapper.get('[data-test="use-this-tab"]').trigger('click');
        await flushPromises();
        spotify.listeners.ready({device_id: 'dev2'});
        await flushPromises();

        expect(wrapper.find('[data-test="taken-over"]').exists()).toBe(false);
        expect(echo.whispers.filter(([event]) => event === 'claim')).toHaveLength(2);
        expect(wrapper.get('[data-test="status"]').text()).toBe('Ready');
    });

    describe('failure frames', () => {
        const checkText = (wrapper: Awaited<ReturnType<typeof mountPlayer>>) =>
            wrapper.get('[data-test="player-checks"]').text();

        it('explains a non-Premium account and links to the Spotify account page', async () => {
            const wrapper = await mountPlayer();
            spotify.listeners.account_error({message: 'premium required'});
            await flushPromises();

            expect(wrapper.get('[data-test="status"]').text()).toBe('Not connected');
            expect(wrapper.get('h2.wp-title').text()).toBe('Spotify Premium needed');
            expect(wrapper.get('[data-test="error"]').text()).toContain('Free plan');
            const action = wrapper.get('[data-test="error-action"]');
            expect(action.text()).toBe('Open Spotify account');
            expect(action.attributes('href')).toBe('https://www.spotify.com/account/');
            expect(checkText(wrapper)).toContain('Connected, but the account is Spotify Free');
            expect(wrapper.find('[data-test="start"]').exists()).toBe(false);
            expect(wrapper.find('.status-red').exists()).toBe(true);
        });

        it('asks to log in again when the token endpoint rejects the saved login', async () => {
            vi.mocked(axios.get)
                .mockReset()
                .mockRejectedValue({response: {status: 409}});
            const wrapper = mount(WebPlayer, {
                props: {
                    party: {code: 'ABC', name: 'Friday'},
                    tokenUrl: '/token',
                    activateUrl: '/activate',
                    previousUrl: '/previous',
                    deviceName: 'Music Party',
                    leaveUrl: '/d',
                },
            });
            mounted.push(wrapper);
            await flushPromises();

            expect(wrapper.get('[data-test="status"]').text()).toBe('Not connected');
            expect(wrapper.get('h2.wp-title').text()).toBe('Log in to Spotify again');
            expect(wrapper.get('[data-test="error"]').text()).toContain('Nobody else needs to do anything');
            const action = wrapper.get('[data-test="error-action"]');
            expect(action.text()).toBe('Log in with Spotify');
            expect(action.attributes('href')).toContain('/profile/accounts/spotify/link');
            expect(checkText(wrapper)).toContain('Spotify no longer accepts the saved login');
        });

        it('shows the login frame only after a second authentication_error', async () => {
            vi.useFakeTimers();
            const wrapper = await mountPlayer();
            vi.mocked(axios.get).mockResolvedValue({data: {accessToken: 'tok2'}});

            spotify.listeners.authentication_error({message: 'expired'});
            expect(wrapper.find('[data-test="error"]').exists()).toBe(false);
            spotify.listeners.authentication_error({message: 'expired'});
            await flushPromises();

            expect(wrapper.get('h2.wp-title').text()).toBe('Log in to Spotify again');
            vi.useRealTimers();
        });

        it('keeps an initialization error generic with the SDK message', async () => {
            const wrapper = await mountPlayer();
            spotify.listeners.initialization_error({message: 'no browser support'});
            await flushPromises();

            expect(wrapper.get('h2.wp-title').text()).toBe("This tab can't play");
            expect(wrapper.get('[data-test="error"]').text()).toBe('no browser support');
            expect(wrapper.find('[data-test="error-action"]').exists()).toBe(false);
        });

        it('names the takeover and offers to use this tab instead', async () => {
            const wrapper = await mountPlayer();
            spotify.listeners.ready({device_id: 'dev1'});
            echo.whisperHandlers.claim({instanceId: 'zzz', claimedAt: Date.now() + 1000} as never);
            await flushPromises();

            expect(wrapper.get('[data-test="status"]').text()).toBe('Taken over');
            expect(wrapper.get('h2.wp-title').text()).toBe('Another player took over');
            expect(wrapper.get('[data-test="use-this-tab"]').text()).toBe('Use this tab instead');
            expect(checkText(wrapper)).toContain('Active Web Player');
            expect(checkText(wrapper)).toContain('This tab stopped reporting');
        });
    });

    describe('keepalive', () => {
        beforeEach(() => vi.useFakeTimers());
        afterEach(() => vi.useRealTimers());

        const stateWhispers = () => echo.whispers.filter(([event]) => event === 'state');

        it('re-reports the current SDK state every interval while the device is ready', async () => {
            await mountPlayer();
            spotify.listeners.ready({device_id: 'dev1'});
            spotify.getCurrentState.mockResolvedValue(state({position: 9000, timestamp: 1700000009}));

            await vi.advanceTimersByTimeAsync(WEB_PLAYER_KEEPALIVE_MS * 3);

            expect(stateWhispers()).toHaveLength(3);
            expect(stateWhispers()[0][1]).toMatchObject({
                uri: 'spotify:track:1',
                position: 9000,
                timestamp: 1700000009,
                deviceId: 'dev1',
            });
        });

        it('stays inside a third of the pushed freshness window', () => {
            expect(WEB_PLAYER_KEEPALIVE_MS).toBeLessThanOrEqual(10000);
        });

        it('sends nothing before the device is ready or when the SDK has no state', async () => {
            await mountPlayer();
            await vi.advanceTimersByTimeAsync(WEB_PLAYER_KEEPALIVE_MS * 2);
            spotify.listeners.ready({device_id: 'dev1'});
            spotify.getCurrentState.mockResolvedValue(null);
            await vi.advanceTimersByTimeAsync(WEB_PLAYER_KEEPALIVE_MS * 2);

            expect(stateWhispers()).toHaveLength(0);
        });

        it('stops when the device goes offline, the tab is taken over, or the page unmounts', async () => {
            const wrapper = await mountPlayer();
            spotify.listeners.ready({device_id: 'dev1'});
            spotify.listeners.not_ready({device_id: 'dev1'});
            await vi.advanceTimersByTimeAsync(WEB_PLAYER_KEEPALIVE_MS * 2);
            expect(stateWhispers()).toHaveLength(0);

            spotify.listeners.ready({device_id: 'dev1'});
            await vi.advanceTimersByTimeAsync(WEB_PLAYER_KEEPALIVE_MS);
            expect(stateWhispers()).toHaveLength(1);

            echo.whisperHandlers.claim({instanceId: 'zzz', claimedAt: Date.now() + 1000} as never);
            await vi.advanceTimersByTimeAsync(WEB_PLAYER_KEEPALIVE_MS * 2);
            expect(stateWhispers()).toHaveLength(1);

            wrapper.unmount();
            await vi.advanceTimersByTimeAsync(WEB_PLAYER_KEEPALIVE_MS * 2);
            expect(stateWhispers()).toHaveLength(1);
        });
    });

    describe('coalescing state frames', () => {
        beforeEach(() => vi.useFakeTimers());
        afterEach(() => vi.useRealTimers());

        const stateWhispers = () => echo.whispers.filter(([event]) => event === 'state');

        it('sends the first frame of a burst at once and only the latest one when the burst settles', async () => {
            await mountPlayer();
            spotify.listeners.ready({device_id: 'dev1'});
            for (const position of [0, 50, 100, 150, 200]) {
                spotify.listeners.player_state_changed(state({position}));
                await vi.advanceTimersByTimeAsync(WEB_PLAYER_STATE_COALESCE_MS / 3);
            }
            expect(stateWhispers().map(([, frame]) => frame.position)).toEqual([0]);

            await vi.advanceTimersByTimeAsync(WEB_PLAYER_STATE_COALESCE_MS);

            expect(stateWhispers().map(([, frame]) => frame.position)).toEqual([0, 200]);
        });

        it('sends a lone frame once', async () => {
            await mountPlayer();
            spotify.listeners.ready({device_id: 'dev1'});
            spotify.listeners.player_state_changed(state());
            await vi.advanceTimersByTimeAsync(WEB_PLAYER_STATE_COALESCE_MS * 2);

            expect(stateWhispers()).toHaveLength(1);
        });

        it('drops a held frame when the tab is taken over or the page unmounts', async () => {
            const wrapper = await mountPlayer();
            spotify.listeners.ready({device_id: 'dev1'});
            spotify.listeners.player_state_changed(state({position: 0}));
            spotify.listeners.player_state_changed(state({position: 50}));
            echo.whisperHandlers.claim({instanceId: 'zzz', claimedAt: Date.now() + 1000} as never);
            await vi.advanceTimersByTimeAsync(WEB_PLAYER_STATE_COALESCE_MS * 2);
            expect(stateWhispers()).toHaveLength(1);

            const second = await mountPlayer();
            spotify.listeners.ready({device_id: 'dev1'});
            spotify.listeners.player_state_changed(state({position: 0}));
            spotify.listeners.player_state_changed(state({position: 50}));
            second.unmount();
            await vi.advanceTimersByTimeAsync(WEB_PLAYER_STATE_COALESCE_MS * 2);
            expect(stateWhispers()).toHaveLength(2);
            wrapper.unmount();
        });
    });
});
