import {readFileSync} from 'node:fs';
const [clients = '160', jitter = '10000'] = process.argv.slice(2);
const s = JSON.parse(readFileSync(new URL('./sessions.json', import.meta.url)));
const H = (c) => ({Host: 'perf.test:18552', Referer: 'http://perf.test:18552/', Accept: 'application/json', Cookie: c});
const out = [];
async function get(path, c) { const t = performance.now(); const r = await fetch('http://127.0.0.1:18552' + path, {headers: H(c)}); await r.arrayBuffer(); out.push({path, ms: performance.now() - t, app: +r.headers.get('x-perf-ms')}); }
await Promise.all(Array.from({length: +clients}, async (_, i) => {
  await new Promise((r) => setTimeout(r, Math.random() * +jitter));
  const c = s[i % s.length].cookie;
  await get('/api/v1/parties/SLAN/upcomingsongs?page=1&per_page=100', c);
  await get('/api/v1/parties/SLAN/upcomingsongs?page=6', c);
}));
const q = (a, p) => a.sort((x, y) => x - y)[Math.floor(a.length * p)].toFixed(0);
for (const k of ['per_page=100', 'page=6']) { const r = out.filter((o) => o.path.includes(k)); console.log(k, 'n', r.length, 'client p50/p95', q(r.map((o) => o.ms), .5), q(r.map((o) => o.ms), .95), 'app p50/p95', q(r.map((o) => o.app), .5), q(r.map((o) => o.app), .95)); }
