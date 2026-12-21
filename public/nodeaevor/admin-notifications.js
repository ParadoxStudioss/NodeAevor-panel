(() => {
    'use strict';
    const bell = document.getElementById('na-admin-notification-bell');
    const banners = document.getElementById('na-admin-notification-banners');
    if (!bell || !banners) return;
    let generation = 0;
    const clear = () => { bell.textContent = ''; bell.parentElement.setAttribute('aria-label', 'Notification center'); banners.replaceChildren(); };
    const load = async () => {
        if (document.hidden) return;
        const current = ++generation;
        try {
            const response = await fetch('/api/client/nodeaevor/notifications?summary=1', {credentials: 'same-origin', cache: 'no-store', headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
            if (!response.ok) throw new Error('unavailable');
            const data = await response.json();
            if (generation !== current || document.hidden) return;
            clear();
            if (Number.isSafeInteger(data.unread) && data.unread >= 0) {
                bell.textContent = data.unread ? (data.unread > 99 ? '99+' : String(data.unread)) : '';
                bell.parentElement.setAttribute('aria-label', `Notification center, ${data.unread} unread`);
            }
            for (const item of Array.isArray(data.banners) ? data.banners.slice(0, 5) : []) {
                const panel = document.createElement('section'); panel.className = 'alert alert-info';
                const title = document.createElement('strong'); title.textContent = item.title;
                const body = document.createElement('p'); body.style.whiteSpace = 'pre-wrap'; body.style.overflowWrap = 'anywhere'; body.textContent = item.body;
                panel.append(title, body);
                if (item.required_ack && !item.acked_at) { const link = document.createElement('a'); link.href = '/account/notifications'; link.textContent = 'Review and acknowledge in notification center'; panel.append(link); }
                banners.append(panel);
            }
        } catch { if (generation === current) clear(); }
    };
    document.addEventListener('visibilitychange', () => { ++generation; clear(); if (!document.hidden) load(); });
    window.addEventListener('focus', () => { ++generation; clear(); load(); });
    window.setInterval(load, 30000); load();
})();
