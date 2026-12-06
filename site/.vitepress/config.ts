import { defineConfig } from 'vitepress';

const repo = 'https://github.com/mintopia/musicparty';

export default defineConfig({
    title: 'Music Party',
    description: 'A shared party playlist the whole room can request into, vote on and watch play.',
    lang: 'en-GB',
    cleanUrls: true,
    lastUpdated: true,
    head: [
        ['link', { rel: 'icon', type: 'image/svg+xml', href: '/favicon.svg' }],
        ['meta', { name: 'theme-color', content: '#066fd1' }],
        ['link', { rel: 'preconnect', href: 'https://fonts.googleapis.com' }],
        ['link', { rel: 'preconnect', href: 'https://fonts.gstatic.com', crossorigin: '' }],
        [
            'link',
            {
                rel: 'stylesheet',
                href: 'https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&display=swap',
            },
        ],
    ],
    themeConfig: {
        logo: { light: '/brand/mark-light.svg', dark: '/brand/mark-dark.svg', alt: '' },
        nav: [
            { text: 'Get started', link: '/getting-started/' },
            { text: 'Features', link: '/features/' },
            { text: 'Docs', link: '/docs/' },
            { text: 'Mods', link: '/mods/' },
            { text: 'Sponsor', link: '/sponsor/' },
        ],
        sidebar: [
            {
                text: 'Get started',
                items: [
                    { text: 'Quick start', link: '/getting-started/' },
                    { text: 'Install', link: '/docs/install' },
                    { text: 'Configure', link: '/docs/configure' },
                    { text: 'Upgrades and backups', link: '/docs/upgrades-and-backups' },
                ],
            },
            {
                text: 'Parties',
                items: [
                    { text: 'Overview', link: '/docs/' },
                    { text: 'Running a Party', link: '/docs/running-a-party' },
                    { text: 'Using it', link: '/docs/using-it' },
                    { text: 'Admin', link: '/docs/admin' },
                    { text: 'Features', link: '/features/' },
                ],
            },
            {
                text: 'Mods',
                items: [
                    { text: 'Overview', link: '/mods/' },
                    { text: 'AI Request Review', link: '/mods/ai-request-review' },
                    { text: 'Trust', link: '/mods/trust' },
                    { text: 'Whamageddon', link: '/mods/whamageddon' },
                    { text: 'Writing a mod', link: '/mods/guide' },
                ],
            },
            {
                text: 'Reference',
                items: [
                    { text: 'Environment variables', link: '/docs/reference/environment' },
                    { text: 'Metrics', link: '/docs/reference/metrics' },
                ],
            },
            { text: 'FAQ and troubleshooting', link: '/docs/faq' },
            { text: 'Sponsor Music Party', link: '/sponsor/' },
        ],
        socialLinks: [{ icon: 'github', link: repo }],
        search: { provider: 'local' },
        editLink: {
            pattern: `${repo}/edit/develop/site/:path`,
            text: 'Edit this page on GitHub',
        },
        outline: { level: [2, 3] },
        footer: {
            message: 'Music Party is not affiliated with or endorsed by Spotify or Discord.',
            copyright: `<a class="ae-credit" href="https://appliedentropy.dev"><img class="ae-mark-light" src="/brand/ae-mark-small.svg" alt="" width="20" height="24"><img class="ae-mark-dark" src="/brand/ae-mark-small-reversed.svg" alt="" width="20" height="24">An Applied Entropy project</a><span class="ae-links"><a href="${repo}">Source</a><a href="${repo}/issues">Issues</a><a href="https://github.com/sponsors/mintopia">Sponsor</a><span>© 2026 · <a href="${repo}/blob/develop/LICENSE">MIT licence</a></span></span>`,
        },
    },
});
