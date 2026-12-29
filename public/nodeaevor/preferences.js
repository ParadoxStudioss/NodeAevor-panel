/* Public appearance preferences only. No account IDs, tokens, or authorization state. */
(function () {
    'use strict';
    var root = document.documentElement;
    var themeKey = 'na:appearance:theme:v1', motionKey = 'na:appearance:motion:v1';
    var themes = ['system', 'dark', 'light'];
    var dark = window.matchMedia('(prefers-color-scheme: dark)');
    var reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
    function read(key) { try { return localStorage.getItem(key); } catch (_) { return null; } }
    function write(key, value) { try { localStorage.setItem(key, value); } catch (_) { /* session-only */ } }
    function preferredTheme() {
        var saved = read(themeKey);
        return themes.indexOf(saved) >= 0 ? saved : 'dark';
    }
    var theme = preferredTheme();
    var motion = read(motionKey) === 'off' ? 'off' : 'system';
    function apply() {
        root.dataset.theme = theme === 'system' ? (dark.matches ? 'dark' : 'light') : theme;
        root.dataset.naThemeChoice = theme;
        root.dataset.naMotion = motion === 'off' || reduced.matches ? 'off' : 'on';
        root.dataset.naMotionChoice = motion;
        document.querySelectorAll('button[data-na-theme]').forEach(function (b) { b.setAttribute('aria-label', 'Theme: ' + theme + '. Cycle theme'); b.setAttribute('title', 'Theme: ' + theme); });
        document.querySelectorAll('button[data-na-motion]').forEach(function (b) { b.setAttribute('aria-pressed', String(motion === 'off')); b.setAttribute('title', 'Motion: ' + motion); });
        window.dispatchEvent(new Event('nodeaevor:appearance'));
    }
    document.addEventListener('click', function (e) {
        var target = e.target instanceof Element && e.target.closest('button[data-na-theme],button[data-na-motion]');
        if (!target) return;
        if (target.hasAttribute('data-na-theme')) { theme = themes[(themes.indexOf(theme) + 1) % themes.length]; write(themeKey, theme); }
        else { motion = motion === 'off' ? 'system' : 'off'; write(motionKey, motion); }
        apply();
    });
    [dark, reduced].forEach(function (query) { if (query.addEventListener) query.addEventListener('change', apply); else query.addListener(apply); });
    window.addEventListener('storage', function (e) { if (e.key === themeKey || e.key === motionKey) { theme = preferredTheme(); motion = read(motionKey) === 'off' ? 'off' : 'system'; apply(); } });
    document.addEventListener('DOMContentLoaded', apply, { once: true });
    apply();
})();
