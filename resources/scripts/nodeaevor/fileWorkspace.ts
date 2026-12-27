export const MAX_DIRECTORIES = 20;
export const MAX_SEARCH_FILES = 24;
export const MAX_SEARCH_BYTES = 65536;
export const MAX_ENTRIES = 600;
export interface Entry {
    name: string;
    isFile: boolean;
    isSymlink: boolean;
    size: number;
    isEditable: () => boolean;
}
export interface SearchResult {
    path: string;
    kind: 'file' | 'directory';
    line?: number;
}
export function safeChild(parent: string, name: string): string | null {
    if (
        !parent.startsWith('/') ||
        // eslint-disable-next-line no-control-regex -- Reject ASCII controls in untrusted input.
        /[\x00-\x1f\x7f%\\]/.test(parent) ||
        parent.split('/').some((p, i) => i > 0 && (p === '.' || p === '..' || (!p && parent !== '/'))) ||
        !name ||
        name === '.' ||
        name === '..' ||
        // eslint-disable-next-line no-control-regex -- Reject ASCII controls in untrusted input.
        /[\x00-\x1f\x7f%\\/]/.test(name)
    )
        return null;
    const path = (parent === '/' ? '' : parent) + '/' + name;
    return path.length <= 1024 ? path : null;
}
export function safePath(path: unknown): path is string {
    if (typeof path !== 'string' || path === '/') return false;
    const parts = path.split('/');
    return (
        parts[0] === '' &&
        parts.length > 1 &&
        parts.slice(1).every((p) => !!p && safeChild('/', p) !== null) &&
        path.length <= 1024
    );
}
export function rememberPath(paths: string[], path: string, max = 12): string[] {
    return safePath(path) ? [path, ...paths.filter((p) => p !== path)].slice(0, max) : paths;
}
export function readPaths(key: string): string[] {
    try {
        const v: unknown = JSON.parse(sessionStorage.getItem(key) || '[]');
        return Array.isArray(v) ? Array.from(new Set(v.filter(safePath))).slice(0, 12) : [];
    } catch (_) {
        return [];
    }
}
export function writePaths(key: string, paths: string[]): void {
    try {
        sessionStorage.setItem(key, JSON.stringify(paths.filter(safePath).slice(0, 12)));
    } catch (_) {
        /* no storage */
    }
}
// Caller supplies only authorized stock list and bounded editor snapshot APIs.
// Breadth-first, sequential, no symlink traversal, no snippets retained or exported.
export async function searchFiles(
    root: string,
    query: string,
    content: boolean,
    list: (path: string) => Promise<Entry[]>,
    read: (path: string, query: string) => Promise<{ line: number | null; skipped: boolean }>,
    active: () => boolean
): Promise<{ results: SearchResult[]; limited: boolean; skipped: number }> {
    if (root !== '/' && !safePath(root)) throw new Error('Unsupported directory path.');
    const needle = query.trim().slice(0, 120).toLowerCase();
    if (!needle) return { results: [], limited: false, skipped: 0 };
    const queue = [root],
        results: SearchResult[] = [];
    let directories = 0,
        inspected = 0,
        entries = 0,
        skipped = 0,
        limited = false;
    while (queue.length && active() && directories < MAX_DIRECTORIES && entries < MAX_ENTRIES && results.length < 100) {
        const parent = queue.shift()!;
        directories++;
        const children = await list(parent); // fail closed: do not continue on a revoked or failed list request
        if (!active()) break;
        for (const child of children) {
            if (!active()) break;
            if (++entries > MAX_ENTRIES || results.length >= 100) {
                limited = true;
                break;
            }
            const path = safeChild(parent, child.name);
            if (!path || child.isSymlink) {
                skipped++;
                continue;
            }
            if (!child.isFile && queue.length + directories < MAX_DIRECTORIES) queue.push(path);
            else if (!child.isFile) limited = true;
            if (!content && child.name.toLowerCase().includes(needle))
                results.push({ path, kind: child.isFile ? 'file' : 'directory' });
            if (content && child.isFile && child.isEditable() && child.size >= 0 && child.size <= MAX_SEARCH_BYTES) {
                if (inspected >= MAX_SEARCH_FILES) {
                    limited = true;
                    continue;
                }
                inspected++;
                const value = await read(path, needle);
                if (!active()) break;
                if (value.skipped) {
                    skipped++;
                    continue;
                }
                if (value.line !== null) results.push({ path, kind: 'file', line: value.line });
            } else if (content && child.isFile) skipped++;
        }
    }
    return { results: active() ? results : [], limited: limited || queue.length > 0, skipped };
}
// Bounded line comparison: prefix/suffix trimming, not a full diff or merge algorithm.
export function changedLines(
    before: string,
    after: string
): { first: number; removed: string[]; added: string[]; truncated: boolean } {
    const a = before.split(/\r?\n/),
        b = after.split(/\r?\n/);
    let start = 0,
        endA = a.length,
        endB = b.length;
    while (start < endA && start < endB && a[start] === b[start]) start++;
    while (endA > start && endB > start && a[endA - 1] === b[endB - 1]) {
        endA--;
        endB--;
    }
    return {
        first: start + 1,
        removed: a.slice(start, Math.min(endA, start + 60)).map((x) => x.slice(0, 1000)),
        added: b.slice(start, Math.min(endB, start + 60)).map((x) => x.slice(0, 1000)),
        truncated:
            endA - start > 60 ||
            endB - start > 60 ||
            a.slice(start, Math.min(endA, start + 60)).some((x) => x.length > 1000) ||
            b.slice(start, Math.min(endB, start + 60)).some((x) => x.length > 1000),
    };
}
