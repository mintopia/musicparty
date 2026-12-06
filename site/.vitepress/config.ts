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
        logo: { light: '/brand/mark-light.svg', dark: '/brand/mark-dark.svg', alt: 'Music Party' },
        nav: [
            { text: 'Get started', link: '/getting-started/' },
            { text: 'Features', link: '/features/' },
            { text: 'Docs', link: '/docs/' },
            { text: 'Mods', link: '/mods/' },
            { text: 'Sponsor', link: '/sponsor/' },
        ],
        sidebar: {
            '/getting-started/': [{ text: 'Get started', items: [{ text: 'Quick start', link: '/getting-started/' }] }],
            '/features/': [{ text: 'Features', items: [{ text: 'Overview', link: '/features/' }] }],
            '/docs/': [
                {
                    text: 'Docs',
                    items: [
                        { text: 'Overview', link: '/docs/' },
                        { text: 'Install', link: '/docs/install' },
                        { text: 'Configure', link: '/docs/configure' },
                        { text: 'Running a Party', link: '/docs/running-a-party' },
                        { text: 'Admin', link: '/docs/admin' },
                        { text: 'Using it', link: '/docs/using-it' },
                        { text: 'Upgrades and backups', link: '/docs/upgrades-and-backups' },
                        { text: 'Environment variables', link: '/docs/reference/environment' },
                        { text: 'Metrics', link: '/docs/reference/metrics' },
                        { text: 'FAQ and troubleshooting', link: '/docs/faq' },
                    ],
                },
            ],
            '/mods/': [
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
            ],
            '/sponsor/': [{ text: 'Sponsor', items: [{ text: 'Sponsor', link: '/sponsor/' }] }],
        },
        socialLinks: [{ icon: 'github', link: repo }],
        search: { provider: 'local' },
        editLink: {
            pattern: `${repo}/edit/develop/site/:path`,
            text: 'Edit this page on GitHub',
        },
        footer: {
            message:
                'Released under the <a href="https://github.com/mintopia/musicparty/blob/develop/LICENSE">MIT licence</a>. <a href="https://github.com/mintopia/musicparty">Source</a> · <a href="https://github.com/mintopia/musicparty/issues">Issues</a> · <a href="https://github.com/sponsors/mintopia">Sponsor</a>',
            copyright:
                'An <a href="https://appliedentropy.dev">Applied Entropy</a> project. Copyright © Jessica Smith.',
        },
    },
});
