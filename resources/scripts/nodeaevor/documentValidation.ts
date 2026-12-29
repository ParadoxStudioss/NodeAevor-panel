import { CORE_SCHEMA, load } from 'js-yaml';

export const documentFormat = (path: string): 'JSON' | 'YAML' | null => {
    if (/\.json$/i.test(path)) return 'JSON';
    if (/\.ya?ml$/i.test(path)) return 'YAML';
    return null;
};

/** Local syntax check only: never send content to a third party, report excerpts, or run custom tags. */
export function validateDocument(path: string, text: string): string {
    const format = documentFormat(path);
    if (!format) return 'No syntax checker for this file type.';
    if (text.length > 65536 || new TextEncoder().encode(text).length > 65536) return 'Validation is limited to 64 KiB.';
    // This deliberately conservative subset avoids alias expansion and custom tags.
    if (format === 'YAML' && /(?:^|[\s[\]{},])(?:[&*!]|%)/m.test(text)) {
        return 'YAML anchors, aliases, directives and tags are not supported by this checker.';
    }
    try {
        if (format === 'JSON') JSON.parse(text);
        else load(text, { schema: CORE_SCHEMA, maxDepth: 32 });
        return 'Valid ' + format + ' syntax.';
    } catch (e) {
        const mark = (e as { mark?: { line?: number } })?.mark;
        const line = mark && typeof mark.line === 'number' && mark.line >= 0 ? ' at line ' + (mark.line + 1) : '';
        return 'Invalid ' + format + ' syntax' + line + '. Review your document before saving.';
    }
}
