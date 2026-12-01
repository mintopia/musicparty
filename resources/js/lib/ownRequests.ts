import {reactive} from 'vue';

const STORAGE_KEY = 'mp-own-requests';
const MAX_REMEMBERED = 200;

function load(): number[] {
    try {
        const parsed: unknown = JSON.parse(window.sessionStorage.getItem(STORAGE_KEY) ?? '[]');
        return Array.isArray(parsed) ? parsed.filter((id): id is number => typeof id === 'number') : [];
    } catch {
        return [];
    }
}

export const ownRequestIds = reactive(new Set<number>(load()));

export function rememberOwnRequest(id: number | null | undefined): void {
    if (typeof id !== 'number' || ownRequestIds.has(id)) {
        return;
    }
    ownRequestIds.add(id);
    try {
        window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify([...ownRequestIds].slice(-MAX_REMEMBERED)));
    } catch {
        return;
    }
}
