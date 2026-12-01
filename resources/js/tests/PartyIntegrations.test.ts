import {flushPromises, mount} from '@vue/test-utils';
import {beforeEach, describe, expect, it, vi} from 'vitest';
import Edit from '@/pages/Parties/Edit.vue';
import type {NotificationRow} from '@/lib/notifications';

const http = vi.hoisted(() => ({post: vi.fn(), failWith: null as unknown}));
vi.mock('axios', () => ({
    default: {
        post: (...args: unknown[]) => (http.failWith ? Promise.reject(http.failWith) : http.post(...args)),
        isAxiosError: (e: unknown) => (e as {isAxiosError?: boolean})?.isAxiosError === true,
    },
}));

const inertia = vi.hoisted(() => ({
    put: vi.fn(),
    post: vi.fn(),
    errors: {} as Record<string, string>,
}));

vi.mock('@inertiajs/vue3', async () => {
    const {reactive} = await import('vue');

    return {
        Head: {render: () => null},
        router: {
            post: (url: string) => inertia.post(url),
            put: (
                url: string,
                data: unknown,
                options: {onSuccess: () => void; onError: (errors: Record<string, string>) => void},
            ) => {
                inertia.put(url, data);
                if (Object.keys(inertia.errors).length > 0) {
                    options.onError(inertia.errors);
                } else {
                    options.onSuccess();
                }
            },
        },
        useForm: (data: Record<string, unknown>) => reactive({...data, errors: {}, clearErrors() {}, patch() {}}),
    };
});
vi.mock('@/layouts/AppLayout.vue', () => ({default: {template: '<div><slot /></div>'}}));
vi.mock('@/components/PartyPlayer.vue', () => ({default: {template: '<div />'}}));

const party = {
    code: 'abc',
    name: 'P',
    country: 'GB',
    timezone: null,
    backup_playlist_id: null,
    history_playlist_id: null,
    device_id: null,
    active: true,
    allow_requests: true,
    downvotes: true,
    weighted: false,
    show_qrcode: false,
    flag_requests: true,
    explicit: false,
    poll: false,
    force: false,
    min_song_length: null,
    max_song_length: null,
    no_repeat_interval: null,
    downvotes_per_hour: null,
    max_requests: null,
    max_artist_in_queue: null,
    max_album_in_queue: null,
};

function notification(extra: Partial<NotificationRow> = {}): NotificationRow {
    return {
        event: 'track.playing',
        label: 'Track Playing',
        description: 'Posted when the playing track changes.',
        url: null,
        enabled: false,
        disabled_reason: null,
        destination: null,
        last_sent_at: null,
        last_error: null,
        last_error_at: null,
        ...extra,
    };
}

function render(
    notifications: NotificationRow[] = [notification()],
    notificationSecret = {exists: false, revealed: null as string | null},
) {
    return mount(Edit, {
        props: {
            party,
            providerName: 'Spotify',
            playlists: [],
            devices: [],
            defaultCountry: 'AU',
            instanceTimezone: 'UTC',
            timezones: [],
            playerState: {},
            encore: {host: 'mp.test', key: 'k1', channel: 'party.abc', secret: null},
            mods: [],
            notifications,
            notificationSecret,
            tab: 'integrations',
        } as never,
    });
}

beforeEach(() => {
    inertia.put.mockClear();
    inertia.post.mockClear();
    inertia.errors = {};
    window.history.replaceState({}, '', '/parties/abc/edit');
});

