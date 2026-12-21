const assert = require('node:assert/strict');
const { model, refreshDelay } = require('../../public/nodeaevor/monitoring.js');
const p = (t,v,end=t) => ({t,end,v});
let n=0;function check(label, fn){fn();n++;console.log('PASS '+label);}
check('fixed percent domain and zero',()=>{let m=model([p(0,0),p(60,100)],'%');assert.equal(m.ceiling,100);assert.deepEqual(m.segments,[[[42,110],[342,14]]]);});
check('gaps never bridged',()=>{let m=model([p(0,10),p(60,null),p(120,20)],'%');assert.equal(m.segments.length,2);assert.equal(m.count,2);});
check('unknown all observations',()=>assert.equal(model([p(0,null)],'%').count,0));
check('latency axis with zero origin',()=>assert.equal(model([p(0,12),p(60,97)],'ms').ceiling,100));
check('throughput scale',()=>assert.equal(model([p(0,1500000)],'B/s').ceiling,2000000));
check('reject out of range percent',()=>assert.equal(model([p(0,101)],'%'),null));
check('reject nonfinite and negative',()=>{assert.equal(model([p(0,NaN)],'ms'),null);assert.equal(model([p(0,-1)],'%'),null);});
check('reject timestamp order and overlap',()=>{assert.equal(model([p(60,2),p(0,3)],'%'),null);assert.equal(model([p(0,2,60),p(60,3)],'%'),null);});
check('reject invalid units',()=>assert.equal(model([p(0,1)],'fake'),null));
check('reject unbounded cardinality',()=>assert.equal(model(Array.from({length:181},(_,i)=>p(i,1)),'%'),null));
check('reject huge date',()=>assert.equal(model([p(999999999999,1)],'%'),null));
check('single point bounded',()=>{const m=model([p(60,12)],'%');assert.equal(m.segments.length,1);assert.equal(m.segments[0].length,1);});
check('bounded refresh backoff',()=>{assert.equal(refreshDelay(0),30000);assert.equal(refreshDelay(1),60000);assert.equal(refreshDelay(2),120000);assert.equal(refreshDelay(100),120000);assert.equal(refreshDelay(-1),30000);});
console.log(n+' chart and polling checks passed');
