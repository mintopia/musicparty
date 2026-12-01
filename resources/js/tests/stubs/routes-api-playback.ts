export const refresh = (party: string | {party: string}) => ({
    url: `/api/v1/parties/${typeof party === 'string' ? party : party.party}/playback/refresh`,
    method: 'post' as const,
});

export const start = (party: string | {party: string}) => ({
    url: `/api/v1/parties/${typeof party === 'string' ? party : party.party}/playback/start`,
    method: 'post' as const,
});

export const transfer = (party: string | {party: string}) => ({
    url: `/api/v1/parties/${typeof party === 'string' ? party : party.party}/playback/transfer`,
    method: 'post' as const,
});
