(() => {
    const toggle = document.querySelector('[data-rail-toggle]');
    if (!toggle) return;
    const links = document.getElementById(toggle.getAttribute('aria-controls'));
    const mobile = matchMedia('(max-width: 900px)');
    let compact = false;
    let open = false;
    function sync() {
        const expanded = mobile.matches ? open : !compact;
        toggle.setAttribute('aria-expanded', String(expanded));
        toggle.title = expanded ? 'Collapse staff tools' : 'Expand staff tools';
        links.hidden = mobile.matches && !open;
        toggle.closest('.na-staff-shell').classList.toggle('is-compact', !mobile.matches && compact);
    }
    toggle.hidden = false;
    toggle.addEventListener('click', () => {
        if (mobile.matches) open = !open;
        else compact = !compact;
        sync();
    });
    links.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || !mobile.matches) return;
        open = false;
        toggle.focus();
        sync();
    });
    mobile.addEventListener('change', () => {
        open = links.contains(document.activeElement);
        sync();
    });
    sync();
})();
