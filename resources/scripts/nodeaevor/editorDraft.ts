export const MAX_DRAFT_LENGTH = 1048576;
export interface Draft {
    content: string;
    revision: string | null;
}
export function readDraft(key: string): Draft | null {
    try {
        const raw = JSON.parse(sessionStorage.getItem(key) || 'null');
        if (
            !raw ||
            typeof raw.content !== 'string' ||
            raw.content.length > MAX_DRAFT_LENGTH ||
            (raw.revision !== null && !/^[a-f0-9]{64}$/.test(raw.revision))
        )
            return null;
        return raw;
    } catch (_) {
        return null;
    }
}
export function storeDraft(key: string, draft: Draft | null): boolean {
    try {
        if (!draft) sessionStorage.removeItem(key);
        else if (draft.content.length <= MAX_DRAFT_LENGTH) sessionStorage.setItem(key, JSON.stringify(draft));
        else return false;
        return true;
    } catch (_) {
        return false;
    }
}
export function draftMatches(draft: Draft, revision: string | null): boolean {
    return draft.revision === revision;
}
