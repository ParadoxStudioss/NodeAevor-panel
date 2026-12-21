/* Progressive enhancement of the already-rendered, middleware-protected admin navigation. */
(function () {
    'use strict';
    function init() {
        var trigger = document.getElementById('na-admin-search');
        if (!trigger || typeof HTMLDialogElement === 'undefined' || !HTMLDialogElement.prototype.showModal) return;
        var dialog = document.createElement('dialog');
        dialog.className = 'na-admin-dialog na-palette';
        dialog.setAttribute('aria-labelledby', 'na-admin-search-title');
        var heading = document.createElement('h2'); heading.id = 'na-admin-search-title'; heading.textContent = 'Find an administration page';
        var input = document.createElement('input'); input.type = 'search'; input.placeholder = 'Search…'; input.setAttribute('aria-label', 'Find an administration page');
        var results = document.createElement('div'); results.className = 'na-palette-results';
        var close = document.createElement('button'); close.type = 'button'; close.className = 'na-button'; close.textContent = 'Close';
        close.addEventListener('click', function () { dialog.close(); });
        var previous;
        function render() {
            var term = input.value.trim().toLowerCase(); results.replaceChildren();
            // A navigation projection only. Never copy actions, tokens, or arbitrary DOM HTML.
            document.querySelectorAll('.main-sidebar .sidebar-menu > li > a').forEach(function (link) {
                var url = new URL(link.href, location.href), label = link.textContent.trim();
                if (url.origin !== location.origin || !url.pathname.startsWith('/admin') || !label.toLowerCase().includes(term)) return;
                var item = document.createElement('a'); item.className = 'na-palette-result'; item.href = url.pathname + url.search; item.textContent = label; results.append(item);
            });
            if (!results.childElementCount) { var empty = document.createElement('p'); empty.textContent = 'No matching pages.'; results.append(empty); }
        }
        input.addEventListener('input', render);
        dialog.append(heading, input, results, close); document.body.append(dialog);
        function open() {
            if (dialog.open) return;
            if (document.querySelector('.modal.in, .sweet-alert.visible')) return;
            previous = document.activeElement; input.value = ''; render(); dialog.showModal(); input.focus();
        }
        trigger.hidden = false; trigger.addEventListener('click', open);
        dialog.addEventListener('close', function () { if (previous && previous.isConnected) previous.focus(); });
        window.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && !e.altKey && e.key.toLowerCase() === 'k' && !e.repeat && !document.querySelector('.modal.in, .sweet-alert.visible')) {
                e.preventDefault(); if (dialog.open) dialog.close(); else open();
            }
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true }); else init();
})();
