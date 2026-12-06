import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');

export const ENV_FILES = ['.env.example', 'example/.env.example'];
export const REFERENCE_PAGE = 'site/docs/reference/environment.md';

// Commented-out keys (`# HTTP_PORT=8080`) count: they are documented options.
export function envKeys(contents) {
    const keys = new Set();
    for (const line of contents.split('\n')) {
        const match = /^#?\s*([A-Z][A-Z0-9_]*)=/.exec(line);
        if (match) {
            keys.add(match[1]);
        }
    }
    return [...keys];
}

export function undocumentedKeys(keys, page) {
    return keys.filter((key) => !page.includes(`\`${key}\``));
}

export function checkEnvDocs(read = (path) => readFileSync(resolve(root, path), 'utf8')) {
    const page = read(REFERENCE_PAGE);
    return ENV_FILES.flatMap((file) =>
        undocumentedKeys(envKeys(read(file)), page).map((key) => ({ file, key })),
    );
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    const missing = checkEnvDocs();
    for (const { file, key } of missing) {
        console.error(`${file}: ${key} is not documented in ${REFERENCE_PAGE}`);
    }
    process.exit(missing.length === 0 ? 0 : 1);
}
