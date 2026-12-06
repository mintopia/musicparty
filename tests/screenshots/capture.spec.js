'use strict';

const {test, expect, devices} = require('@playwright/test');
const {execFileSync} = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const appUrl = process.env.SHOTS_APP_URL;
const appHost = new URL(appUrl).hostname;
const oauthUrl = process.env.SHOTS_OAUTH_URL;
const outDir = process.env.SHOTS_OUT;
const party = 'DEMO42';

const themes = ['light', 'dark'];
const viewports = {
    desktop: {viewport: {width: 1440, height: 900}, deviceScaleFactor: 1},
    phone: {viewport: {width: 390, height: 844}, deviceScaleFactor: 2, isMobile: true, hasTouch: true, userAgent: devices['iPhone 13'].userAgent},
};
const roles = ['dune', 'bex', 'aria'];

const pages = [
    {name: 'tv', role: null, path: `/parties/${party}/tv`, ready: '[data-test="tv-player"]'},
    {name: 'queue', role: 'dune', path: `/parties/${party}`, ready: '[data-test="score"]'},
    {name: 'search', role: 'dune', path: `/parties/${party}/search?query=daft`, ready: '[data-test="search-overview"]'},
    {name: 'flagged', role: 'bex', path: `/parties/${party}/flagged`},
    {name: 'moderation', role: 'bex', path: `/parties/${party}/moderation`},
    {name: 'dashboard', role: 'bex', path: `/parties/${party}/dashboard`},
    {name: 'songs', role: 'bex', path: `/parties/${party}/songs`},
    {name: 'members', role: 'bex', path: `/parties/${party}/users`},
    {name: 'admin', role: 'aria', path: '/admin'},
    {name: 'admin-users', role: 'aria', path: '/admin/users'},
    {name: 'admin-settings', role: 'aria', path: '/admin/settings'},
];

function artisan(code) {
    return execFileSync('docker', ['compose', '-p', 'mp-screenshots', 'exec', '-T', 'app', 'php', 'artisan', 'tinker', '--execute', code], {
        encoding: 'utf8',
        env: {...process.env, SHOTS_APP_KEY: 'unused', SHOTS_APP_URL: appUrl},
    });
}

function setTheme(theme) {
    artisan(`
        \\App\\Models\\Theme::whereCode('default')->update(['active' => true, 'dark_mode' => ${theme === 'dark' ? 'true' : 'false'}]);
        \\Illuminate\\Support\\Facades\\Cache::forget(\\App\\Services\\ActiveTheme::CACHE_KEY);
    `);
}

function resetRequest() {
    artisan(`\\App\\Models\\UpcomingSong::whereHas('song', fn ($q) => $q->where('name', 'Genesis'))->delete();`);
}

async function signIn(browser, role, stateDir) {
    const context = await browser.newContext();
    const page = await context.newPage();
    await context.addCookies([{name: 'identity', value: role, url: oauthUrl}]);
    await page.goto('/login');
    await page.locator('a[href*="/login/laravelpassport"]').first().click();
    await page.waitForURL((url) => url.hostname === appHost && url.pathname !== '/login' && (!url.pathname.startsWith('/login/') || url.pathname === '/login/signup'));
    const file = path.join(stateDir, `${role}.json`);
    await context.storageState({path: file});
    await context.close();
    return file;
}

async function settle(page, ready) {
    await page.waitForLoadState('networkidle');
    if (ready) {
        await page.locator(ready).first().waitFor();
    }
    await page.evaluate(() => document.fonts.ready);
    await page.evaluate(() => document.querySelectorAll('img[loading="lazy"]').forEach((img) => (img.loading = 'eager')));
    await page.waitForFunction(() => [...document.images].every((img) => img.complete && img.naturalWidth > 0), null, {timeout: 15000}).catch(async (error) => {
        const broken = await page.evaluate(() => [...document.images].filter((img) => !(img.complete && img.naturalWidth > 0)).map((img) => img.currentSrc.slice(0, 100)));
        throw new Error(`Images did not load: ${JSON.stringify(broken)}\n${error.message}`);
    });
}

test('capture every site screenshot', async ({browser}) => {
    const stateDir = fs.mkdtempSync(path.join(os.tmpdir(), 'mp-shots-'));
    try {
        const states = {};
        for (const role of roles) {
            states[role] = await signIn(browser, role, stateDir);
        }

        fs.mkdirSync(outDir, {recursive: true});
        const written = [];

        for (const theme of themes) {
            setTheme(theme);
            for (const [device, options] of Object.entries(viewports)) {
                const open = async (role) => {
                    const context = await browser.newContext({...options, colorScheme: theme, ...(role ? {storageState: states[role]} : {})});
                    return {context, page: await context.newPage()};
                };
                const shoot = async (page, name) => {
                    const file = `${theme}-${device}-${name}.png`;
                    await page.screenshot({path: path.join(outDir, file), animations: 'disabled'});
                    console.log(`captured ${file}`);
                    written.push(file);
                };

                for (const shot of pages) {
                    const {context, page} = await open(shot.role);
                    await page.goto(shot.path);
                    await settle(page, shot.ready);
                    await shoot(page, shot.name);
                    await context.close();
                }

                resetRequest();
                const {context, page} = await open('dune');
                await page.goto(`/parties/${party}/search?query=genesis`);
                await settle(page, '[data-test="search-overview"]');
                await shoot(page, 'request');
                await page.locator('[data-test="request"]').first().click();
                await expect(page.locator('[data-test="request-announcer"]')).not.toBeEmpty();
                await settle(page);
                await shoot(page, 'request-added');
                await context.close();
                resetRequest();
            }
        }

        expect(written).toHaveLength(themes.length * Object.keys(viewports).length * (pages.length + 2));
    } finally {
        fs.rmSync(stateDir, {recursive: true, force: true});
    }
});
