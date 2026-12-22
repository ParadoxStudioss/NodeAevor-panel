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
    function metrics(node, data) {
        for(const name of ['cpu','memory','filesystem']){
            const value=data?.[name],valid=typeof value==='number'&&Number.isFinite(value);
            node.querySelector('[data-metric="'+name+'"]').textContent=valid?value+'%':'—';
            const meter=node.querySelector('[data-metric-meter="'+name+'"]');meter.hidden=!valid;if(valid)meter.value=value;
        }
        node.querySelector('[data-metric-time]').textContent=data?.observed_at?'Measured '+new Date(data.observed_at*1000).toLocaleTimeString():data?.enabled?'No fresh host sample':'Monitoring disabled or unavailable';
    }
    async function probe(node) {
        const label = node.querySelector('[data-health-state]'), system = node.querySelector('[data-node-system]');
        const controller = new AbortController();const timeout = setTimeout(()=>controller.abort(), 9000);
        try {
            const response = await fetch(node.dataset.nodeHealth, {credentials: 'same-origin', cache: 'no-store', redirect:'error', signal:controller.signal, headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
            if (!response.ok) throw new Error('Unreachable');
            const data = await response.json();
            label.textContent = 'Reachable'; label.dataset.healthState = 'ok';metrics(node,data.nodeaevor_metrics);
            system.textContent = 'Wings '+(data.version||'unknown')+' · '+(data.system?.type||'Unknown OS')+' · '+(data.system?.cpus ?? '—')+' CPU threads';
        } catch (_) {
            metrics(node,null);label.textContent = 'Unavailable'; label.dataset.healthState = 'unknown'; system.textContent='Probe failed; node state is not confirmed.';
        } finally {clearTimeout(timeout);}
    }
    async function update() {
        if(pending||document.hidden)return;pending=true;refresh.disabled=true;status.textContent='Checking…';
        // At most four concurrent requests; never disclose daemon authorization tokens.
        for(let i=0;i<nodes.length;i+=4) await Promise.all(nodes.slice(i,i+4).map(probe));
        status.textContent='Checked '+new Date().toLocaleTimeString();pending=false;refresh.disabled=false;
        if (nodes.length) renderFilter();
    }
    refresh.onclick=update;update();setInterval(()=>{if(live.checked)update();},30000);
})();