describe('Integrations tab', () => {
    it('adds an Integrations tab listing each Notification', () => {
        const w = render();

        expect(w.find('[data-test="tab-integrations"]').attributes('aria-selected')).toBe('true');
        expect(w.find('[data-test="notification-track.playing"]').text()).toContain('Track Playing');
    });

    it('shows the Discord icon for a Discord webhook address as you type', async () => {
        const w = render();
        const row = w.find('[data-test="notification-track.playing"]');

        await row.find('[data-test="notification-url"]').setValue('https://discord.com/api/webhooks/1/abc');

        expect(row.find('.ti-brand-discord').exists()).toBe(true);
        expect(row.find('[data-test="notification-json-badge"]').exists()).toBe(false);
    });

    it('shows a webhook icon with a JSON badge for any other address', async () => {
        const w = render();
        const row = w.find('[data-test="notification-track.playing"]');

        await row.find('[data-test="notification-url"]').setValue('https://hooks.example.com/x');

        expect(row.find('.ti-webhook').exists()).toBe(true);
        expect(row.find('[data-test="notification-json-badge"]').text()).toBe('JSON');
    });

    it('warns about an address that is not HTTPS', async () => {
        const w = render();
        const row = w.find('[data-test="notification-track.playing"]');

        await row.find('[data-test="notification-url"]').setValue('http://hooks.example.com/x');

        expect(row.find('[data-test="notification-url-hint"]').text()).toContain('https');
    });

    it('saves the address and switch for the changed Notification only', async () => {
        const w = render();
        const row = w.find('[data-test="notification-track.playing"]');
        await row.find('[data-test="notification-url"]').setValue('https://hooks.example.com/x');
        await row.find('[data-test="notification-enabled"]').setValue(true);
        expect(w.find('[data-test="save-summary"]').text()).toBe('1 change: Integrations');

        await w.find('[data-test="settings-form"]').trigger('submit');
        await flushPromises();

        expect(inertia.put).toHaveBeenCalledTimes(1);
        expect(inertia.put).toHaveBeenCalledWith('/parties/abc/notifications/track.playing', {
            url: 'https://hooks.example.com/x',
            enabled: true,
        });
        expect(w.find('[data-test="save-bar"]').exists()).toBe(false);
    });

    it('shows the server error for the address and keeps the change unsaved', async () => {
        inertia.errors = {url: 'The url field must be a valid URL.'};
        const w = render();
        const row = w.find('[data-test="notification-track.playing"]');
        await row.find('[data-test="notification-url"]').setValue('https://hooks.example.com/x');

        await w.find('[data-test="settings-form"]').trigger('submit');
        await flushPromises();

        expect(row.find('[data-test="notification-error"]').text()).toBe('The url field must be a valid URL.');
        expect(w.find('[data-test="save-bar"]').exists()).toBe(true);
    });

    it('discards edits back to the saved address', async () => {
        const w = render([notification({url: 'https://hooks.example.com/x', enabled: true, destination: 'json'})]);
        const input = w.find('[data-test="notification-url"]');
        await input.setValue('https://other.example.com/y');

        await w.find('[data-test="discard"]').trigger('click');

        expect((input.element as HTMLInputElement).value).toBe('https://hooks.example.com/x');
    });

    it('shows when it was last sent, or the last error', () => {
        const sent = render([notification({last_sent_at: '2026-11-29T10:00:00+00:00', url: 'https://a.example.com'})]);
        expect(sent.find('[data-test="notification-status"]').text()).toContain('Last sent');
        expect(sent.find('[data-test="notification-status"]').classes()).not.toContain('is-error');

        const failed = render([
            notification({
                last_error: 'HTTP 500',
                last_error_at: '2026-11-29T10:00:00+00:00',
                url: 'https://a.example.com',
            }),
        ]);
        expect(failed.find('[data-test="notification-status"]').text()).toContain('Last error');
        expect(failed.find('[data-test="notification-status"]').text()).toContain('HTTP 500');
        expect(failed.find('[data-test="notification-status"]').classes()).toContain('is-error');
    });

    describe('Send test', () => {
        const post = http.post;

        beforeEach(() => {
            post.mockReset();
            http.failWith = null;
        });

        it('is disabled until the address is an HTTPS address', async () => {
            const w = render();
            const row = w.find('[data-test="notification-track.playing"]');
            expect(row.find('[data-test="notification-send-test"]').attributes('disabled')).toBeDefined();

            await row.find('[data-test="notification-url"]').setValue('https://hooks.example.com/x');

            expect(row.find('[data-test="notification-send-test"]').attributes('disabled')).toBeUndefined();
        });

        it('posts the typed, unsaved address and shows success inline', async () => {
            post.mockResolvedValue({data: {ok: true, status: 204, message: 'Test sent.'}});
            const w = render();
            const row = w.find('[data-test="notification-track.playing"]');
            await row.find('[data-test="notification-url"]').setValue('https://hooks.example.com/x');

            await row.find('[data-test="notification-send-test"]').trigger('click');
            await flushPromises();

            expect(post).toHaveBeenCalledWith('/parties/abc/notifications/track.playing/test', {
                url: 'https://hooks.example.com/x',
            });
            expect(row.find('[data-test="notification-test-result"]').text()).toContain('Test sent');
            expect(row.find('[data-test="notification-test-result"]').classes()).not.toContain('is-error');
        });

        it('shows the HTTP status and message on failure', async () => {
            post.mockResolvedValue({data: {ok: false, status: 404, message: 'HTTP 404'}});
            const w = render();
            const row = w.find('[data-test="notification-track.playing"]');
            await row.find('[data-test="notification-url"]').setValue('https://hooks.example.com/x');

            await row.find('[data-test="notification-send-test"]').trigger('click');
            await flushPromises();

            expect(row.find('[data-test="notification-test-result"]').text()).toContain('HTTP 404');
            expect(row.find('[data-test="notification-test-result"]').classes()).toContain('is-error');
        });

        it('shows a message when the request itself fails', async () => {
            const failure = {isAxiosError: true, response: {status: 429, data: {message: 'Too Many Attempts.'}}};
            http.failWith = failure;
            const w = render();
            const row = w.find('[data-test="notification-track.playing"]');
            await row.find('[data-test="notification-url"]').setValue('https://hooks.example.com/x');

            await row.find('[data-test="notification-send-test"]').trigger('click');
            await flushPromises();

            expect(row.find('[data-test="notification-test-result"]').text()).toContain('Too Many Attempts.');
        });
    });

    it('shows why a Notification was switched off until the Owner switches it back on', async () => {
        const w = render([
            notification({
                url: 'https://discord.com/api/webhooks/1/abc',
                destination: 'discord',
                disabled_reason: 'Discord says this webhook was deleted',
            }),
        ]);
        const row = w.find('[data-test="notification-track.playing"]');
        expect(row.find('[data-test="notification-disabled-reason"]').text()).toContain(
            'Discord says this webhook was deleted',
        );

        await row.find('[data-test="notification-enabled"]').setValue(true);

        expect(row.find('[data-test="notification-disabled-reason"]').exists()).toBe(false);
    });
});

describe('Notification signing secret', () => {
    it('shows a freshly generated secret once with a verification note', () => {
        const w = render([notification()], {exists: true, revealed: 's3cret-value'});

        expect(w.find('[data-test="notification-secret-value"]').text()).toContain('s3cret-value');
        expect(w.find('[data-test="notification-secret"]').text()).toContain('X-MusicParty-Signature');
    });

    it('hides an existing secret and posts to regenerate it', async () => {
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        const w = render([notification()], {exists: true, revealed: null});

        expect(w.find('[data-test="notification-secret-value"]').exists()).toBe(false);
        await w.find('[data-test="notification-secret-regenerate"]').trigger('click');

        expect(inertia.post).toHaveBeenCalledWith('/parties/abc/notifications-secret');
    });
});
