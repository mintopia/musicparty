export interface IconUse {
    className: string;
    files: string[];
}
export const ROOT: string;
export const OUTLINE_CSS: string;
export const FILLED_CSS: string;
export const OUTLINE_FONT: string;
export const FILLED_FONT: string;
export const GENERATED_CSS: string;
export const GENERATED_OUTLINE_FONT: string;
export const GENERATED_FILLED_FONT: string;
export const SAFELIST: string[];
export function scanUsedIcons(): Map<string, Set<string>>;
export function parseCodepoints(cssPath: string): Map<string, number>;
export function classifyIcon(className: string): {font: 'outline' | 'filled'; glyph: string};
export function findUnknownIcons(used?: Map<string, Set<string>>): IconUse[];
export function findMissingFromGenerated(used?: Map<string, Set<string>>): IconUse[];
