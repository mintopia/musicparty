import { createHash } from 'node:crypto';
import { readdirSync, readFileSync, writeFileSync, existsSync, statSync } from 'node:fs';
import { join, resolve, relative } from 'node:path';

const root = resolve(import.meta.dirname, '..');
const lockPath = join(root, 'snippets.lock.json');
const update = process.argv.includes('--update');
const include = /^<<<\s+(\S+?)(?:#([\w-]+))?(?:\{[^}]*\})?(?:\s.*)?$/;
const failures = [];
const current = {};

function* markdown(dir) {
    for (const entry of readdirSync(dir)) {
        if (entry === 'node_modules' || entry.startsWith('.')) continue;
        const path = join(dir, entry);
        if (statSync(path).isDirectory()) yield* markdown(path);
        else if (path.endsWith('.md')) yield path;
    }
}

function regionBody(source, region) {
    const lines = source.split('\n');
    const start = lines.findIndex((line) => new RegExp(`^\\s*//\\s*#region\\s+${region}\\s*$`).test(line));
    const end = lines.findIndex((line, i) => i > start && new RegExp(`^\\s*//\\s*#endregion\\s+${region}\\s*$`).test(line));
    return start === -1 || end === -1 ? null : lines.slice(start + 1, end).join('\n');
}

const digest = (text) => createHash('sha256').update(text.replace(/\s+/g, ' ').trim()).digest('hex');

for (const page of markdown(root)) {
    readFileSync(page, 'utf8').split('\n').forEach((line, index) => {
        const match = include.exec(line.trim());
        if (!match) return;
        const [, target, region] = match;
        const where = `${relative(root, page)}:${index + 1}`;
        const file = resolve(root, target.replace(/^@\//, ''));
        if (!existsSync(file)) {
            failures.push(`${where}: snippet file not found: ${target}`);
            return;
        }
        if (!region) return;
        const body = regionBody(readFileSync(file, 'utf8'), region);
        if (body === null) {
            failures.push(`${where}: region "${region}" missing or unclosed in ${target}`);
            return;
        }
        current[`${relative(resolve(root, '..'), file)}#${region}`] = digest(body);
    });
}

const sorted = Object.fromEntries(Object.entries(current).sort(([a], [b]) => a.localeCompare(b)));

if (update && failures.length === 0) {
    writeFileSync(lockPath, `${JSON.stringify(sorted, null, 4)}\n`);
    console.log(`Updated ${relative(root, lockPath)} (${Object.keys(sorted).length} regions)`);
    process.exit(0);
}

const locked = existsSync(lockPath) ? JSON.parse(readFileSync(lockPath, 'utf8')) : {};
for (const [key, hash] of Object.entries(sorted)) {
    if (locked[key] !== hash) {
        failures.push(`${key}: included source changed since the guide was last reviewed`);
    }
}
for (const key of Object.keys(locked)) {
    if (!(key in sorted)) failures.push(`${key}: in snippets.lock.json but no longer included by any page`);
}

if (failures.length > 0) {
    console.error(
        `Snippet check failed:\n${failures.map((f) => `  ${f}`).join('\n')}\n` +
            'Review the guide against the changed source, then run "npm run check:snippets -- --update" in site/.',
    );
    process.exit(1);
}
