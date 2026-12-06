import {mount} from '@vue/test-utils';
import {afterEach, describe, expect, it, vi} from 'vitest';
import {reactive} from 'vue';
import {rememberFramingOrigin} from '@/lib/embedSignIn';
import {POPUP_LOGIN_MESSAGE_TYPE} from '@/lib/popupLogin';
import Home from '@/pages/Home.vue';
import Edit from '@/pages/Users/Edit.vue';
import LinkedAccountDelete from '@/pages/Users/LinkedAccountDelete.vue';
import PartyInviteCard from '@/components/PartyInviteCard.vue';
import Login from '@/pages/Users/Login.vue';
import LoginPopupComplete from '@/pages/Users/LoginPopupComplete.vue';
import Profile from '@/pages/Users/Profile.vue';
import Signup from '@/pages/Users/Signup.vue';
import Spotify from '@/pages/Users/Spotify.vue';

const inertia = vi.hoisted(() => ({
    submitted: [] as {method: string; url: string; data: Record<string, unknown>}[],
    errors: {} as Record<string, string>,
    canLinkSpotify: true,
    frameSignInOrigins: ['https://portal.example'] as string[],
    posts: [] as {url: string; data: Record<string, unknown>}[],
    visits: [] as string[],
}));

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({
        props: {auth: {can: {linkSpotify: inertia.canLinkSpotify}}, frameSignInOrigins: inertia.frameSignInOrigins},
    }),
    Head: {render: () => null},
    router: {
        post: (url: string, data: Record<string, unknown>) => inertia.posts.push({url, data}),
        visit: (url: string) => inertia.visits.push(url),
    },
    Link: {props: ['href'], template: '<a :href="href"><slot /></a>'},
    useForm: (initial: Record<string, unknown>) => {
        const form = reactive({
            ...initial,
            errors: inertia.errors,
            processing: false,
            clearErrors: () => undefined,
        }) as Record<string, unknown>;
        for (const method of ['put', 'patch', 'delete', 'post']) {
            form[method] = (url: string) => {
                const data = Object.fromEntries(Object.keys(initial).map((key) => [key, form[key]]));
                inertia.submitted.push({method, url, data});
            };
        }
        return form;
    },
}));

vi.mock('@/layouts/AppLayout.vue', () => ({
    default: {template: '<div><slot name="breadcrumbs" /><slot /></div>'},
}));
vi.mock('@/layouts/GuestLayout.vue', () => ({default: {template: '<div><slot /></div>'}}));

vi.mock('@/routes', () => ({home: () => ({url: '/'}), logout: () => ({url: '/logout'})}));
vi.mock('@/routes/login', () => ({
    redirect: (code: string) => ({url: `/login/${code}`}),
    signup: () => ({url: '/login/signup'}),
}));
vi.mock('@/routes/login/popup', () => ({
    start: (code: string, options?: {query?: {nonce?: string}}) => ({
        url: `/login/${code}/popup?nonce=${options?.query?.nonce ?? ''}`,
    }),
    redeem: Object.assign(() => ({url: '/login/popup/redeem'}), {url: () => '/login/popup/redeem'}),
}));
vi.mock('@/routes/linkedaccounts', () => ({
    create: (code: string) => ({url: `/profile/accounts/${code}/link`}),
    deleteMethod: (id: number) => ({url: `/profile/accounts/${id}/delete`}),
    destroy: (id: number) => ({url: `/profile/accounts/${id}`}),
}));
vi.mock('@/routes/parties', () => ({create: () => ({url: '/parties/create'}), join: () => ({url: '/parties/join'})}));
vi.mock('@/routes/user', () => ({profile: () => ({url: '/profile'}), spotify: () => ({url: '/profile/spotify'})}));
vi.mock('@/routes/user/profile', () => ({
    edit: () => ({url: '/profile/edit'}),
    update: () => ({url: '/profile'}),
}));

const user = {id: 1, nickname: 'Ada', email: 'ada@example.test', avatar: 'https://img.test/a.png'};

