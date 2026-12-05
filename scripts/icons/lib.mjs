import {readdirSync, readFileSync, statSync} from 'node:fs';
import {dirname, extname, join, relative, resolve} from 'node:path';
import {fileURLToPath} from 'node:url';

export const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '../..');

const DIST = join(ROOT, 'node_modules/@tabler/icons-webfont/dist');
export const OUTLINE_CSS = join(DIST, 'tabler-icons.css');
export const FILLED_CSS = join(DIST, 'tabler-icons-filled.css');
export const OUTLINE_FONT = join(DIST, 'fonts/tabler-icons.woff2');
export const FILLED_FONT = join(DIST, 'fonts/tabler-icons-filled.woff2');

export const GENERATED_CSS = join(ROOT, 'resources/sass/tabler-icons-subset.scss');
export const GENERATED_OUTLINE_FONT = join(ROOT, 'resources/fonts/tabler-icons-subset.woff2');
export const GENERATED_FILLED_FONT = join(ROOT, 'resources/fonts/tabler-icons-filled-subset.woff2');

export const SCAN_DIRS = ['resources/js', 'resources/views', 'app', 'config', 'database', 'routes'];
const SKIP_PATHS = new Set([
    'resources/js/routes',
    'resources/js/actions',
    'resources/js/wayfinder',
    'resources/views/vendor',
]);
const SKIP_NAMES = new Set(['tests', 'node_modules', 'vendor']);
const SCAN_EXTENSIONS = new Set(['.vue', '.ts', '.js', '.mjs', '.php', '.scss', '.css']);

/** Class prefixes that are selectors, not glyphs. */
export const NOT_GLYPHS = new Set(['ti-brand', 'ti-dev']);

/** Names built from a template string that no literal in the sources spells out. */
export const SAFELIST = [];

const TOKEN = /\bti-[a-z0-9]+(?:-[a-z0-9]+)*(?![a-z0-9-])/g;

function* walk(dir) {
    for (const entry of readdirSync(dir).sort()) {
        const path = join(dir, entry);
        if (statSync(path).isDirectory()) {
            if (!SKIP_NAMES.has(entry) && !SKIP_PATHS.has(relative(ROOT, path))) {
                yield* walk(path);
            }
        } else if (SCAN_EXTENSIONS.has(extname(path))) {
            yield path;
        }
    }
}

/** Map of every `ti-*` icon class used by the sources to the files that mention it. */
export function scanUsedIcons() {
    /** @type {Map<string, Set<string>>} */
    const used = new Map();
    for (const dir of SCAN_DIRS) {
        for (const file of walk(join(ROOT, dir))) {
            if (file === GENERATED_CSS) {
                continue;
            }
            for (const [name] of readFileSync(file, 'utf8').matchAll(TOKEN)) {
                if (NOT_GLYPHS.has(name)) {
                    continue;
                }
                const files = used.get(name) ?? new Set();
                files.add(relative(ROOT, file));
                used.set(name, files);
            }
        }
    }
    for (const name of SAFELIST) {
        used.set(`ti-${name}`, new Set(['scripts/icons/lib.mjs (SAFELIST)']));
    }
    return used;
}

/** Map of icon name (without `ti-`) to codepoint, from a Tabler webfont stylesheet. */
export function parseCodepoints(cssPath) {
    const css = readFileSync(cssPath, 'utf8');
    const map = new Map();
    for (const [, name, hex] of css.matchAll(/\.ti-([a-z0-9-]+):before\s*\{\s*content:\s*"\\([0-9a-f]+)"/g)) {
        map.set(name, Number.parseInt(hex, 16));
    }
    return map;
}

export const FILLED_SUFFIX = '-filled';

/** Splits a used class into the font it comes from and the glyph name inside that font. */
export function classifyIcon(className) {
    const name = className.slice('ti-'.length);
    return name.endsWith(FILLED_SUFFIX)
        ? {font: 'filled', glyph: name.slice(0, -FILLED_SUFFIX.length)}
        : {font: 'outline', glyph: name};
}

/** Used classes that match no glyph in the full Tabler fonts, with the files using them. */
export function findUnknownIcons(used = scanUsedIcons()) {
    const fonts = {outline: parseCodepoints(OUTLINE_CSS), filled: parseCodepoints(FILLED_CSS)};
    return [...used]
        .filter(([className]) => {
            const {font, glyph} = classifyIcon(className);
            return !fonts[font].has(glyph);
        })
        .map(([className, files]) => ({className, files: [...files].sort()}));
}

/** Used classes with no rule in the generated stylesheet. */
export function findMissingFromGenerated(used = scanUsedIcons()) {
    const generated = readFileSync(GENERATED_CSS, 'utf8');
    const present = new Set([...generated.matchAll(/\.(ti-[a-z0-9-]+):before/g)].map((m) => m[1]));
    return [...used]
        .filter(([className]) => !present.has(className))
        .map(([className, files]) => ({className, files: [...files].sort()}));
}
