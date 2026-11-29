const code = (party: string | {code: string}): string => (typeof party === 'string' ? party : party.code);

type EventArgs = {party: string | {code: string}; event: string};

export const secret = (party: string | {code: string}) => ({
    url: `/parties/${code(party)}/notifications-secret`,
    method: 'post' as const,
});
export const update = (args: EventArgs) => ({
    url: `/parties/${code(args.party)}/notifications/${args.event}`,
    method: 'put' as const,
});
export const test = (args: EventArgs) => ({
    url: `/parties/${code(args.party)}/notifications/${args.event}/test`,
    method: 'post' as const,
});
