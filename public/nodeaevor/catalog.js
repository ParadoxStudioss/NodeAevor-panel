(function () {
    'use strict';
    document.querySelectorAll('[data-catalog]').forEach(function (region) {
        const table = region.querySelector('table');
        const rows = Array.from(table.rows).filter(row => row.querySelector('td'));
        if (!rows.length || region.querySelector('.na-empty')) return;
        const search = document.createElement('input');
        search.type = 'search';
        search.className = 'form-control';
        search.placeholder = region.dataset.catalog;
        search.setAttribute('aria-label', search.placeholder);
        search.setAttribute('aria-controls', table.id);
        const count = document.createElement('span');
        count.setAttribute('role', 'status');
        const tools = document.createElement('div');
        tools.className = 'na-catalog-tools';
        tools.append(search, count);
        region.before(tools);
        const entries = rows.map(row => [row, Array.from(row.cells, cell => cell.textContent.trim()).join(' ').toLowerCase()]);
        function filter() {
            const query = search.value.trim().toLowerCase();
            let visible = 0;
            for (const [row, text] of entries) {
                row.hidden = !text.includes(query);
                if (!row.hidden) visible++;
            }
            count.textContent = visible ? visible + ' of ' + rows.length : 'No matches. Clear the search to see all.';
        }
        search.addEventListener('input', filter);
        filter();
    });

    // Keep the original submitter so Laravel receives the intended action or method.
    document.querySelectorAll('[data-confirm-removal]').forEach(function (button) {
        button.addEventListener('click', function (event) {
            event.preventDefault();
            swal({
                title: button.dataset.confirmRemoval,
                text: 'This permanently removes the record from the panel.',
                type: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Delete'
            }, function (confirmed) {
                if (confirmed && button.isConnected && !button.disabled) button.form.requestSubmit(button);
            });
        });
    });
})();