describe('user pages', () => {
    it('renders the home party list with join and create', () => {
        const wrapper = mount(Home, {
            props: {
                parties: [
                    {
                        code: 'KXQB',
                        name: 'Coyote LAN 26',
                        role: 'Owner',
                        roleCode: 'owner',
                        playback: 'playing',
                        detail: 'Midnight City, M83',
                        cover: null,
                        canModerate: true,
                        url: '/parties/KXQB/dashboard',
                    },
                ],
            },
        });
        expect(wrapper.find('h1').text()).toBe('Your parties');
        expect(wrapper.text()).toContain('Coyote LAN 26');
        expect(wrapper.text()).toContain('Owner');
        expect(wrapper.text()).toContain('Playing');
        expect(wrapper.find('input.mp-code-input').exists()).toBe(true);
        expect(wrapper.find('a[href="/parties/create"]').exists()).toBe(true);
    });

    it('shows guests online on the invite card with singular and plural', () => {
        const party = {
            code: 'KXQB',
            name: 'Coyote LAN 26',
            host: 'Jess',
            online: 1,
            playback: 'idle' as const,
            detail: null,
            cover: null,
        };
        expect(mount(PartyInviteCard, {props: {party}}).text()).toContain('Hosted by Jess, 1 guest online');
        expect(mount(PartyInviteCard, {props: {party: {...party, online: 5}}}).text()).toContain(
            'Hosted by Jess, 5 guests online',
        );
    });

    it('renders a login button per provider', () => {
        const wrapper = mount(Login, {props: {providers: [{code: 'discord', name: 'Discord'}]}});
        const link = wrapper.find('a.btn-discord');
        expect(link.attributes('href')).toBe('/login/discord');
        expect(link.find('i').classes()).toContain('ti-brand-discord');
        expect(link.text()).toBe('Log in with Discord');
    });

    describe('popup login', () => {
        const providers = [{code: 'discord', name: 'Discord'}];
        const popupState = {closed: false};
        const popup = popupState as unknown as Window;
        const origin = window.location.origin;

        function setup(open: Window | null = popup, framed = true) {
            inertia.posts.length = 0;
            if (framed) {
                Object.defineProperty(window, 'self', {configurable: true, value: {}});
                frameUnder('https://portal.example');
            }
            const openSpy = vi.spyOn(window, 'open').mockReturnValue(open);
            const wrapper = mount(Login, {props: {providers}});
            return {wrapper, openSpy};
        }

        async function start(
            wrapper: ReturnType<typeof setup>['wrapper'],
            openSpy: ReturnType<typeof setup>['openSpy'],
        ) {
            await wrapper.find('a.btn-discord').trigger('click');
            const url = new URL(String(openSpy.mock.calls[0][0]), origin);
            return url.searchParams.get('nonce') as string;
        }

        function send(data: unknown, init: {origin?: string; source?: Window | null} = {}) {
            window.dispatchEvent(
                new MessageEvent('message', {
                    data,
                    origin: init.origin ?? origin,
                    source: 'source' in init ? init.source : popup,
                }),
            );
        }

        const originalLocation = window.location;
        const originalSelf = Object.getOwnPropertyDescriptor(window, 'self');
        const originalReferrer = Object.getOwnPropertyDescriptor(document, 'referrer');

        function frameUnder(referrer: string): void {
            window.sessionStorage.clear();
            Object.defineProperty(document, 'referrer', {configurable: true, value: referrer});
            rememberFramingOrigin();
        }

        afterEach(() => {
            popupState.closed = false;
            vi.restoreAllMocks();
            vi.useRealTimers();
            Object.defineProperty(window, 'location', {configurable: true, value: originalLocation});
            if (originalSelf) {
                Object.defineProperty(window, 'self', originalSelf);
            }
            if (originalReferrer) {
                Object.defineProperty(document, 'referrer', originalReferrer);
            } else {
                delete (document as unknown as {referrer?: string}).referrer;
            }
            window.sessionStorage.clear();
            inertia.frameSignInOrigins = ['https://portal.example'];
        });

        function signInOffered(wrapper: ReturnType<typeof setup>['wrapper']): 'buttons' | 'new-tab' {
            const buttons = wrapper.find('a.btn-discord').exists();
            const newTab = wrapper.find('[data-test=open-new-tab]').exists();
            expect(buttons).not.toBe(newTab);
            return buttons ? 'buttons' : 'new-tab';
        }

        it('signs in inside a frame only under a listed site', () => {
            inertia.frameSignInOrigins = ['https://*.event.liab', 'http://lan-portal.local:8080'];
            const offered = (referrer: string) => {
                frameUnder(referrer);
                const wrapper = mount(Login, {props: {providers}});
                const result = signInOffered(wrapper);
                wrapper.unmount();
                return result;
            };
            Object.defineProperty(window, 'self', {configurable: true, value: {}});

            expect(offered('https://portal.event.liab/schedule')).toBe('buttons');
            expect(offered('http://lan-portal.local:8080/')).toBe('buttons');
            expect(offered('https://event.liab/')).toBe('new-tab');
            expect(offered('http://portal.event.liab/')).toBe('new-tab');
            expect(offered('http://lan-portal.local/')).toBe('new-tab');
            expect(offered('https://evil.example/')).toBe('new-tab');
        });

        it('offers a new tab when the framing site is unknown or the server cannot sign in frames', () => {
            Object.defineProperty(window, 'self', {configurable: true, value: {}});
            frameUnder('');
            const unknown = mount(Login, {props: {providers}});
            expect(signInOffered(unknown)).toBe('new-tab');
            unknown.unmount();

            frameUnder('https://portal.example/');
            inertia.frameSignInOrigins = [];
            const unsupported = mount(Login, {props: {providers}});
            expect(signInOffered(unsupported)).toBe('new-tab');
            unsupported.unmount();
        });

        it('prefers the browser-reported top-level site over the remembered referrer', () => {
            Object.defineProperty(window, 'self', {configurable: true, value: {}});
            frameUnder('https://evil.example/');
            Object.defineProperty(window, 'location', {
                configurable: true,
                value: {
                    href: originalLocation.href,
                    origin: originalLocation.origin,
                    ancestorOrigins: ['https://portal.example'],
                },
            });
            const wrapper = mount(Login, {props: {providers}});
            expect(signInOffered(wrapper)).toBe('buttons');
            wrapper.unmount();
        });

        it('offers a new tab instead of a popup when the frame cannot sign in', async () => {
            inertia.frameSignInOrigins = [];
            {
                const {wrapper, openSpy} = setup();
                expect(wrapper.find('a.btn-discord').exists()).toBe(false);
                const link = wrapper.find('[data-test=open-new-tab]');
                expect(link.text()).toBe('Open Music Party in a new tab');
                expect(wrapper.get('[data-test=frame-no-sign-in]').text()).toBe("You can't sign in inside this page.");
                expect(link.attributes('href')).toBe(window.location.href);
                expect(link.attributes('target')).toBe('_blank');
                await link.trigger('click');
                expect(openSpy).not.toHaveBeenCalled();
                wrapper.unmount();
            }
        });

        it('keeps the provider buttons at top level even when a frame could not sign in', () => {
            inertia.frameSignInOrigins = [];
            const {wrapper} = setup(popup, false);
            expect(signInOffered(wrapper)).toBe('buttons');
            wrapper.unmount();
        });

        it('opens a popup with a random nonce in the url', async () => {
            const {wrapper, openSpy} = setup();
            const nonce = await start(wrapper, openSpy);
            expect(nonce).toMatch(/^[0-9a-f]{32}$/);
            expect(openSpy.mock.calls[0][1]).toBe('musicparty-login');
            expect(openSpy.mock.calls[0][2]).toBe('popup,width=500,height=750');
            expect(wrapper.find('a.btn-discord').classes()).toContain('disabled');
            wrapper.unmount();
        });

        it('redeems the code on a valid message', async () => {
            const {wrapper, openSpy} = setup();
            const nonce = await start(wrapper, openSpy);
            send({type: POPUP_LOGIN_MESSAGE_TYPE, status: 'success', code: 'abc', nonce, message: null});
            expect(inertia.posts).toEqual([{url: '/login/popup/redeem', data: {code: 'abc'}}]);
            wrapper.unmount();
        });

        it('ignores messages with the wrong origin, source or nonce', async () => {
            const {wrapper, openSpy} = setup();
            const nonce = await start(wrapper, openSpy);
            const good = {type: POPUP_LOGIN_MESSAGE_TYPE, status: 'success', code: 'abc', nonce, message: null};
            send(good, {origin: 'https://evil.test'});
            send(good, {source: {} as Window});
            send(good, {source: null});
            send({...good, nonce: 'wrong'});
            send({...good, type: 'other'});
            send('nonsense');
            expect(inertia.posts).toEqual([]);
            wrapper.unmount();
        });

        it('shows an error message from the popup', async () => {
            const {wrapper, openSpy} = setup();
            const nonce = await start(wrapper, openSpy);
            send({type: POPUP_LOGIN_MESSAGE_TYPE, status: 'error', code: null, nonce, message: 'Provider disabled'});
            await wrapper.vm.$nextTick();
            expect(wrapper.find('[data-test=login-error]').text()).toBe('Provider disabled');
            expect(inertia.posts).toEqual([]);
            expect(wrapper.find('a.btn-discord').classes()).not.toContain('disabled');
            wrapper.unmount();
        });

        it('leaves the login button as a plain link at top level', async () => {
            const {wrapper, openSpy} = setup(popup, false);
            const link = wrapper.find('a.btn-discord');
            expect(link.attributes('href')).toBe('/login/discord');
            const event = new MouseEvent('click', {bubbles: true, cancelable: true});
            link.element.dispatchEvent(event);
            expect(event.defaultPrevented).toBe(false);
            expect(openSpy).not.toHaveBeenCalled();
            expect(link.classes()).not.toContain('disabled');
            wrapper.unmount();
        });

        it('shows the new tab hint only when framed and the popup closes without a message', async () => {
            vi.useFakeTimers();
            const {wrapper, openSpy} = setup();
            await start(wrapper, openSpy);
            popupState.closed = true;
            vi.advanceTimersByTime(600);
            await wrapper.vm.$nextTick();
            expect(wrapper.find('[data-test=login-hint]').exists()).toBe(false);
            vi.advanceTimersByTime(1100);
            await wrapper.vm.$nextTick();
            expect(wrapper.find('[data-test=login-hint]').text()).toContain('Sign-in window closed');
            expect(wrapper.find('[data-test=login-hint] a').attributes('href')).toBe('/');
            expect(wrapper.find('[data-test=login-hint] a').attributes('rel')).toBe('noopener');
            expect(wrapper.find('a.btn-discord').classes()).not.toContain('disabled');
            wrapper.unmount();
        });

        it('still redeems a message that arrives after the poll saw the popup closed', async () => {
            vi.useFakeTimers();
            const {wrapper, openSpy} = setup();
            const nonce = await start(wrapper, openSpy);
            popupState.closed = true;
            vi.advanceTimersByTime(600);
            send({type: POPUP_LOGIN_MESSAGE_TYPE, status: 'success', code: 'abc', nonce, message: null});
            vi.advanceTimersByTime(5000);
            await wrapper.vm.$nextTick();
            expect(inertia.posts).toEqual([{url: '/login/popup/redeem', data: {code: 'abc'}}]);
            expect(wrapper.find('[data-test=login-hint]').exists()).toBe(false);
            wrapper.unmount();
        });

        it('asks for pop-ups instead of navigating the frame when the popup is blocked while framed', async () => {
            const {wrapper, openSpy} = setup(null);
            await wrapper.find('a.btn-discord').trigger('click');
            expect(openSpy).toHaveBeenCalledOnce();
            expect(wrapper.find('[data-test=login-error]').text()).toContain('blocked the sign-in window');
            wrapper.unmount();
        });

        it('does not show the hint when not framed', async () => {
            vi.useFakeTimers();
            const {wrapper, openSpy} = setup(popup, false);
            await wrapper.find('a.btn-discord').trigger('click');
            popupState.closed = true;
            vi.advanceTimersByTime(600);
            await wrapper.vm.$nextTick();
            expect(openSpy).not.toHaveBeenCalled();
            expect(wrapper.find('[data-test=login-hint]').exists()).toBe(false);
            wrapper.unmount();
        });
    });

    describe('login popup completion', () => {
        const base = {status: 'success' as const, code: 'abc', nonce: 'n1', message: null, fallbackUrl: '/'};

        afterEach(() => {
            vi.restoreAllMocks();
            Object.defineProperty(window, 'opener', {configurable: true, value: null});
        });

        it('posts to the opener with the same origin and closes', () => {
            const postMessage = vi.fn();
            Object.defineProperty(window, 'opener', {configurable: true, value: {closed: false, postMessage}});
            const close = vi.spyOn(window, 'close').mockImplementation(() => undefined);
            inertia.visits.length = 0;
            mount(LoginPopupComplete, {props: base});
            expect(postMessage).toHaveBeenCalledWith(
                {type: POPUP_LOGIN_MESSAGE_TYPE, status: 'success', code: 'abc', nonce: 'n1', message: null},
                window.location.origin,
            );
            expect(close).toHaveBeenCalled();
            expect(inertia.visits).toEqual([]);
        });

        it('visits the fallback url when there is no opener', () => {
            Object.defineProperty(window, 'opener', {configurable: true, value: null});
            inertia.visits.length = 0;
            mount(LoginPopupComplete, {props: {...base, fallbackUrl: '/parties/KXQB'}});
            expect(inertia.visits).toEqual(['/parties/KXQB']);
        });

        it('shows the error and a way back without an opener', () => {
            Object.defineProperty(window, 'opener', {configurable: true, value: null});
            inertia.visits.length = 0;
            const wrapper = mount(LoginPopupComplete, {
                props: {status: 'error', code: null, nonce: 'n1', message: 'Suspended', fallbackUrl: '/login'},
            });
            expect(wrapper.find('[data-test=popup-error]').text()).toBe('Suspended');
            expect(wrapper.find('[data-test=popup-back]').attributes('href')).toBe('/login');
            expect(wrapper.find('[data-test=popup-close]').exists()).toBe(true);
            expect(inertia.visits).toEqual([]);
        });
    });

    it('does not render the join steps when arriving from a party', () => {
        const wrapper = mount(Login, {props: {providers: [{code: 'discord', name: 'Discord'}], fromParty: true}});
        expect(wrapper.findComponent(PartyInviteCard).exists()).toBe(false);
        expect(wrapper.text()).not.toContain('straight back');
        expect(wrapper.find('a.btn-discord').exists()).toBe(true);
    });

    it('hides the Spotify management link from users who may not link Spotify', () => {
        inertia.canLinkSpotify = false;
        const wrapper = mount(Profile, {props: {user, accounts: [], availableLinks: []}});
        inertia.canLinkSpotify = true;
        expect(wrapper.find('a[href="/profile/spotify"]').exists()).toBe(false);
    });

    it('submits signup with PUT and shows terms links and errors', async () => {
        inertia.submitted.length = 0;
        inertia.errors = {terms: 'You must accept'};
        const wrapper = mount(Signup, {
            props: {user, terms: '/terms', privacy: '/privacy'},
        });
        expect(wrapper.text()).toContain('Terms and Conditions');
        expect(wrapper.text()).toContain('Privacy Policy');
        expect(wrapper.find('.invalid-feedback').text()).toBe('You must accept');
        expect(wrapper.find('a.btn-link').attributes('href')).toBe('/logout');
        expect(wrapper.find('a.btn-link').attributes('method')).toBe('post');
        await wrapper.find('input[name=terms]').setValue(true);
        await wrapper.find('form').trigger('submit');
        expect(inertia.submitted[0]).toMatchObject({method: 'put', url: '/login/signup'});
        expect(inertia.submitted[0].data.nickname).toBe('Ada');
        inertia.errors = {};
    });

    it('hides the terms checkbox when no documents are configured', () => {
        const wrapper = mount(Signup, {props: {user, terms: null, privacy: null}});
        expect(wrapper.find('input[name=terms]').exists()).toBe(false);
    });

    it('lists linked accounts with remove only when allowed', () => {
        const wrapper = mount(Profile, {
            props: {
                user,
                accounts: [
                    {
                        id: 1,
                        providerCode: 'discord',
                        providerName: 'Discord',
                        name: 'ada',
                        avatarUrl: null,
                        canDelete: true,
                    },
                    {
                        id: 2,
                        providerCode: 'spotify',
                        providerName: 'Spotify',
                        name: 'ada_s',
                        avatarUrl: '/s.png',
                        canDelete: false,
                    },
                ],
                availableLinks: [{code: 'github', name: 'GitHub'}],
            },
        });
        const removes = wrapper.findAll('a.btn-outline-danger');
        expect(removes).toHaveLength(1);
        expect(removes[0].attributes('href')).toBe('/profile/accounts/1/delete');
        expect(wrapper.find('img[alt="Spotify avatar"]').attributes('src')).toContain('/s.png');
        expect(wrapper.find('a[href="/profile/accounts/github/link"]').text()).toContain('GitHub');
        expect(wrapper.find('a[href="/profile/spotify"]').exists()).toBe(true);
        expect(wrapper.find('a.btn-primary').attributes('href')).toBe('/profile/edit');
    });

    it('enables Create Party only when both spotify links exist', () => {
        const partial = mount(Spotify, {
            props: {spotify: {name: 'Ada'}, search: null, spotifyEnabled: true, searchEnabled: true},
        });
        expect(partial.find('button[disabled]').exists()).toBe(true);
        expect(partial.find('a[href="/profile/accounts/spotifysearch/link"]').exists()).toBe(true);

        const full = mount(Spotify, {
            props: {spotify: {name: 'Ada'}, search: {name: 'Ada S'}, spotifyEnabled: true, searchEnabled: true},
        });
        expect(full.find('a.btn-primary').attributes('href')).toBe('/parties/create');
        expect(partial.text()).toContain('Search still needs linking.');
        expect(partial.text()).toContain('Link Spotify for search');
        expect(full.text()).toContain('Ada S');
    });

    it('hides link buttons for disabled providers', () => {
        const wrapper = mount(Spotify, {
            props: {spotify: null, search: null, spotifyEnabled: false, searchEnabled: true},
        });
        expect(wrapper.find('a[href="/profile/accounts/spotify/link"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="link-playback-disabled"]').exists()).toBe(true);
        expect(wrapper.find('a[href="/profile/accounts/spotifysearch/link"]').exists()).toBe(true);
    });

    it('submits the profile edit with PATCH', async () => {
        inertia.submitted.length = 0;
        const wrapper = mount(Edit, {props: {user: {nickname: 'Ada'}}});
        await wrapper.find('input[name=nickname]').setValue('Grace');
        await wrapper.find('form').trigger('submit');
        expect(inertia.submitted[0]).toMatchObject({method: 'patch', url: '/profile', data: {nickname: 'Grace'}});
    });

    it('confirms linked account removal with DELETE', async () => {
        inertia.submitted.length = 0;
        const wrapper = mount(LinkedAccountDelete, {props: {account: {id: 7, providerName: 'Discord'}}});
        expect(wrapper.find('h1').text()).toBe('Unlink Discord');
        await wrapper.find('form').trigger('submit');
        expect(inertia.submitted[0]).toMatchObject({method: 'delete', url: '/profile/accounts/7'});
    });

    it('lists what unlinking Spotify changes and what is unaffected', () => {
        const wrapper = mount(LinkedAccountDelete, {
            props: {
                account: {
                    id: 7,
                    providerName: 'Spotify',
                    providerCode: 'spotify',
                    name: 'Jessica Smith',
                    usedForLogin: false,
                },
                otherLogins: ['Discord'],
                parties: [
                    {code: 'KXQB', name: 'Coyote LAN 26'},
                    {code: 'LMNO', name: 'Lounge Mix'},
                ],
            },
        });
        expect(wrapper.find('h2').text()).toBe('Unlink Spotify from Jessica Smith?');
        expect(wrapper.find('[data-test="unlink-parties"]').text()).toContain('Coyote LAN 26, Lounge Mix');
        expect(wrapper.find('[data-test="unlink-unaffected"]').text()).toBe('You can still log in with Discord.');
        expect(wrapper.find('[data-test="unlink-login"]').exists()).toBe(false);
    });

    it('warns when the account is used to log in', () => {
        const wrapper = mount(LinkedAccountDelete, {
            props: {
                account: {id: 3, providerName: 'Discord', providerCode: 'discord', usedForLogin: true},
                otherLogins: ['Steam'],
            },
        });
        expect(wrapper.find('[data-test="unlink-login"]').text()).toContain('no longer be able to log in with Discord');
        expect(wrapper.find('[data-test="unlink-unaffected"]').text()).toContain('Steam');
    });
});
