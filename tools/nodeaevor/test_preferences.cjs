const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const test = require('node:test');
const source = fs.readFileSync(require('node:path').join(__dirname, '../../public/nodeaevor/preferences.js'), 'utf8');
function fixture(stored = {}, osDark = true, osReduced = false, rejectStorage = false) {
    const values = new Map(Object.entries(stored)); const callbacks = {}, windowCallbacks = {}, mediaCallbacks = {};
    const root = { dataset: {} };
    const media = { '(prefers-color-scheme: dark)': {matches: osDark}, '(prefers-reduced-motion: reduce)': {matches: osReduced} };
    class Element { constructor(name) { this.name = name; } closest(selector) {
        // An ordinary click has no preference control, but the root carries the effective motion state.
        if (!this.name) return root.dataset.naMotion && selector.split(',').includes('[data-na-motion]') ? new Element('data-na-motion') : null;
        return this;
    } hasAttribute(name) { return name === this.name; } }
    const document = { documentElement: root, querySelectorAll: () => [], addEventListener: (n,f) => {callbacks[n] = f;} };
    const window = { matchMedia: (n) => Object.assign(media[n], { addEventListener: (_,f) => {mediaCallbacks[n] = f;} }), addEventListener: (n,f) => {windowCallbacks[n] = f;}, dispatchEvent: () => {} };
    const localStorage = {getItem: k => { if (rejectStorage) throw Error('denied'); return values.get(k) || null; }, setItem: (k,v) => { if (rejectStorage) throw Error('denied'); values.set(k,v); }};
    vm.runInNewContext(source, {document,window,localStorage,Element,Event: class {}});
    return {root,values,click: n => callbacks.click({target:new Element(n)}), media, mediaCallbacks,windowCallbacks};
}
const themeKey = 'na:appearance:theme:v1';
test('dark default respects reduced motion even on a light OS', () => {
    const f = fixture({}, false, true);
    assert.equal(f.root.dataset.theme, 'dark');
    assert.equal(f.root.dataset.naMotion, 'off');
});
test('cycles light, system and dark and persists the choice', () => {
    const f = fixture({}, false);
    for (const [choice, effective] of [['light', 'light'], ['system', 'light'], ['dark', 'dark']]) {
        f.click('data-na-theme');
        assert.equal(f.root.dataset.theme, effective);
        assert.equal(f.values.get(themeKey), choice);
    }
});
test('explicit motion preference respects OS override', () => {
    const f = fixture({}, true, true);
    f.click('data-na-motion');
    assert.equal(f.root.dataset.naMotion, 'off');
    f.click('data-na-motion');
    assert.equal(f.root.dataset.naMotion, 'off');
});
test('invalid saved values and unavailable storage fail safely', () => {
    const f = fixture({[themeKey]: '<script>', 'na:appearance:motion:v1': 'invalid'}, false);
    assert.equal(f.root.dataset.theme, 'dark');
    assert.equal(f.root.dataset.naMotionChoice, 'system');
    const denied = fixture({}, true, false, true);
    denied.click('data-na-theme');
    assert.equal(denied.root.dataset.theme, 'light');
    assert.equal(denied.values.has(themeKey), false);
});
test('OS changes affect only system mode', () => {
    const query = '(prefers-color-scheme: dark)';
    for (const choice of ['system', 'dark']) {
        const f = fixture({[themeKey]: choice}, true);
        f.media[query].matches = false;
        f.mediaCallbacks[query]();
        assert.equal(f.root.dataset.theme, choice === 'system' ? 'light' : 'dark');
    }
});

test('ordinary page clicks leave the user motion choice alone', () => {
    const f = fixture();
    f.click(null);
    assert.equal(f.root.dataset.naMotionChoice, 'system');
    assert.equal(f.values.has('na:appearance:motion:v1'), false);
    f.click('data-na-motion');
    f.click(null);
    assert.equal(f.root.dataset.naMotionChoice, 'off');
});
