export const POPUP_LOGIN_MESSAGE_TYPE = 'musicparty:login';

export interface PopupLoginMessage {
    type: typeof POPUP_LOGIN_MESSAGE_TYPE;
    status: 'success' | 'error';
    code: string | null;
    nonce: string;
    message: string | null;
}

export function buildPopupLoginMessage(fields: Omit<PopupLoginMessage, 'type'>): PopupLoginMessage {
    return {type: POPUP_LOGIN_MESSAGE_TYPE, ...fields};
}

export function isPopupLoginMessage(data: unknown): data is PopupLoginMessage {
    return typeof data === 'object' && data !== null && (data as {type?: unknown}).type === POPUP_LOGIN_MESSAGE_TYPE;
}
