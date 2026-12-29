// A refresh can replace entries without changing the number of rows.
export function fileSelection(visible: string[], selected: string[]) {
    const names = new Set(visible);
    const current = selected.filter((name) => names.has(name));
    return {
        current,
        checked: names.size > 0 && current.length === names.size,
        mixed: current.length > 0 && current.length < names.size,
    };
}
