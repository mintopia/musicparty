import {readFileSync} from 'node:fs';
const [total = '8000', conc = '8', path = '/api/v1/parties/SLAN/upcomingsongs?page=3'] = process.argv.slice(2);
const s = JSON.parse(readFileSync(new URL('./sessions.json', import.meta.url)));
let i = 0; const out = [];
async function w() { while (i < +total) { const k = i++; const t = performance.now(); const r = await fetch('http://127.0.0.1:18552' + path, {headers: {Host: 'perf.test:18552', Referer: 'http://perf.test:18552/', Accept: 'application/json', Cookie: s[k % s.length].cookie}}); await r.arrayBuffer(); out.push([k, performance.now() - t, +r.headers.get('x-perf-ms'), r.status]); } }
await Promise.all(Array.from({length: +conc}, w));
out.sort((a, b) => a[0] - b[0]);
const size = Math.ceil(out.length / 16);
for (let b = 0; b < out.length; b += size) {
    const block = out.slice(b, b + size);
    const app = block.map((x) => x[2]).sort((x, y) => x - y);
    console.log(`req ${b}-${b + block.length}: app p50 ${app[app.length >> 1].toFixed(1)} p95 ${app[Math.floor(app.length * 0.95)].toFixed(1)} non200 ${block.filter((x) => x[3] !== 200).length}`);
}
