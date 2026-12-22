/* Same-origin emergency workspace. No credentials in browser persistence. */
(() => {
    'use strict';
    const root = document.getElementById('na-client-recovery');
    if (!root) return;
    const app = document.getElementById('app');
    const content = document.getElementById('na-recovery-content');
    const reason = document.getElementById('na-recovery-reason');
    const refresh = document.getElementById('na-recovery-refresh');
    let running = false, started = false, page = 1;
    const user = window.PterodactylUser;
    function element(tag, value, cls) { const node = document.createElement(tag); if (value !== undefined) node.textContent = String(value); if(cls) node.className = cls; return node; }
    function link(label, url) { const a=element('a',label); a.href=url; return a; }
    function button(label, fn) { const b=element('button',label); b.type='button'; b.onclick=fn; return b; }
    function message(text) { content.replaceChildren(element('p',text,'na-recovery-error')); }
    async function api(path, options={}) {
        const headers = {'Accept':'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]')?.content || '', ...options.headers};
        const response=await fetch('/api/client'+path,{credentials:'same-origin',cache:'no-store',...options,headers,redirect:'error'});
        if(!response.ok) throw new Error('Request failed ('+response.status+'). Check permissions, connectivity and configuration.');
        return response.status===204?null:response.json();
    }
    function getId() { const match=location.pathname.match(/^\/server\/((?:[a-f0-9-]{8,36}|serv_[a-z2-7]{26}))(?:\/|$)/); return match?.[1]; }
    function basic(id, section='') { return '/server/'+encodeURIComponent(id)+section+'?basic=1'; }
    function statusCard(title,value){ const card=element('article',undefined,'na-recovery-card');card.append(element('h2',title),element('p',value));return card; }
    async function inventory() {
        const type = user?.root_admin && new URLSearchParams(location.search).get('all')==='1'?'&type=admin-all':'';
        const response=await api('/?page='+page+'&per_page=24'+type);
        const grid=element('div',undefined,'na-recovery-grid');
        const items=response.data || [];
        if(user?.root_admin) content.append(link(type?'Show my servers':'Show all servers',type?'/?basic=1':'/?basic=1&all=1'));
        content.append(element('h2',response.meta?.pagination?.total+' accessible servers'),grid);
        if(!items.length) grid.append(statusCard('No servers','No servers are available in this view.'));
        for(const entry of items){const s=entry.attributes;const card=statusCard(s.name,s.description||'No description');card.append(element('p','Node: '+s.node+' · '+(s.status||'No restriction')),link('Open server',basic(s.identifier)));grid.append(card);}
        const pager=element('div',undefined,'na-recovery-actions'); const prev=button('Previous',()=>{page--;load();});prev.disabled=page<=1;const next=button('Next',()=>{page++;load();});next.disabled=page>=(response.meta?.pagination?.total_pages||1);pager.append(prev,next);content.append(pager);
    }
    async function server(id) {
        const response=await api('/servers/'+id); const s=response.attributes; content.append(element('h2',s.name),element('p',s.description||''));
        const actions=element('div',undefined,'na-recovery-actions');actions.append(link('Overview',basic(id)),link('Files',basic(id,'/files')),link('Full server interface','/server/'+id));content.append(actions);
        const grid=element('div',undefined,'na-recovery-grid');content.append(grid);
        try { const r=(await api('/servers/'+id+'/resources')).attributes; grid.append(statusCard('Power state',r.current_state),statusCard('CPU',r.resources.cpu_absolute+'%'),statusCard('Memory',(r.resources.memory_bytes/1048576).toFixed(1)+' MiB'),statusCard('Disk',(r.resources.disk_bytes/1048576).toFixed(1)+' MiB')); } catch (_) { grid.append(statusCard('Live resources','Unavailable or not permitted')); }
        // All power requests still traverse the stock per-action API authorization. Never retry a mutation automatically.
        const permissions=response.meta?.user_permissions || [];
        const power=element('div',undefined,'na-recovery-actions');
        for(const signal of ['start','stop','restart']) if(permissions.includes('*')||permissions.includes('control.'+signal)||response.meta?.is_server_owner){power.append(button(signal,async()=>{if(!confirm(signal+' '+s.name+'?'))return;for(const b of power.querySelectorAll('button'))b.disabled=true;try{await api('/servers/'+id+'/power',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({signal})});await load();}catch(e){alert(e.message+' Verify server state before repeating.');}finally{for(const b of power.querySelectorAll('button'))b.disabled=false;}}));}
        content.append(power);
        if(location.pathname.endsWith('/files')) await files(id,'/');
    }
    async function files(id,directory){
        const section=element('section',undefined,'na-recovery-card');
        const title=element('h2','Files: '+directory);section.append(title);content.append(section);
        const render=async path=>{
            section.replaceChildren(element('h2','Files: '+path));
            try {
                const r=await api('/servers/'+id+'/files/list?directory='+encodeURIComponent(path));
                if(path!=='/')section.append(button('Parent folder',()=>render(path.slice(0,path.lastIndexOf('/'))||'/')));
                const table=element('table');for(const item of r.data||[]){const f=item.attributes;const tr=element('tr');const cell=element('td');const target=(path==='/'?'':path)+'/'+f.name;if(f.is_symlink)cell.append(element('span',f.name+' (symlink)'));else cell.append(button(f.name,()=>f.is_file?edit(target):render(target)));tr.append(cell,element('td',f.is_file?f.size+' B':'Folder'));table.append(tr);}section.append(table);
            } catch(e){section.append(element('p',e.message,'na-recovery-error'));}
        };
        const edit=async path=>{
            try {const snap=await api('/servers/'+id+'/files/editor-snapshot?file='+encodeURIComponent(path));const area=element('textarea');area.value=snap.content;area.readOnly=true;section.replaceChildren(element('h2',path),area,button('Back to files',()=>render(path.slice(0,path.lastIndexOf('/'))||'/')));}
            catch(e){section.append(element('p',e.message,'na-recovery-error'));}
        };
        await render(directory);
    }
    async function load(){
        if(running)return;running=true;refresh.disabled=true;content.replaceChildren(element('p','Loading…'));
        try{content.replaceChildren();if(!user){content.append(statusCard('Sign in required','The complete sign-in interface requires compiled assets.'),link('Sign in','/auth/login'));return;}const id=getId();if(id)await server(id);else if(location.pathname.startsWith('/account')){const r=(await api('/account')).attributes;content.append(statusCard('Account',r.username||user.username),statusCard('Email',r.email||user.email),link('Full account settings','/account'));}else await inventory();}
        catch(e){message(e.message);}finally{running=false;refresh.disabled=false;}
    }
    function start(){if(started)return;started=true;app.hidden=true;root.hidden=false;reason.textContent=root.dataset.basic==='yes'?'Basic mode is active.':root.dataset.ready==='no'?'The compiled customer assets are missing. Rebuild them to restore all tools.':'The full interface did not mount. Basic mode is available while you investigate.';refresh.onclick=load;load();}
    if(root.dataset.basic==='yes'||root.dataset.ready==='no')start();
    else setTimeout(()=>{if(document.documentElement.dataset.naClientMounted!=='true')start();},8000);
})();
