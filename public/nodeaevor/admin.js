/* Progressive enhancement of the already-rendered, middleware-protected admin navigation. */
(function () {
    'use strict';
    // SweetAlert reuses a single dialog, including for warnings without a heading.
    function setupConfirmations() {
        const dialog = document.querySelector('.sweet-alert');
        if (!dialog) return;
        const title = dialog.querySelector('h2');
        const message = dialog.querySelector('p');
        if (!title || !message) return;
        title.id = 'na-confirm-title';
        message.id = 'na-confirm-message';
        dialog.setAttribute('role', 'alertdialog');
        dialog.setAttribute('aria-modal', 'true');
        function describe() {
            const titled = Boolean(title.textContent.trim());
            dialog.setAttribute('aria-labelledby', titled ? title.id : message.id);
            if (titled) dialog.setAttribute('aria-describedby', message.id);
            else dialog.removeAttribute('aria-describedby');
        }
        describe();
        new MutationObserver(describe).observe(title, { childList: true, characterData: true, subtree: true });
    }
    if (document.querySelector('.sweet-alert')) {
        setupConfirmations();
    } else {
        const firstDialog = new MutationObserver(function () {
            if (!document.querySelector('.sweet-alert')) return;
            firstDialog.disconnect();
            setupConfirmations();
        });
        firstDialog.observe(document.body, { childList: true });
    }

    function setupRail() {
        const rail = document.getElementById('na-admin-navigation');
        const toggle = document.getElementById('na-rail-toggle');
        if (!rail || !toggle) return;
        const close = document.getElementById('na-rail-close');
        const shade = document.getElementById('na-rail-shade');
        const mobile = window.matchMedia('(max-width: 767px)');
        const key = 'na:admin:compact:v1';
        const body = document.body;
        const links = Array.from(rail.querySelectorAll('.sidebar-menu a'));
        let compact = false;
        try { compact = localStorage.getItem(key) === 'yes'; } catch (_) { /* Session only. */ }
        let best;
        for (const link of links) {
            const path = link.pathname;
            link.title = link.textContent.trim();
            link.setAttribute('aria-label', link.title);
            if (path === location.pathname || (path !== '/admin' && location.pathname.startsWith(path + '/'))) {
                if (!best || path.length > best.pathname.length) best = link;
            }
        }
        if (best) {
            best.parentElement.classList.add('active');
            best.setAttribute('aria-current', best.pathname === location.pathname ? 'page' : 'location');
        }
        rail.querySelectorAll('li.header').forEach(header => {
            if (!header.nextElementSibling || header.nextElementSibling.classList.contains('header')) header.hidden = true;
        });
        function render(open) {
            const drawer = mobile.matches && open;
            body.classList.toggle('na-compact', !mobile.matches && compact);
            body.classList.toggle('na-drawer-open', drawer);
            toggle.setAttribute('aria-expanded', String(mobile.matches ? drawer : !compact));
            shade.hidden = !drawer;
            rail.inert = mobile.matches && !drawer;
            document.querySelectorAll('.main-header,.content-wrapper,.main-footer,.na-skip').forEach(el => el.inert = drawer);
            if (drawer) {
                rail.setAttribute('role', 'dialog');
                rail.setAttribute('aria-modal', 'true');
                close.focus();
            } else {
                rail.removeAttribute('role');
                rail.removeAttribute('aria-modal');
            }
        }
        function dismiss() { render(false); toggle.focus(); }
        toggle.addEventListener('click', () => {
            if (!mobile.matches) {
                compact = !compact;
                try { localStorage.setItem(key, compact ? 'yes' : 'no'); } catch (_) { /* Session only. */ }
            }
            render(true);
        });
        close.addEventListener('click', dismiss);
        shade.addEventListener('click', dismiss);
        rail.addEventListener('keydown', e => {
            if (!mobile.matches || shade.hidden) return;
            if (e.key === 'Escape') { e.preventDefault(); dismiss(); }
            if (e.key === 'Tab') {
                const last = links[links.length - 1];
                if (e.shiftKey && document.activeElement === close) { e.preventDefault(); last.focus(); }
                else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); close.focus(); }
            }
        });
        mobile.addEventListener('change', () => {
            if (rail.contains(document.activeElement)) dismiss();
            else render(false);
        });
        render(false);
        if (best) rail.scrollTop = Math.max(0, best.offsetTop - rail.clientHeight / 2);
    }

    function init() {
        setupRail();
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
                if (url.origin !== location.origin || !/^\/(admin|staff)(\/|$)/.test(url.pathname) || !label.toLowerCase().includes(term)) return;
                var item = document.createElement('a'); item.className = 'na-palette-result'; item.href = url.pathname + url.search; item.textContent = label; results.append(item);
            });
            if (!results.childElementCount) { var empty = document.createElement('p'); empty.textContent = 'No matching pages.'; results.append(empty); }
        }
        input.addEventListener('input', render);
        dialog.append(heading, input, results, close); document.body.append(dialog);
        function open() {
            if (dialog.open || document.body.classList.contains('na-drawer-open')) return;
            if (document.querySelector('.modal.in, .sweet-alert.visible')) return;
            previous = document.activeElement; input.value = ''; render(); dialog.showModal(); input.focus();
        }
        trigger.hidden = false; trigger.addEventListener('click', open);
        dialog.addEventListener('close', function () { if (previous && previous.isConnected) previous.focus(); });
        window.addEventListener('keydown', function (e) {
            if (document.body.classList.contains('na-drawer-open')) return;
            if ((e.ctrlKey || e.metaKey) && !e.altKey && e.key.toLowerCase() === 'k' && !e.repeat && !document.querySelector('.modal.in, .sweet-alert.visible')) {
                e.preventDefault(); if (dialog.open) dialog.close(); else open();
            }
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true }); else init();
})();
