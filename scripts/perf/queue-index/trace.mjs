import {createRequire} from 'node:module';
import {readFileSync} from 'node:fs';
import {execSync} from 'node:child_process';
import {mkdtempSync, rmSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
const require = createRequire((process.env.NODE_PATH ?? '/usr/lib/node_modules') + '/');
const {chromium} = require('playwright');
const s = JSON.parse(readFileSync(new URL('./sessions.json', import.meta.url)));
const [name, value] = s[20].cookie.split('=');
// Own temp dir: /tmp is RAM-backed and leaked Chrome profiles have OOM-killed the workspace.
const chromeTmp = mkdtempSync(join(tmpdir(), 'perf-trace-'));
const browser = await chromium.launch({args: ['--host-resolver-rules=MAP perf.test 127.0.0.1'], env: {...process.env, TMPDIR: chromeTmp}});
const log = (...a) => console.log(new Date().toISOString().slice(14, 23), ...a);
try {
  for (const vp of [{width: 390, height: 844, label: 'phone'}, {width: 1920, height: 1080, label: 'desktop'}]) {
    const ctx = await browser.newContext({viewport: vp});
    await ctx.addCookies([{name, value: decodeURIComponent(value), domain: 'perf.test', path: '/'}]);
    const page = await ctx.newPage();
    let n = 0;
    page.on('request', (r) => { if (r.url().includes('/upcomingsongs')) { n++; log(vp.label, 'GET', r.url().split('upcomingsongs')[1]); } });
    page.on('websocket', (ws) => log(vp.label, 'ws open'));
    await page.goto('http://perf.test:18552/parties/SLAN', {waitUntil: 'networkidle'});
    await page.waitForTimeout(5000);
    log(vp.label, `after mount, idle 5s: ${n} calls`);
    for (let i = 0; i < 15; i++) { await page.mouse.wheel(0, 3000); await page.waitForTimeout(400); }
    await page.waitForTimeout(2000);
    log(vp.label, `after scroll to bottom: ${n} calls, rows=${await page.locator('[data-test="queue-card"] .list-group-item').count()}`);
    const before = n;
    execSync('docker compose restart reverb', {cwd: new URL('.', import.meta.url).pathname, stdio: 'ignore'});
    await page.waitForTimeout(25000);
    log(vp.label, `after websocket drop+reconnect: +${n - before} calls`);
    await ctx.close();
  }
} finally {
  await browser.close();
  rmSync(chromeTmp, {recursive: true, force: true});
}
