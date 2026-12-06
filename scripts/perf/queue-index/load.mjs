import {readFileSync, writeFileSync} from 'node:fs';

const [seconds = '300', scale = '1', outFile = 'run.result.json'] = process.argv.slice(2);
const BASE = 'http://127.0.0.1:18552';
const HOST = 'perf.test:18552';
const sessions = JSON.parse(readFileSync(new URL('./sessions.json', import.meta.url))).slice(0, 50);
const poissonDelayMs = (ratePerSecond) => (-Math.log(1 - Math.random()) / ratePerSecond) * 1000;
const pick = (a) => a[Math.floor(Math.random() * a.length)];
const results = [];

async function call(route, path, s, init = {}) {
    const t0 = performance.now();
    let status = 0, h = new Headers();
    try {
        const r = await fetch(BASE + path, {
            ...init,
            headers: {Host: HOST, Referer: `http://${HOST}/parties/SLAN`, Accept: 'application/json', Cookie: s.cookie, 'X-CSRF-TOKEN': s.token, 'Content-Type': 'application/json', ...(init.headers ?? {})},
        });
        await r.arrayBuffer();
        status = r.status;
        h = r.headers;
    } catch {
        status = -1;
    }
    results.push({route, path, t: Date.now(), status, ms: performance.now() - t0, app: +h.get('x-perf-ms') || null, q: +h.get('x-perf-q') || null, db: +h.get('x-perf-dbms') || null});
}

let ids = [];
async function refreshIds() {
    const r = await fetch(`${BASE}/api/v1/parties/SLAN/upcomingsongs?page=1&per_page=100`, {headers: {Host: HOST, Referer: `http://${HOST}/`, Accept: 'application/json', Cookie: sessions[0].cookie}});
    ids = (await r.json()).data.map((d) => d.id);
}

const indexPath = () => {
    const x = Math.random();
    if (x < 0.7) return `/api/v1/parties/SLAN/upcomingsongs?page=${2 + Math.floor(Math.random() * 9)}`;
    if (x < 0.9) return '/api/v1/parties/SLAN/upcomingsongs?page=1&per_page=100';
    return '/api/v1/parties/SLAN/upcomingsongs?page=1';
};

const streams = [
    {rate: 2.3, run: () => call('index', indexPath(), pick(sessions))},
    {rate: 0.03, run: () => ids.length && call('vote', `/api/v1/parties/SLAN/upcomingsongs/${pick(ids)}/vote`, pick(sessions), {method: 'POST', body: JSON.stringify({vote: Math.random() < 0.92 ? 1 : -1})})},
    {rate: 0.2, run: () => call('tv', '/parties/SLAN/tv', pick(sessions), {headers: {Accept: 'text/html'}})},
    {rate: 0.27, run: () => call('ping', '/api/v1/ping', pick(sessions))},
];

await refreshIds();
const end = Date.now() + +seconds * 1000;
const inflight = [];
await Promise.all(streams.map(async (s) => {
    while (Date.now() < end) {
        await new Promise((r) => setTimeout(r, poissonDelayMs(s.rate * +scale)));
        inflight.push(s.run());
    }
}));
await Promise.all(inflight);

const pct = (a, p) => a[Math.min(a.length - 1, Math.floor(p * a.length))];
const summary = {};
for (const route of [...new Set(results.map((r) => r.route))]) {
    const rs = results.filter((r) => r.route === route);
    const ms = rs.map((r) => r.ms).sort((a, b) => a - b);
    const ok = rs.filter((r) => r.status === 200 && r.app !== null);
    const app = ok.map((r) => r.app).sort((a, b) => a - b);
    summary[route] = {
        n: rs.length, errors: rs.filter((r) => r.status !== 200).length, statuses: [...new Set(rs.map((r) => r.status))],
        client_p50: +pct(ms, 0.5).toFixed(1), client_p95: +pct(ms, 0.95).toFixed(1), client_mean: +(ms.reduce((a, b) => a + b, 0) / ms.length).toFixed(1),
        app_p50: pct(app, 0.5), app_p95: pct(app, 0.95), q_mean: +(ok.reduce((a, r) => a + r.q, 0) / ok.length).toFixed(1), db_mean: +(ok.reduce((a, r) => a + r.db, 0) / ok.length).toFixed(1),
    };
}
writeFileSync(outFile, JSON.stringify({summary, results}));
console.log(JSON.stringify(summary, null, 1));
