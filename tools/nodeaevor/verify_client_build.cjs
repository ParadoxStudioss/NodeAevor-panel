const fs=require('fs'),path=require('path'),crypto=require('crypto');
const root=path.resolve(__dirname,'../../public/assets');
const manifest=JSON.parse(fs.readFileSync(path.join(root,'manifest.json'),'utf8'));
if(!manifest['main.js'])throw new Error('Production main.js entry missing');
let count=0;
for(const [name,value] of Object.entries(manifest)){
    if(typeof value!=='object'||!value.src||!value.src.startsWith('/assets/'))throw new Error('Unexpected manifest asset '+name);
    const filename=value.src.slice('/assets/'.length);
    if(filename.includes('..')||path.isAbsolute(filename))throw new Error('Invalid asset path');
    const data=fs.readFileSync(path.join(root,filename));
    if(!data.length)throw new Error('Empty asset '+filename);
    if(value.integrity){const actual='sha384-'+crypto.createHash('sha384').update(data).digest('base64');if(actual!==value.integrity)throw new Error('Integrity mismatch '+filename);}
    count++;
}
console.log('Verified '+count+' compiled assets and manifest entries.');
