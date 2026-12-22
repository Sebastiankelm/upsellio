const assert=require('node:assert'),vm=require('node:vm');
let t=1000,stored=null,events={},checked=false,opts,focus=true;
const root={querySelector:s=>checked?{}:null};
const document={hidden:false,body:{classList:{contains:()=>false}},hasFocus:()=>focus,elementFromPoint:()=>({closest:s=>s==='section,article'?{id:'cennik'}:null}),querySelectorAll:()=>[],getElementById:()=>root,addEventListener:(k,f)=>events[k]=f};
const window={Cookiebot:{consent:{statistics:false}},fetch:(r,o)=>opts=o,addEventListener:document.addEventListener};
let tick;
vm.runInNewContext(require('fs').readFileSync(__dirname+'/../wp-content/plugins/upsellio-journey/visit.js','utf8'),{window,document,location:new URL('https://upsellio.pl/'),innerHeight:900,innerWidth:1000,Date:{now:()=>t},Headers,URL,btoa,sessionStorage:{getItem:()=>stored,setItem:(k,v)=>stored=v,removeItem:()=>stored=null},MutationObserver:class{observe(){}},setInterval:f=>tick=f});
tick();assert(!stored);window.Cookiebot.consent.statistics=true;tick();
const step=()=>{t+=1000;tick()};step();step();document.hidden=true;step();document.hidden=false;focus=false;step();focus=true;
function send(){window.fetch('/wp-admin/admin-ajax.php',{method:'POST',body:new URLSearchParams({action:'ups_inline_submit',kind:'cap-hero'})});return opts.headers?.get('X-Ups-Visit')}
assert(!send());checked=true;
const read=()=>JSON.parse(Buffer.from(send(),'base64').toString());
assert.equal(read().at(-1)[4],2000);for(let n=0;n<40;n++)step();assert.equal(read().at(-1)[4],28000);
window.Cookiebot.consent.statistics=false;tick();assert(!send());assert(!stored);console.log('JS OK')