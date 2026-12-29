export type LogLevel = 'info' | 'warning' | 'error' | 'lifecycle';
export interface LogLine {
    time: number;
    level: LogLevel;
    text: string;
}
export const MAX_LINES = 500;
export const MAX_LINE_LENGTH = 2048;
// Remove terminal control sequences from the secondary plain-text viewer. Never render HTML.
export function cleanLine(value: string): string {
    return (
        value
            .slice(0, MAX_LINE_LENGTH * 2)
            // eslint-disable-next-line no-control-regex -- Strip terminal control sequences before display.
            .replace(/\x1b\][^\x07\x1b]*(?:\x07|\x1b\\|$)/g, '')
            // eslint-disable-next-line no-control-regex -- Strip terminal control sequences before display.
            .replace(/\x1b\[[0-?]*[ -/]*[@-~]/g, '')
            // eslint-disable-next-line no-control-regex -- Strip terminal control sequences before display.
            .replace(/[\x00-\x1f\x7f-\x9f]/g, ' ')
            .slice(0, MAX_LINE_LENGTH)
    );
}
// Deliberately conservative best-effort masking; not a guarantee of secret-free logs.
export function redact(value: string): string {
    return value
        .replace(/\bBearer\s+[^\s,;]+/gi, 'Bearer [redacted]')
        .replace(
            /\b(password|passwd|secret|token|api[_-]?key|authorization|access[_-]?key)\b\s*[:=]\s*(?:"[^"]*"|'[^']*'|[^\s,;]+)/gi,
            '$1=[redacted]'
        )
        .replace(/(https?:\/\/)[^\s/@:]+:[^\s/@]+@/gi, '$1[redacted]@');
}
export function classify(value: string): LogLevel {
    if (/\b(error|fatal|exception|panic|failed)\b/i.test(value)) return 'error';
    if (/\b(warn|warning)\b/i.test(value)) return 'warning';
    return 'info';
}
export function appendLog(lines: LogLine[], raw: string, level?: LogLevel, time = Date.now()): void {
    const text = redact(cleanLine(raw));
    lines.push({ time, level: level || classify(text), text });
    if (lines.length > MAX_LINES) lines.splice(0, lines.length - MAX_LINES);
}
export function filterLogs(lines: LogLine[], level: LogLevel | 'all', query: string): LogLine[] {
    const needle = query.slice(0, 120).toLowerCase();
    return lines.filter(
        (line) => (level === 'all' || line.level === level) && line.text.toLowerCase().includes(needle)
    );
}
export function exportLogs(lines: LogLine[]): string {
    return lines.map((line) => `${new Date(line.time).toISOString()} [${line.level}] ${redact(line.text)}`).join('\n');
}
export function pinCommand(commands: string[], command: string): string[] {
    const value = command.trim();
    // eslint-disable-next-line no-control-regex -- Reject ASCII controls in untrusted input.
    if (!value || redact(value) !== value || value.length > 512 || /[\x00-\x1f\x7f]/.test(value)) return commands;
    return [value, ...commands.filter((x) => x !== value)].slice(0, 12);
}

// Fixed-width regex subset. No groups, alternation, quantifiers or backreferences.
// This limits matching work to O(line length × pattern length) without a worker or native dependency.
export function compileSafePattern(value: string): RegExp | null {
    if (!value || value.length > 64) return null;
    let inClass = false,
        classLength = 0;
    for (let i = 0; i < value.length; i++) {
        const ch = value[i];
        if (ch === '\\') {
            const escaped = value[++i];
            if (!escaped || !'dDsSwW.^$[]\\*+?{}()|-'.includes(escaped)) return null;
            if (inClass) classLength++;
            continue;
        }
        if (inClass) {
            if (ch === '[') return null;
            if (ch === ']') {
                if (!classLength) return null;
                inClass = false;
            } else classLength++;
            continue;
        }
        if (ch === '[') {
            inClass = true;
            classLength = 0;
            continue;
        }
        if ('*+?{}()|]'.includes(ch)) return null;
        if ((ch === '^' && i !== 0) || (ch === '$' && i !== value.length - 1)) return null;
    }
    if (inClass) return null;
    try {
        return new RegExp(value, 'i');
    } catch (_) {
        return null;
    }
}
export function filterPattern(lines: LogLine[], level: LogLevel | 'all', pattern: RegExp): LogLine[] {
    return lines.filter((line) => (level === 'all' || line.level === level) && pattern.test(line.text));
}
export interface LogView {
    id: number;
    level: LogLevel | 'all';
    query: string;
    regex: boolean;
}
export function newLogView(id: number): LogView {
    return { id, level: 'all', query: '', regex: false };
}
export function updateLogView(views: LogView[], id: number, patch: Partial<Omit<LogView, 'id'>>): LogView[] {
    return views.map((v) => (v.id === id ? { ...v, ...patch } : v));
}
