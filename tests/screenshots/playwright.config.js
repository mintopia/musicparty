'use strict';

const {defineConfig} = require('@playwright/test');

const appHost = new URL(process.env.SHOTS_APP_URL).hostname;
const oauthHost = new URL(process.env.SHOTS_OAUTH_URL).hostname;

module.exports = defineConfig({
    testDir: '.',
    testMatch: 'capture.spec.js',
    timeout: 600000,
    workers: 1,
    retries: 0,
    use: {
        actionTimeout: 20000,
        navigationTimeout: 30000,
        baseURL: process.env.SHOTS_APP_URL,
        launchOptions: {
            args: [`--host-resolver-rules=MAP ${appHost} 127.0.0.1, MAP ${oauthHost} 127.0.0.1`],
        },
    },
});
