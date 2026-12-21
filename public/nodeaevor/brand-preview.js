/* Server-validated draft projection. No password, publication, storage, or HTML injection. */
(function () {
    'use strict';
    function init() {
        var field=document.getElementById('brand-document'); if(!field || !window.fetch) return;
        var status=document.getElementById('na-brand-live-status'), light=document.getElementById('na-brand-light'), panel=document.getElementById('na-brand-preview');
        var token=field.form.querySelector('input[name="_token"]').value, timer, request=null, generation=0, projection=null;
        function render() {
            if(!projection) return;
            var p=projection, dark=!light.checked;
            panel.style.backgroundColor=dark?p.canvas:p.lightCanvas; panel.style.color=dark?'#F1F5F9':'#111318';
            document.getElementById('na-brand-logo').src=dark?p.logoDark:p.logoLight;
            document.getElementById('na-brand-title').textContent=p.title;
            document.getElementById('na-brand-message').textContent=p.loginMessage;
            document.getElementById('na-brand-company').textContent=p.company+' · '+p.footer;
            document.getElementById('na-brand-tab').textContent=p.title;
            document.getElementById('na-brand-favicon').src=p.favicon;
            var accent=document.getElementById('na-brand-accent'); accent.style.backgroundColor=dark?p.accent:p.lightAccent; accent.style.color=dark?p.onAccent:p.lightOnAccent;
            document.getElementById('na-brand-status-title').textContent=p.statusTitle; document.getElementById('na-brand-status-message').textContent=p.statusMessage;
            document.getElementById('na-brand-email-subject').textContent=p.emailAccountSubject||'Account created'; document.getElementById('na-brand-email-line').textContent=p.emailAccountLine||'Default account message';
            document.getElementById('na-brand-install-subject').textContent=p.emailInstallSubject||'Server installed'; document.getElementById('na-brand-install-line').textContent=p.emailInstallLine||'Default installation message';
        }
        function queue() {
            clearTimeout(timer); if(request) request.abort(); var sequence=++generation;
            status.textContent='Draft changed — validating…';
            timer=setTimeout(async function () {
                request=new AbortController();
                try {
                    var endpoint=new URL(field.dataset.previewUrl,location.href); if(endpoint.origin!==location.origin) throw new Error('Invalid preview endpoint');
                    var res=await fetch(endpoint,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':token},body:JSON.stringify({revision:Number(field.dataset.revision),document:field.value}),signal:request.signal});
                    if(sequence!==generation)return;
                    if(!res.ok){status.textContent=res.status===409?'Published revision changed. Reload before previewing.':res.status===429?'Preview rate limited. Edit again after a short interval.':'Draft invalid or preview unavailable. Showing last valid preview.';return;}
                    var next=await res.json(); if(sequence!==generation)return;
                    if(!next || !['logoDark','logoLight','favicon'].every(function(key){return typeof next[key]==='string' && /^\/nodeaevor\/(branding|brand-assets)\/[a-zA-Z0-9._-]+$/.test(next[key]);}) || !['canvas','accent','onAccent','lightCanvas','lightAccent','lightOnAccent'].every(function(key){return /^#[0-9a-f]{6}$/i.test(next[key]);})) throw new Error('Invalid projection');
                    projection=next;render();status.textContent='Validated draft preview — not published.';
                }catch(e){if(sequence===generation && e.name!=='AbortError')status.textContent='Preview unavailable. Use the Preview button.';}
            },850);
        }
        field.addEventListener('input',queue);light.addEventListener('change',function(){if(projection)render();else queue();}); queue();
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
})();
