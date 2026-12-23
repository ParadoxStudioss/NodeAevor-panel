/* Progressive enhancement: no network requests and no credential/startup/variable values in the review summary. */
(function () {
    'use strict';
    function init() {
        var form = document.getElementById('na-provision-form');
        if (!form) return;
        var rows = Array.from(form.children).filter(function (e) { return e.classList.contains('row'); });
        if (rows.length !== 6) return; // Fall back to the existing complete form if the layout changes.
        var groups = [[0], [1], [2,3], [4], [5]];
        var labels = ['Identity', 'Allocation', 'Resource limits', 'Egg and image', 'Startup and review'];
        var nav = document.getElementById('na-provision-nav'), back = document.getElementById('na-provision-back'), next = document.getElementById('na-provision-next'), all = document.getElementById('na-provision-all'), step = document.getElementById('na-provision-step');
        var confirm = document.getElementById('na-provision-confirm'), summary = document.getElementById('na-provision-summary');
        var current = 0, expanded = form.dataset.validationErrors === 'true';
        function value(id) {
            var field = document.getElementById(id);
            if (!field) return 'Not selected';
            if (field.tagName === 'SELECT') return Array.from(field.selectedOptions).map(function (o) { return o.textContent.trim(); }).join(', ') || 'Not selected';
            return field.value || 'Not set';
        }
        function summarize() {
            var data = [['Name', 'pName'], ['Owner', 'pUserId'], ['Node', 'pNodeId'], ['Port', 'pAllocation'], ['Extra ports', 'pAllocationAdditional'], ['Memory (MiB)', 'pMemory'], ['Disk (MiB)', 'pDisk'], ['CPU (%)', 'pCPU'], ['Egg', 'pEggId'], ['Image', 'pDefaultContainer']];
            var list = document.createElement('dl');
            data.forEach(function (item) { var term = document.createElement('dt'), desc = document.createElement('dd'); term.textContent = item[0]; desc.textContent = item[1] === 'pDefaultContainer' && document.getElementById('pDefaultContainerCustom').value ? document.getElementById('pDefaultContainerCustom').value : value(item[1]); list.append(term, desc); });
            summary.replaceChildren(list);
        }
        function render(focus) {
            rows.forEach(function (row, i) { row.hidden = !expanded && !groups[current].includes(i); row.style.display = row.hidden ? 'none' : ''; });
            step.textContent = expanded ? 'All provisioning fields' : 'Step ' + (current + 1) + ' of ' + groups.length + ' — ' + labels[current];
            back.disabled = expanded || current === 0; next.disabled = expanded || current === groups.length - 1;
            all.textContent = expanded ? 'Return to wizard' : 'Show all fields';
            all.setAttribute('aria-expanded', String(expanded));
            summarize();
            if (focus) { step.tabIndex = -1; step.focus(); }
        }
        back.addEventListener('click', function () { if(current>0) current--; render(true); });
        next.addEventListener('click', function () { if(current<groups.length-1) current++; render(true); });
        all.addEventListener('click', function () { expanded = !expanded; render(true); });
        function dirty(e) { if (e.target !== confirm) { confirm.checked = false; summarize(); } }
        form.addEventListener('input',dirty); form.addEventListener('change',dirty);
        // Existing select2/egg callbacks use jQuery change events rather than native ones.
        if (window.jQuery) window.jQuery(form).on('change.naProvision','select',dirty);
        form.addEventListener('invalid',function(e) { var row = rows.findIndex(function(r){return r.contains(e.target);}); if(row>=0 && !expanded){current=groups.findIndex(function(g){return g.includes(row);}); render(false);} },true);
        form.addEventListener('submit',function(e){ if (!expanded && current !== groups.length-1) { e.preventDefault(); current=groups.length-1; render(true); } });
        nav.hidden = false; render(false);
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
})();
