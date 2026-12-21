const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const test = require('node:test');
const source = fs.readFileSync(require('node:path').join(__dirname, '../../public/nodeaevor/preferences.js'), 'utf8');
function fixture(stored = {}, osDark = true, osReduced = false, rejectStorage = false) {
    const values = new Map(Object.entries(stored)); const callbacks = {}, windowCallbacks = {}, mediaCallbacks = {};
    const root = { dataset: {} };
    const media = { '(prefers-color-scheme: dark)': {matches: osDark}, '(prefers-reduced-motion: reduce)': {matches: osReduced} };
    class Element { constructor(name) { this.name = name; } closest() { return this; } hasAttribute(name) { return name === this.name; } }
    const document = { documentElement: root, querySelectorAll: () => [], addEventListener: (n,f) => {callbacks[n] = f;} };
    const window = { matchMedia: (n) => Object.assign(media[n], { addEventListener: (_,f) => {mediaCallbacks[n] = f;} }), addEventListener: (n,f) => {windowCallbacks[n] = f;}, dispatchEvent: () => {} };
    const localStorage = {getItem: k => { if (rejectStorage) throw Error('denied'); return values.get(k) || null; }, setItem: (k,v) => { if (rejectStorage) throw Error('denied'); values.set(k,v); }};
    vm.runInNewContext(source, {document,window,localStorage,Element,Event: class {}});
    return {root,values,click: n => callbacks.click({target:new Element(n)}), media, mediaCallbacks,windowCallbacks};
}
test('system dark and accessible reduced motion default', () => { const f=fixture({},true,true); assert.equal(f.root.dataset.theme,'dark'); assert.equal(f.root.dataset.naMotion,'off'); });
test('cycles system dark light and persists preference', () => { const f=fixture({},false); assert.equal(f.root.dataset.theme,'light'); f.click('data-na-theme'); assert.equal(f.root.dataset.theme,'dark'); f.click('data-na-theme'); assert.equal(f.root.dataset.theme,'light'); assert.equal(f.values.get('na:appearance:theme:v1'),'light'); });
test('explicit motion preference respects OS override', () => { const f=fixture({},true,true); f.click('data-na-motion'); assert.equal(f.root.dataset.naMotion,'off'); f.click('data-na-motion'); assert.equal(f.root.dataset.naMotion,'off'); });
test('invalid persisted values and unavailable storage fail safely', () => { const f=fixture({'na:appearance:theme:v1':'<script>','na:appearance:motion:v1':'invalid'},false); assert.equal(f.root.dataset.theme,'light'); const denied=fixture({},true,false,true); denied.click('data-na-theme'); assert.equal(denied.root.dataset.theme,'dark'); });
test('OS change updates system mode', () => { const f=fixture({},true); f.media['(prefers-color-scheme: dark)'].matches=false; f.mediaCallbacks['(prefers-color-scheme: dark)'](); assert.equal(f.root.dataset.theme,'light'); });
