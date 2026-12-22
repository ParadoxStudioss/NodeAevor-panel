(() => {
    'use strict';
    const catalogNode=document.getElementById('na-permission-catalog');if(!catalogNode)return;
    const catalog=JSON.parse(catalogNode.textContent);
    function el(tag,text){const n=document.createElement(tag);if(text!==undefined)n.textContent=text;return n;}
    function btn(text,fn){const b=el('button',text);b.type='button';b.className='btn btn-default';b.onclick=fn;return b;}
    for(const editor of document.querySelectorAll('[data-na-grant-editor]')){
        const panel=el('section');panel.className='na-feature-card';panel.style.margin='12px 0';
        const title=el('h3','Visual permission builder'),select=el('select');select.className='form-control';select.setAttribute('aria-label','Permission action');
        for(const [name,spec] of Object.entries(catalog))if(!spec.owner_only){const option=el('option',name);option.value=name;select.append(option);}
        const fields=el('div'), list=el('div'), status=el('p');status.setAttribute('role','status');
        const global=el('input');global.type='checkbox';const globalLabel=el('label',' Global access (all matching targets)');globalLabel.prepend(global);
        const expires=el('input');expires.type='datetime-local';expires.className='form-control';expires.setAttribute('aria-label','Grant expiry (local time, optional)');
        const delegation=el('input');delegation.type='checkbox';const delegateLabel=el('label',' Allow delegation');delegateLabel.prepend(delegation);
        let scopeInputs={};
        function inputs(){
            fields.replaceChildren();scopeInputs={};const spec=catalog[select.value],isFile=spec.scope.includes('path_prefix');
            global.disabled=isFile;global.checked=!spec.scope.length;if(!isFile)fields.append(globalLabel);
            for(const key of spec.scope){
                const row=el('label',key.replaceAll('_',' '));row.style.display='block';const input=el('input');input.className='form-control';input.type=key==='path_prefix'?'text':'number';if(input.type==='number')input.min='1';else input.placeholder='/config';row.append(input);scopeInputs[key]=input;fields.append(row);
            }
        }
        function read(){const data=JSON.parse(editor.value);if(!Array.isArray(data))throw new Error('Grant list must be an array.');return data;}
        function render(){list.replaceChildren();try{read().forEach((g,i)=>{const row=el('div');row.className='na-ops-toolbar';row.append(el('span',g.action+' · '+JSON.stringify(g.scope)),btn('Remove',()=>{try{const data=read();data.splice(i,1);editor.value=JSON.stringify(data,null,2);render();}catch(e){status.textContent=e.message;}}));list.append(row);});}catch(e){status.textContent='Review the raw JSON before continuing.';}}
        select.onchange=inputs;inputs();
        panel.append(title,select,fields,el('p','Optional expiry (local time)'),expires,delegateLabel,btn('Add grant',()=>{
            try{
                const spec=catalog[select.value],scope={};let finalScope=scope;
                if(global.checked){if(spec.scope.includes('path_prefix'))throw new Error('File grants require a server and path.');if(!confirm('Grant global access for '+select.value+'?'))return;finalScope={global:true};}
                else {for(const [key,input] of Object.entries(scopeInputs)){if(!input.value.trim())continue;if(key==='path_prefix'){const value=input.value.trim();if(!value.startsWith('/')||value.includes('..')||(value!=='/'&&value.endsWith('/')))throw new Error('Enter a canonical absolute file path.');scope[key]=value;}else{const n=Number(input.value);if(!Number.isSafeInteger(n)||n<1)throw new Error('Scope IDs must be positive integers.');scope[key]=n;}}if(!Object.keys(scope).length)throw new Error('Choose a scope or explicitly select global access.');if(spec.scope.includes('path_prefix')&&(!scope.server_id||!scope.path_prefix))throw new Error('File grants require server ID and path.');}
                const time=expires.value?Math.floor(new Date(expires.value).getTime()/1000):null;if(time!==null&&(!Number.isFinite(time)||time<=Date.now()/1000))throw new Error('Expiry must be in the future.');
                const data=read();data.push({action:select.value,scope:finalScope,expires_at:time,delegable:delegation.checked});editor.value=JSON.stringify(data,null,2);status.textContent='Grant drafted. Save the role to apply it.';render();
            }catch(e){status.textContent=e.message;}
        }),status,list);
        editor.addEventListener('change',render);editor.before(panel);render();
    }
})();
