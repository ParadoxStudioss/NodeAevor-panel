(function () {
    'use strict';
    document.querySelectorAll('[data-filter-list]').forEach(section => {
        const tools = section.querySelector('.na-filter-tools');
        const search = tools.querySelector('input');
        const filter = tools.querySelector('select');
        const count = tools.querySelector('[role=status]');
        const empty = section.querySelector('.na-no-match');
        const rows = Array.from(section.querySelectorAll('[data-state]'), row => ({
            row,
            text: row.textContent.toLowerCase().replace(/\s+/g, ' '),
        }));
        function apply() {
            const query = search.value.trim().toLowerCase();
            let visible = 0;
            for (const { row, text } of rows) {
                const match = filter.value === 'changed'
                    ? row.hasAttribute('data-changed')
                    : !filter.value || row.dataset.state === filter.value;
                row.hidden = !match || !text.includes(query);
                if (!row.hidden) visible++;
            }
            count.textContent = visible + ' of ' + rows.length;
            empty.hidden = visible !== 0;
        }
        tools.hidden = false;
        search.addEventListener('input', apply);
        filter.addEventListener('change', apply);
        apply();
    });

    const form = document.querySelector('.na-operation');
    if (!form) return;
    const action = form.elements.namedItem('action');
    const targets = form.elements.namedItem('targets');
    const expiry = form.elements.namedItem('expiry');
    const status = form.querySelector('#na-target-status');
    function clearReview() {
        form.elements.namedItem('reviewed').checked = false;
        form.elements.namedItem('current_password').value = '';
    }
    function review() {
        const ids = targets.value.trim().split(/[\s,]+/).filter(Boolean);
        let error = '';
        if (targets.value && !ids.length) error = 'Enter at least one ID.';
        else if (ids.length > 25) error = 'Select no more than 25 targets.';
        else if (ids.some(id => !/^[1-9][0-9]{0,9}$/.test(id) || Number(id) > 4294967295)) {
            error = 'Use positive numeric IDs without leading zeros.';
        } else if (new Set(ids).size !== ids.length) error = 'Remove duplicate IDs.';
        targets.setCustomValidity(error);
        targets.setAttribute('aria-invalid', String(Boolean(error)));
        status.textContent = error || (ids.length ? ids.length + ' selected · ' + ids.join(', ') : 'No targets selected');
        clearReview();
    }
    function configure() {
        const suspend = action.value === 'suspend';
        form.querySelector('#na-schedule').hidden = !suspend;
        expiry.disabled = !suspend;
        form.querySelector('#na-target-label').textContent = suspend ? 'Server IDs' : 'User IDs';
        form.querySelector('#na-effect').textContent = suspend
            ? 'Suspension restricts server access and retains server data.'
            : 'Revocation signs users out of tracked sessions. It runs at the next worker poll.';
        review();
    }
    action.addEventListener('change', () => {
        // Numeric identifiers can refer to unrelated users and servers.
        targets.value = '';
        expiry.value = '';
        configure();
    });
    targets.addEventListener('input', review);
    expiry.addEventListener('input', clearReview);
    configure();
})();
