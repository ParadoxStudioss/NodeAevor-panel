export type WorkspaceView = {
    layout: 'list' | 'grid';
    view: 'all' | 'favorites' | 'recent';
    group: string;
    widgets: ('summary' | 'navigation' | 'inventory')[];
};
export type SavedView = WorkspaceView & { name: string };
export type WorkspacePreferences = {
    favorites: string[];
    recent: string[];
    groups: Record<string, string>;
    layout: 'list' | 'grid';
    view: 'all' | 'favorites' | 'recent';
    group: string;
    widgets: WorkspaceView['widgets'];
    saved: SavedView[];
};
export const defaults = (): WorkspacePreferences => ({
    favorites: [],
    recent: [],
    groups: {},
    layout: 'list',
    view: 'all',
    group: '',
    widgets: ['summary', 'navigation'],
    saved: [],
});
const uuidPattern = /^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/;
const ids = (v: unknown): string[] =>
    Array.isArray(v)
        ? Array.from(new Set(v.filter((x): x is string => typeof x === 'string' && uuidPattern.test(x)))).slice(0, 100)
        : [];
export const normalize = (raw: unknown): WorkspacePreferences => {
    const v = (raw && typeof raw === 'object' ? raw : {}) as Partial<WorkspacePreferences>;
    const groups: Record<string, string> = Object.create(null);
    if (v.groups && typeof v.groups === 'object')
        Object.keys(v.groups)
            .slice(0, 100)
            .forEach((id) => {
                const name = v.groups![id];
                if (uuidPattern.test(id) && typeof name === 'string' && name.trim())
                    groups[id] = name.trim().slice(0, 40);
            });
    const widgets = Array.isArray(v.widgets)
        ? Array.from(new Set(v.widgets.filter((x) => x === 'summary' || x === 'navigation' || x === 'inventory')))
        : defaults().widgets;
    const saved: SavedView[] = [];
    if (Array.isArray(v.saved))
        for (const raw of v.saved.slice(0, 20)) {
            if (!raw || typeof raw.name !== 'string' || !raw.name.trim()) continue;
            const name = raw.name.trim().slice(0, 40);
            if (saved.some((x) => x.name === name)) continue;
            const clean = normalize({ layout: raw.layout, view: raw.view, group: raw.group, widgets: raw.widgets });
            saved.push({ name, layout: clean.layout, view: clean.view, group: clean.group, widgets: clean.widgets });
        }
    return {
        favorites: ids(v.favorites),
        recent: ids(v.recent),
        groups,
        layout: v.layout === 'grid' ? 'grid' : 'list',
        view: v.view === 'favorites' || v.view === 'recent' ? v.view : 'all',
        group: typeof v.group === 'string' ? v.group.slice(0, 40) : '',
        widgets,
        saved,
    };
};
export function visibleServers<T extends { uuid: string }>(authorized: T[], p: WorkspacePreferences): T[] {
    const result = authorized.filter(
        (s) =>
            (p.view === 'all' || (p.view === 'favorites' ? p.favorites : p.recent).indexOf(s.uuid) !== -1) &&
            (!p.group || p.groups[s.uuid] === p.group)
    );
    return p.view === 'recent' ? result.sort((a, b) => p.recent.indexOf(a.uuid) - p.recent.indexOf(b.uuid)) : result;
}
export function loadPreferences(key: string): WorkspacePreferences {
    try {
        return normalize(JSON.parse(localStorage.getItem(key) || '{}'));
    } catch (_) {
        return defaults();
    }
}
export function persistPreferences(key: string, value: WorkspacePreferences): void {
    try {
        localStorage.setItem(key, JSON.stringify(normalize(value)));
    } catch (_) {
        /* browser storage unavailable */
    }
}

export function workspaceSelection(p: WorkspacePreferences): string | undefined {
    if (p.view === 'all' && !p.group) return undefined;
    const candidates = p.view === 'all' ? Object.keys(p.groups) : p.view === 'favorites' ? p.favorites : p.recent;
    return candidates.filter((id) => !p.group || p.groups[id] === p.group).join(',') || 'none';
}
export function markRecent(key: string, uuid: string): void {
    const p = loadPreferences(key);
    persistPreferences(key, { ...p, recent: [uuid, ...p.recent.filter((id) => id !== uuid)] });
}

export function saveView(p: WorkspacePreferences, name: string): WorkspacePreferences {
    name = name.trim().slice(0, 40);
    if (!name) return p;
    const { layout, view, group, widgets } = p;
    return normalize({
        ...p,
        saved: [{ name, layout, view, group, widgets }, ...p.saved.filter((x) => x.name !== name)],
    });
}
export function applyView(p: WorkspacePreferences, name: string): WorkspacePreferences {
    const selected = p.saved.find((x) => x.name === name);
    return selected
        ? normalize({
              ...p,
              layout: selected.layout,
              view: selected.view,
              group: selected.group,
              widgets: selected.widgets,
          })
        : p;
}
