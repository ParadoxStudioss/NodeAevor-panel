(() => {
    'use strict';
    const nodes = [...document.querySelectorAll('[data-node-health]')];
    const refresh = document.getElementById('na-node-refresh'), live = document.getElementById('na-node-live'), status = document.getElementById('na-node-refresh-state');
    if (!refresh || !live || !status) return;
    let pending = false;
    let activeFilter = 'all';
    const filters = document.querySelector('.na-fleet-filters');
    const visibleStatus = document.getElementById('na-fleet-visible');
    const empty = document.getElementById('na-fleet-empty');

    function renderFilter() {
        let visible = 0;
        for (const node of nodes) {
            const reachable = node.querySelector('[data-health-state]').dataset.healthState === 'ok';
            node.hidden = activeFilter !== 'all' && (activeFilter === 'ok') !== reachable;
            if (!node.hidden) visible++;
        }
        if (visibleStatus) visibleStatus.textContent = visible + ' of ' + nodes.length + ' on this page';
        if (empty) empty.hidden = visible > 0;
    }

    if (filters && nodes.length) {
        filters.hidden = false;
        const buttons = filters.querySelectorAll('button[data-fleet-filter]');
        for (const button of buttons) {
            button.addEventListener('click', () => {
                activeFilter = button.dataset.fleetFilter;
                for (const item of buttons) item.setAttribute('aria-pressed', String(item === button));
                renderFilter();
            });
        }
        renderFilter();
    }
    const busy = new Set();
    const expiry = new WeakMap();
    const hints = {
        disabled: 'Panel monitoring is off. Enable NODEAEVOR_MONITORING.',
        https_required: 'Host collection requires a trusted HTTPS connection.',
        wings_disabled: 'Wings host collection is off. Set NODEAEVOR_HOST_TELEMETRY=true in the Wings service.',
        wings_unsupported: 'Host collection requires Linux on Wings.',
        schema: 'Panel monitoring tables are missing. Check pending migrations.',
        reconfigured: 'Node connection changed. A new host sample is required.',
        configuration: 'Check the worker’s trusted certificates and node configuration.',
        auth: 'Wings rejected the monitoring credentials. Check node credentials and restart updated workers.',
        probe_failed: 'Host collection failed. Check the worker connection and Wings logs.',
        unsupported: 'This Wings telemetry version is unsupported.',
        awaiting_probe: 'Wings advertises host collection. Waiting for the next monitor check.',
        inventory_only: 'Inventory only. Check the Wings build, NODEAEVOR_HOST_TELEMETRY=true and the proxy route.',
        invalid_sample: 'Host sample is missing, expired or invalid. Check Wings and clock synchronization.',
        expired: 'Host sample expired. Refresh to check collection.',
    };

    function metrics(node, data, elapsed = 0) {
        clearTimeout(expiry.get(node));
        const ttl = Number(data?.expires_in) * 1000 - elapsed;
        const current = Boolean(data?.observed_at) && ttl > 0;
        for (const name of ['cpu', 'memory', 'filesystem']) {
            const value = data?.[name];
            const valid = current && Number.isFinite(value) && value >= 0 && value <= 100;
            node.querySelector('[data-metric="' + name + '"]').textContent = valid ? value + '%' : '—';
            const meter = node.querySelector('[data-metric-meter="' + name + '"]');
            meter.hidden = !valid;
            if (valid) meter.value = value;
            else meter.removeAttribute('value');
        }
        const action = node.querySelector('[data-sample-action]');
        if (action) action.hidden = !data?.can_sample;
        const caption = node.querySelector('[data-metric-time]');
        if (current) {
            caption.textContent = 'Measured ' + new Date(data.observed_at * 1000).toLocaleTimeString()
                + (data.cpu === null ? ' · CPU needs two comparable samples.' : '');
            // The display expires even when automatic connectivity checks are turned off.
            expiry.set(node, setTimeout(() => metrics(node, {state: 'expired'}), ttl));
        } else if (data?.state === 'pending' || data?.state === 'overdue') {
            const queue = data.shared_queue ? 'default queue' : 'nodeaevor-telemetry';
            caption.textContent = (data.state === 'pending' ? 'No monitor result yet.' : 'Monitor overdue.')
                + ' Check schedule:run and the ' + queue + ' worker.';
        } else {
            caption.textContent = hints[data?.state] || 'Host measurements unavailable.';
        }
    }

    async function probe(node, button = null) {
        if (busy.has(node)) return;
        busy.add(node);
        const label = node.querySelector('[data-health-state]');
        const system = node.querySelector('[data-node-system]');
        const feedback = node.querySelector('[data-sample-status]');
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), button ? 25000 : 9000);
        const start = performance.now();
        try {
            const headers = {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'};
            if (button) {
                button.disabled = true;
                feedback.textContent = 'Collecting…';
                headers['X-CSRF-TOKEN'] = document.querySelector('meta[name="_token"]').content;
            }
            const response = await fetch(button ? button.dataset.sampleUrl : node.dataset.nodeHealth, {
                method: button ? 'POST' : 'GET', credentials: 'same-origin', mode: 'same-origin',
                cache: 'no-store', redirect: 'error', signal: controller.signal, headers,
            });
            if (!response.ok) throw new Error('Check failed');
            const data = await response.json();
            label.textContent = 'Reachable';
            label.dataset.healthState = 'ok';
            metrics(node, data.nodeaevor_metrics, performance.now() - start);
            if (feedback) feedback.textContent = button && data.nodeaevor_metrics?.can_sample ? 'No new result yet.' : '';
            system.textContent = 'Wings ' + (data.version || 'unknown') + ' · ' + (data.system?.type || 'Unknown OS')
                + ' · ' + (data.system?.cpus ?? '—') + ' CPU threads';
        } catch (_) {
            if (button) {
                feedback.textContent = 'Could not confirm collection. Refresh connectivity before retrying.';
            } else {
                metrics(node, null);
                label.textContent = 'Unavailable';
                label.dataset.healthState = 'unknown';
                system.textContent = 'Probe failed. Node state is not confirmed.';
            }
        } finally {
            clearTimeout(timeout);
            if (button) button.disabled = false;
            busy.delete(node);
            renderFilter();
        }
    }
    for (const node of nodes) {
        const button = node.querySelector('[data-sample-url]');
        if (button) button.addEventListener('click', () => probe(node, button));
    }
    async function update() {
        if (pending || document.hidden) return;
        pending = true;
        refresh.disabled = true;
        status.textContent = 'Checking…';
        // At most four simultaneous inventory requests. Never send daemon credentials to the browser.
        for (let i = 0; i < nodes.length; i += 4) {
            await Promise.all(nodes.slice(i, i + 4).map(node => probe(node)));
        }
        status.textContent = 'Checked ' + new Date().toLocaleTimeString();
        pending = false;
        refresh.disabled = false;
    }
    refresh.onclick = update;
    update();
    setInterval(() => { if (live.checked) update(); }, 30000);
})();
