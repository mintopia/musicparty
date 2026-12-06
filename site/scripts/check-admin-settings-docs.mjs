import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');

export const SEEDER = 'database/seeders/SettingsSeeder.php';
export const ADMIN_PAGE = 'site/docs/admin.md';

// Each registered setting declares a literal `'name' => '...'` label; the seeder is the registry.
export function settingNames(seeder) {
    return [...seeder.matchAll(/^\s*'name' => '((?:[^'\\]|\\.)*)',/gm)].map((m) => m[1].replace(/\\'/g, "'"));
}

export function undocumentedSettings(names, page) {
    return names.filter((name) => !page.includes(`| ${name} |`));
}

export function checkAdminSettingsDocs(read = (path) => readFileSync(resolve(root, path), 'utf8')) {
    const names = settingNames(read(SEEDER));
    if (names.length === 0) {
        throw new Error(`No settings found in ${SEEDER}; the check cannot run.`);
    }
    return undocumentedSettings(names, read(ADMIN_PAGE));
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    const missing = checkAdminSettingsDocs();
    for (const name of missing) {
        console.error(`Admin setting "${name}" is not documented in ${ADMIN_PAGE}`);
    }
    process.exit(missing.length === 0 ? 0 : 1);
}
