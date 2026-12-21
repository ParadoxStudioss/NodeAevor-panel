'use strict';
// Stage 12 workspace: same-origin server-authorized snapshots only. No private browser storage.
(() => {
  const NS = 'http://www.w3.org/2000/svg';
  const finite = value => typeof value === 'number' && Number.isFinite(value) && value >= 0;
  function model(points, unit) {
    if (!Array.isArray(points) || points.length < 1 || points.length > 180 || !['%', 'ms', 'B/s'].includes(unit)) return null;
    if (points.some((p,i) => !p || !Number.isSafeInteger(p.t) || p.t < 0 || p.t > 4102444800 || !Number.isSafeInteger(p.end) || p.end > 4102444800 || p.end < p.t || (i && p.t <= points[i-1].end) || !(p.v === null || (finite(p.v) && p.v <= 1e15 && (unit !== '%' || p.v <= 100))))) return null;
    const values=points.filter(p=>p.v!==null).map(p=>p.v), max=Math.max(0,...values);
    const ceiling=unit==='%'?100:Math.max(1,Math.ceil(max/Math.pow(10,Math.floor(Math.log10(Math.max(1,max)))))*Math.pow(10,Math.floor(Math.log10(Math.max(1,max)))));
    const x=t=>42+((t-points[0].t)/Math.max(1,points[points.length-1].end-points[0].t))*300;
    const y=v=>110-v/ceiling*96;
    const segments=[];let segment=[];
    for (const p of points) { if(p.v===null){if(segment.length)segments.push(segment);segment=[];continue;} segment.push([x((p.t+p.end)/2),y(p.v)]); }
    if(segment.length)segments.push(segment);
    return {segments,ceiling,first:points[0].t,last:points[points.length-1].end,count:values.length};
  }
  const refreshDelay=failures=>Math.min(120000,30000*2**Math.min(2,Math.max(0,Number.isFinite(failures)?Math.floor(failures):0)));
  if(typeof module==='object'&&module.exports){module.exports={model,refreshDelay};return;}
  const svgEl=(tag,attrs,text)=>{const el=document.createElementNS(NS,tag);for(const [k,v] of Object.entries(attrs))el.setAttribute(k,String(v));if(text!==undefined)el.textContent=text;return el;};
  const date=t=>new Date(t*1000).toISOString().slice(5,16).replace('T',' ');
  function charts(root){
    root.querySelectorAll('[data-chart]').forEach(fig=>{
      const target=fig.querySelector('[data-chart-plot]');if(!target)return;
      let m;try{m=model(JSON.parse(fig.dataset.points),fig.dataset.unit);}catch(_){m=null;}
      if(!m||!m.count){target.textContent='No comparable observations in this range.';return;}
      const svg=svgEl('svg',{viewBox:'0 0 360 142',role:'img','aria-label':`${fig.querySelector('figcaption')?.textContent || 'Metric'}; ${m.count} valid intervals; scale 0 to ${m.ceiling} ${fig.dataset.unit}. See chart data table for exact values.`});
      for(const [v,y] of [[m.ceiling,14],[m.ceiling/2,62],[0,110]]){svg.append(svgEl('line',{x1:42,y1:y,x2:342,y2:y,class:'chart-gridline'}),svgEl('text',{x:38,y:y+3,'text-anchor':'end',class:'chart-label'},Number(v.toPrecision(3)).toString()));}
      svg.append(svgEl('text',{x:42,y:132,class:'chart-label'},date(m.first)),svgEl('text',{x:342,y:132,'text-anchor':'end',class:'chart-label'},date(m.last)));
      for(const segment of m.segments){if(segment.length===1){svg.append(svgEl('circle',{cx:segment[0][0],cy:segment[0][1],r:3,class:'chart-point'}));}else svg.append(svgEl('polyline',{points:segment.map(p=>p.map(x=>x.toFixed(2)).join(',')).join(' '),class:'chart-line'}));}
      target.replaceChildren(svg);
      const caption=document.createElement('small');caption.textContent=`${m.count} observed intervals · ${fig.dataset.unit} · UTC`;target.append(caption);
    });
  }
  const data=document.querySelector('[data-monitor-data]'), toggle=document.querySelector('[data-monitor-refresh]'), status=document.querySelector('[data-monitor-status]');
  if(!data||!toggle||!status)return;
  const dialog=document.querySelector('[data-inspector]'), body=dialog?.querySelector('[data-inspector-body]'), drawerStatus=dialog?.querySelector('[data-inspector-status]');
  let timer=0, controller=null, drawerController=null, opener=null, drawerUrl=null, dirty=false, failures=0, disposed=false, lowFrames=false, pendingRefresh=false;
  const rowAnimations=new Set();
  const reduced=matchMedia('(prefers-reduced-motion: reduce)'), slow=matchMedia('(update: slow)');
  const canAnimate=()=>visible()&&!lowFrames&&!reduced.matches&&!slow.matches&&document.documentElement.dataset.naMotion!=='off';
  const cancelMotion=()=>{for(const a of rowAnimations)a.cancel();rowAnimations.clear();};
  reduced.addEventListener('change',cancelMotion);slow.addEventListener('change',cancelMotion);window.addEventListener('nodeaevor:appearance',cancelMotion);
  const say=text=>{status.textContent=text;};
  function resetTimer(){clearTimeout(timer);if(disposed||!toggle.checked||document.hidden)return;timer=setTimeout(()=>refresh(false),refreshDelay(failures));}
  const visible=()=>!document.hidden&&!disposed;
  // Preserve only local interaction state (never private text or old telemetry) across reauthorization.
  const controls = 'input[name]:not([type=hidden]),select[name]' ;
  function identity(el){return el.id?'id:'+el.id:el.matches(controls)?el.tagName+':'+el.name+':'+(el.type==='checkbox'?el.value:''):el.matches('a[href]')?'href:'+el.getAttribute('href'):el.matches('button')?'button:'+el.textContent.trim():el.matches('summary')?'summary:'+el.textContent.trim():null;}
  function replace(root,node,preserve){
    cancelMotion();const start=performance.now();const previous=new Map();if(root===data&&canAnimate())root.querySelectorAll('[data-fleet-row]').forEach(row=>previous.set(row.dataset.fleetRow,row.getBoundingClientRect().top));
    const active=document.activeElement, key=root.contains(active)&&active instanceof Element?identity(active):null;
    const state=new Map();if(preserve)root.querySelectorAll(controls).forEach(el=>state.set(identity(el),{value:el.value,checked:el.checked}));
    const expanded=new Set(Array.from(root.querySelectorAll('details[open]')).map(el=>el.querySelector('summary')?.textContent.trim()));
    root.replaceChildren(...node.childNodes);
    if(preserve)root.querySelectorAll(controls).forEach(el=>{const before=state.get(identity(el));if(!before)return;if(el.type==='checkbox')el.checked=before.checked;else if(el.tagName!=='SELECT'||Array.from(el.options).some(o=>o.value===before.value))el.value=before.value;});
    if(root===data){let n=0;root.querySelectorAll('input[name="compare[]"]:checked').forEach(el=>{if(++n>3)el.checked=false;});}
    root.querySelectorAll('details').forEach(el=>{if(expanded.has(el.querySelector('summary')?.textContent.trim()))el.open=true;});
    charts(root);
    // Shared row identity (FLIP), bounded to a single short compositor transition. No RAF loop.
    if(performance.now()-start>50){lowFrames=true;document.documentElement.dataset.monitorSlow='true';}
    if(previous.size&&previous.size<=25&&canAnimate())root.querySelectorAll('[data-fleet-row]').forEach(row=>{const before=previous.get(row.dataset.fleetRow),delta=before===undefined?0:before-row.getBoundingClientRect().top;if(!delta||Math.abs(delta)>150||typeof row.animate!=='function')return;const a=row.animate([{transform:`translateY(${delta}px)`},{transform:'translateY(0)'}],{duration:220,easing:'cubic-bezier(.16,1,.3,1)'});rowAnimations.add(a);a.finished.catch(()=>{}).finally(()=>rowAnimations.delete(a));});
    if(key){const next=Array.from(root.querySelectorAll('a,button,input,select,summary')).find(el=>identity(el)===key);if(next)next.focus({preventScroll:true});else (root===body?dialog.querySelector('[data-inspector-close]'):document.querySelector('[data-monitor-now]'))?.focus({preventScroll:true});}
  }
  async function snapshot(url, signal, kind){
    const parsed=new URL(url,location.href);if(parsed.origin!==location.origin)throw new Error('Untrusted URL');
    const response=await fetch(parsed.href,{credentials:'same-origin',cache:'no-store',redirect:'error',signal,headers:{'Accept':'text/html'}});
    if(!response.ok)throw new Error(`Snapshot unavailable (${response.status})`);
    const doc=new DOMParser().parseFromString(await response.text(),'text/html');
    const node=doc.querySelector(`[data-monitor-data="${kind}"]`);if(!node||!/^\d+$/.test(node.dataset.generated||''))throw new Error('No authorized snapshot');
    return node;
  }
  function apply(node){data.dataset.generated=node.dataset.generated;data.dataset.stale=node.dataset.stale;replace(data,node,dirty);data.hidden=false;}
  function clear(){data.replaceChildren();data.hidden=true;dirty=false;if(dialog?.open)dialog.close();}
  function reportSnapshot(){say(`Snapshot as of ${new Date(Number(data.dataset.generated)*1000).toISOString().replace('T',' ').slice(0,19)} UTC. ${toggle.checked?'Live updates enabled.':'Automatic updates off.'}`);}
  async function refresh(force){
    clearTimeout(timer);if(!visible()){resetTimer();return;}if(controller){pendingRefresh=pendingRefresh||force;return;}
    const ac=new AbortController();controller=ac;const timeout=setTimeout(()=>ac.abort(),10000);
    try{const node=await snapshot(location.href,ac.signal,data.dataset.monitorData);if(!visible()||ac.signal.aborted)return;
      // Revocation is enforced even while a form or drawer is open. Keep only matching control values/focus.
      const openerHref=opener?.getAttribute('href');apply(node);if(dialog?.open&&openerHref)opener=Array.from(data.querySelectorAll('a[data-inspect]')).find(el=>el.getAttribute('href')===openerHref)||null;
      failures=0;reportSnapshot();if(dialog?.open&&drawerUrl&&!drawerController)await loadDrawer(false);
    }catch(_){if(visible()&&(force||toggle.checked)){clear();failures++;say('Could not verify an authorized snapshot. Previous private data cleared. Refresh to retry.');}}
    finally{clearTimeout(timeout);if(controller===ac)controller=null;if(pendingRefresh&&visible()){pendingRefresh=false;refresh(true);}else resetTimer();}
  }
  async function loadDrawer(initial){
    const url=drawerUrl;if(!url||!dialog.open||!visible())return;
    drawerController?.abort();const ac=new AbortController();drawerController=ac;const timeout=setTimeout(()=>ac.abort(),10000);
    try{const node=await snapshot(url,ac.signal,'detail');if(!dialog.open||drawerController!==ac||!visible())return;const article=node.querySelector('[data-inspector-content]');if(!article)throw new Error('Missing detail');
      const wrapper=document.createElement('div');wrapper.append(article);replace(body,wrapper,!initial);drawerStatus.textContent='Authorized snapshot · observed UTC times shown below.';
    }catch(_){if(dialog.open&&drawerController===ac){body.replaceChildren();drawerStatus.textContent='Node details unavailable or permission revoked.';dialog.querySelector('[data-inspector-close]').focus();}}
    finally{clearTimeout(timeout);if(drawerController===ac)drawerController=null;}
  }
  async function inspect(link){
    if(!dialog||typeof dialog.showModal!=='function')return;
    opener=link;drawerUrl=link.href;body.replaceChildren();drawerStatus.textContent='Loading authorized node…';dialog.querySelector('[data-inspector-full]').href=drawerUrl;
    if(!dialog.open)dialog.showModal();dialog.querySelector('[data-inspector-close]').focus();await loadDrawer(true);
  }
  // Native dialog supplies modal semantics, Escape, and focus confinement. Never intercept modifier clicks.
  document.addEventListener('click',e=>{
    const link=e.target instanceof Element?e.target.closest('a[data-inspect]'):null;
    if(link&&dialog&&typeof dialog.showModal==='function'&&e.button===0&&!e.metaKey&&!e.ctrlKey&&!e.shiftKey&&!e.altKey){e.preventDefault();inspect(link);}
  });
  dialog?.querySelector('[data-inspector-close]').addEventListener('click',()=>dialog.close());
  dialog?.addEventListener('close',()=>{drawerController?.abort();body.replaceChildren();drawerStatus.textContent='';if(opener?.isConnected)opener.focus();else document.querySelector('[data-monitor-now]')?.focus();opener=null;drawerUrl=null;resetTimer();});
  data.addEventListener('input',e=>{if(e.target.matches(controls))dirty=true;});
  data.addEventListener('change',e=>{if(!e.target.matches('input[name="compare[]"]'))return;const checked=data.querySelectorAll('input[name="compare[]"]:checked');const msg=data.querySelector('[data-compare-status]');if(checked.length>3){e.target.checked=false;msg.textContent='Choose at most three nodes.';}else msg.textContent=`${checked.length} selected. Apply to compare.`;});
  data.addEventListener('submit',e=>{if(e.target.matches('[data-fleet-form]')&&data.querySelectorAll('input[name="compare[]"]:checked').length>3){e.preventDefault();data.querySelector('[data-compare-status]').textContent='Choose at most three nodes.';}});
  document.querySelector('[data-monitor-now]')?.addEventListener('click',()=>{refresh(true);});
  toggle.addEventListener('change',()=>{if(toggle.checked)refresh(false);else{controller?.abort();resetTimer();if(!data.hidden)reportSnapshot();}});
  document.addEventListener('visibilitychange',()=>{if(document.hidden){data.hidden=true;cancelMotion();clearTimeout(timer);controller?.abort();drawerController?.abort();if(dialog?.open)dialog.close();}else refresh(true);});
  window.addEventListener('pagehide',()=>{disposed=true;pendingRefresh=false;cancelMotion();clearTimeout(timer);controller?.abort();drawerController?.abort();if(dialog?.open)dialog.close();data.hidden=true;});
  window.addEventListener('pageshow',e=>{if(e.persisted){disposed=false;dirty=false;refresh(true);}});
  charts(data);reportSnapshot();resetTimer();
})();
