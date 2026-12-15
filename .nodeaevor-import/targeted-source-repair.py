"""Deterministic targeted Stage 01 source fixes for the isolated CI checkout."""
from pathlib import Path
import subprocess
assert subprocess.check_output(['git', 'write-tree'], text=True).strip() == 'fda85ddcdf62a57d2969db515895ba541842c7eb'
def replace(path, changes):
    p = Path(path)
    s = p.read_text()
    for old, new in changes:
        assert s.count(old) == 1, (path, old, s.count(old))
        s = s.replace(old, new)
    p.write_text(s)
replace('tools/nodeaevor/migration_snapshot.php', [("'ddl' => hash('sha256', $ddl)", "'ddl' => hash('sha256', $ddl), 'ddl_text' => $ddl")])
replace('tools/nodeaevor/migration_rehearsal.sh', [
    ('import json, pathlib, sys', 'import json, pathlib, sys, difflib'),
    ("                            print(f'  table {table}: schema, row digest, or row count differs', file=sys.stderr)", "\n".join([
        "                            a = source[key].get(table, {})",
        "                            b = other[key].get(table, {})",
        "                            fields = [k for k in sorted(set(a) | set(b)) if a.get(k) != b.get(k)]",
        "                            print(f'  table {table}: {fields}', file=sys.stderr)",
        "                            if table in ('migrations', 'users') and 'ddl_text' in fields:",
        "                                print(''.join(difflib.unified_diff(a.get('ddl_text', '').splitlines(True), b.get('ddl_text', '').splitlines(True), fromfile='source', tofile='target')), file=sys.stderr)",
    ])),
])
code = Path('tools/nodeaevor/migration_rehearsal.sh').read_text().split("<<'PY_COMPARE'\n", 1)[1].split('\nPY_COMPARE', 1)[0]
compile(code, 'logical-comparison', 'exec')
root = Path('resources/scripts/components')
changes = {
    'elements/Checkbox.tsx': [('onChange={(e) => {', 'onChange={(e: React.ChangeEvent<HTMLInputElement>) => {')],
    'elements/Modal.tsx': [('onClick={(e) => e.stopPropagation()}', 'onClick={(e: React.MouseEvent<HTMLDivElement>) => e.stopPropagation()}'), ('onContextMenu={(e) => e.stopPropagation()}', 'onContextMenu={(e: React.MouseEvent<HTMLDivElement>) => e.stopPropagation()}'), ('onMouseDown={(e) => {', 'onMouseDown={(e: React.MouseEvent<HTMLDivElement>) => {')],
    'elements/Switch.tsx': [('onChange={(e) => onChange && onChange(e)}', 'onChange={(e: React.ChangeEvent<HTMLInputElement>) => onChange && onChange(e)}')],
    'elements/dropdown/Dropdown.tsx': [('forwardRef<typeof Menu, Props>', 'forwardRef<HTMLElement, Props>')],
    'server/features/JavaVersionModalFeature.tsx': [('onChange={(e) => setSelectedVersion(e.target.value)}', 'onChange={(e: React.ChangeEvent<HTMLSelectElement>) => setSelectedVersion(e.target.value)}')],
    'server/files/FileEditContainer.tsx': [('onChange={(e) => setMode(e.currentTarget.value)}', 'onChange={(e: React.ChangeEvent<HTMLSelectElement>) => setMode(e.currentTarget.value)}')],
    'server/files/UploadButton.tsx': [('onDragOver={(e) => e.preventDefault()}', 'onDragOver={(e: React.DragEvent<HTMLDivElement>) => e.preventDefault()}'), ('onDrop={(e) => {', 'onDrop={(e: React.DragEvent<HTMLDivElement>) => {')],
    'server/network/AllocationRow.tsx': [('onChange={(e) => setAllocationNotes(e.currentTarget.value)}', 'onChange={(e: React.ChangeEvent<HTMLTextAreaElement>) => setAllocationNotes(e.currentTarget.value)}')],
    'server/startup/VariableBox.tsx': [('onChange={(e) => setVariableValue(e.target.value)}', 'onChange={(e: React.ChangeEvent<HTMLSelectElement>) => setVariableValue(e.target.value)}'), ('onKeyUp={(e) => {', 'onKeyUp={(e: React.KeyboardEvent<HTMLInputElement>) => {')],
}
for name, edits in changes.items():
    replace(root / name, edits)
subprocess.run(['git', 'add', 'resources/scripts/components', 'tools/nodeaevor/migration_rehearsal.sh', 'tools/nodeaevor/migration_snapshot.php'], check=True)
assert subprocess.check_output(['git', 'write-tree'], text=True).strip() == 'ea27391de8d62d695696843d2eee540f02312a19'
print('Exact targeted source tree verified.')
