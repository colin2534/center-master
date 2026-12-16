<!doctype html><html lang="zh-CN"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><title>诺盾年会 · 幸运抽奖</title><style>
*{box-sizing:border-box}body{margin:0;background:#170e18;color:#fff6e8;font:16px "Microsoft YaHei",sans-serif}header,main{width:min(100% - 32px,960px);margin:auto}header{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:20px 0;border-bottom:1px solid #593441}button,input{font:inherit}button{cursor:pointer;color:inherit;background:#39202b;border:1px solid #80514b;border-radius:8px;padding:10px 14px}button:disabled{opacity:.45;cursor:default}small,p,label{color:#dfb9ad}main{padding:28px 0}.stage{text-align:center;padding:26px 16px;background:radial-gradient(ellipse at 50% 30%,#76293b,#33141e 75%);border:1px solid #a46155;border-radius:16px}.eyebrow{letter-spacing:.24em;color:#ffd89c;font-size:13px}h1{font-size:clamp(28px,6vw,54px);margin:10px 0}#number{font:bold clamp(88px,20vw,166px)/1.14 system-ui;color:#ffdf9f;font-variant-numeric:tabular-nums}.gold{background:#ffd58d;color:#301620;font-weight:bold;border-color:#ffd58d}.row{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.center{justify-content:center}.picked{border-color:#ffdb91;background:#713747}.card{padding:18px;margin:14px 0;background:#291924;border:1px solid #593441;border-radius:10px}input{width:100px;background:#1a1019;color:white;border:1px solid #80514b;border-radius:6px;padding:9px}input.name{width:130px}.line{display:flex;gap:8px;align-items:center;margin:9px 0;flex-wrap:wrap}.spaced{justify-content:space-between}.numbers{display:flex;flex-wrap:wrap;gap:6px;margin-top:12px}.numbers button{padding:6px 10px}.record{display:flex;justify-content:space-between;border-bottom:1px solid #593441;padding:12px 0}[hidden]{display:none!important}@media(max-width:520px){header{flex-wrap:wrap}header button{padding:7px 9px}.stage{padding:24px 8px}}

body{background:#fff8ef;color:#38232a}header{border-color:#efd6c4}button{background:#fff;color:#47252b;border-color:#e5c4b3}small,p,label{color:#784f50}.stage{background:radial-gradient(ellipse at 50% 0%,#fff9e8,#ffe5d3 78%);border-color:#f0bea0}.eyebrow{color:#be1027}#number{color:#d90920;font-size:clamp(72px,16vw,134px)}.gold,.picked{background:#d90920;color:white;border-color:#d90920}.card,input{background:#fffdf9;color:#38232a;border-color:#e5c4b3}.record{border-color:#efd6c4}.reset{color:#a4192c;background:transparent}.gift{width:84px;height:72px;position:relative;margin:14px auto 0}.gift-box,.gift-lid{position:absolute;border-radius:6px;background:linear-gradient(90deg,#f1283d 42%,#ffd779 42% 58%,#f1283d 58%);box-shadow:0 4px 10px #d9092029}.gift-box{inset:30px 8px 0}.gift-lid{inset:20px 2px auto;height:17px;transition:transform .35s}.gift-lid:before,.gift-lid:after{content:"";position:absolute;bottom:100%;width:20px;height:14px;border:4px solid #e0a12d}.gift-lid:before{right:50%;border-radius:65% 65% 0 65%;transform:rotate(15deg)}.gift-lid:after{left:50%;border-radius:65% 65% 65% 0;transform:rotate(-15deg)}.gift.rolling{animation:shake .26s ease-in-out infinite alternate}.gift.open .gift-lid{transform:translate(14px,-19px) rotate(-17deg)}.gift.open:after{content:"✦　✧";position:absolute;inset:-18px -30px auto;color:#96501f;animation:pop .45s ease-out}@keyframes shake{from{transform:rotate(-6deg)}to{transform:rotate(6deg)}}@keyframes pop{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:translateY(0)}}@media(prefers-reduced-motion:reduce){.gift,.gift:after,.gift-lid{animation:none!important;transition:none}}

#history h2{text-align:center;color:#a51151;font-size:clamp(32px,7vw,62px);margin:8px 0 20px}
#records{display:grid;gap:14px;background:none;border:0;padding:0}
.award-poster{text-align:center;background:#fff0f6;border:1px solid #e5a3bf;border-radius:8px;overflow:hidden}
.award-poster h3{margin:0;padding:10px 12px;background:#bd155b;color:#fff;font-size:clamp(20px,4vw,30px)}
.award-poster:first-child h3{background:#a51151}
.award-winners{display:flex;justify-content:center;flex-wrap:wrap;gap:10px;padding:16px}
.award-number{background:#fff;color:#a51151;border:1px solid #ebbad0;border-radius:8px;padding:4px 14px;font:bold clamp(32px,7vw,58px)/1.25 system-ui;overflow-wrap:anywhere;max-width:100%}
.award-number small{font-size:.42em;color:inherit;margin-left:4px}
.award-empty{text-align:center;padding:24px;background:#fff0f6;color:#82264e;border-radius:8px}

.round-actions{justify-content:flex-end}.round-actions:has(button:not([hidden])){margin-bottom:12px}
@media(max-width:520px){
 header,main{width:calc(100% - 24px)}
 header{padding:12px 0;gap:8px}
 header nav{width:100%;gap:6px}
 header nav button,header nav a{min-height:44px;display:inline-flex;align-items:center;justify-content:center;padding:7px 9px;font-size:14px}
 header nav a{margin-left:auto}
 main{padding:14px 0 24px}
 .stage{padding:18px 12px}
 .stage h1{margin:2px 0 6px}
 .stage p{min-height:24px;margin:6px 0 12px}
 .stage .gold{width:min(100%,280px);min-height:46px}
 .card{padding:12px;margin:10px 0}
 #choices{display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}
 #choices button{min-height:44px;overflow-wrap:anywhere;font-size:14px}
 .award-winners{padding:12px;gap:8px}
 .award-number{padding:4px 10px}
 .line input{min-width:0;max-width:100%}
}
</style><header><strong>诺盾 · 年会抽奖</strong><nav class="row"><button onclick="show('home')">抽奖</button><button onclick="show('history')">中奖记录</button><button id="settingsButton" hidden onclick="show('settings')">设置</button><a id="loginLink" href="/admin" style="color:inherit">主持人登录</a></nav></header><main>
<section id="home"><div class="row round-actions"><button class="reset" id="reset" hidden onclick="resetRound()">重新开始</button></div><div class="stage"><h1>幸运抽奖</h1><div id="gift" class="gift" aria-hidden="true"><span class="gift-box"></span><span class="gift-lid"></span></div><div id="number">—</div><p id="status" aria-live="polite">请选择奖项</p><button class="gold" id="start" hidden onclick="draw()" disabled>开始抽奖</button></div><div class="card"><div class="row spaced"><strong>选择奖项</strong><small id="pool"></small></div><div id="choices" class="row" style="margin-top:12px"></div></div></section>
<section id="history" hidden><h2>中奖记录</h2><div id="records" class="card"></div><button onclick="show('home')">返回抽奖</button></section>
<section id="settings" hidden><h2>抽奖设置</h2><div class="card"><h3>奖池设置</h3><div class="line"><label for="total">总人数</label><input id="total" type="number" min="1" value="30"><button onclick="generate()">生成号码</button></div><div class="line"><label for="extra">新增号码</label><input id="extra" type="number" min="1"><button onclick="addNumber()">新增</button></div><small>点击号码旁的 × 可移除</small><div class="numbers" id="numbers"></div></div>
<div class="card"><h3>奖项设置</h3><small>按抽取顺序排列，配额可修改</small><div id="prizeFields"></div><button onclick="draft.push({name:'',qty:1});renderSettings()">新增奖项</button></div><button class="gold" onclick="save()">保存设置</button></section>
</main><script>
let base=[],prizes=[],wins=[],selected=-1,busy=false,draft=[],draftPool=[],host=false,pending=false, lastUntil=0,ticker, syncing=false;
async function api(body){
 const r=await fetch('/award/state',body?{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},body:JSON.stringify(body)}:{cache:'no-store',headers:{Accept:'application/json'}});
 if(!r.ok){const e=await r.json().catch(()=>({}));throw Error(e.message||'暂时无法连接抽奖服务')}
 return r.json();
}
function apply(s){
 base=s.base; prizes=s.prizes; wins=s.wins; host=s.host; busy=s.ms>0;
 if(selected>=prizes.length)selected=-1;
 for(const id of ['reset','start','settingsButton'])el(id).hidden=!host;
 el('loginLink').hidden=host;
 if(busy && lastUntil!==s.until){
   lastUntil=s.until;const end=performance.now()+s.ms;
   el('gift').className='gift rolling';
   clearInterval(ticker);ticker=setInterval(()=>{const a=left();if(a.length)el('number').textContent=a[Math.floor(Math.random()*a.length)];el('status').textContent='倒计时 '+Math.max(1,Math.ceil((end-performance.now())/1000))+' 秒'},65);
 }else if(!busy){
   clearInterval(ticker);
   const w=wins.at(-1);
   el('number').textContent=w?w.n:'—';
   el('gift').className=w?'gift open':'gift';
   el('status').textContent=w?prizes[w.i].name+' · 恭喜 '+w.n+' 号中奖！':host?'请选择奖项':'等待主持人开始抽奖';
   if(!w)lastUntil=0;
 }
 el('start').textContent=busy?'抽奖中':'开始抽奖';
 render();
 if(!el('history').hidden&&!busy)show('history');
}
async function sync(){if(syncing||pending)return;syncing=true;try{const s=await api();if(!pending)apply(s)}catch(e){el('status').textContent=e.message}finally{syncing=false}}
async function change(body){if(!host||pending)return false;pending=true;render();try{apply(await api(body));return true}catch(e){alert(e.message);return false}finally{pending=false;render()}}
const el=id=>document.getElementById(id), left=()=>base.filter(n=>!wins.some(w=>w.n===n)), remaining=i=>prizes[i].qty-wins.filter(w=>w.i===i).length;
function button(t,fn){let b=document.createElement('button');b.textContent=t;b.onclick=fn;return b}
function show(id){if(busy)return;if(id==='settings'){if(wins.length){alert('请先重新开始，再修改奖池和奖项。');return}draft=prizes.map(p=>({...p}));draftPool=[...base];renderSettings()}for(let k of ['home','settings','history'])el(k).hidden=k!==id;if(id==='history')renderHistory()}
function awardRank(name){
 const n=name.trim();
 if(n==='特等奖')return 0;
 const m=n.match(/^第?([0-9０-９]+|[一二三四五六七八九十]+)(?:等奖|奖)$/);
 if(!m)return Infinity;
 const t=m[1].replace(/[０-９]/g,c=>String(c.charCodeAt(0)-65296));
 if(/^\d+$/.test(t))return Number(t);
 const digits='一二三四五六七八九';
 const d=c=>digits.indexOf(c)+1;
 if(t.includes('十')){const [a,b]=t.split('十');return (a?d(a):1)*10+(b?d(b):0)}
 return d(t)||Infinity;
}
function renderHistory(){
 const r=el('records');r.replaceChildren();
 const groups=prizes.map((p,i)=>({name:p.name,i,numbers:wins.filter(w=>w.i===i).map(w=>w.n)}))
  .filter(g=>g.numbers.length).sort((a,b)=>(awardRank(a.name)-awardRank(b.name))||a.i-b.i);
 if(!groups.length){const empty=document.createElement('div');empty.className='award-empty';empty.textContent='本轮还没有中奖记录';r.append(empty);return}
 for(const g of groups){
  const poster=document.createElement('section');poster.className='award-poster';
  const title=document.createElement('h3');title.textContent=g.name;
  const numbers=document.createElement('div');numbers.className='award-winners';
  for(const n of g.numbers){const tile=document.createElement('span');tile.className='award-number';tile.textContent=n;const unit=document.createElement('small');unit.textContent='号';tile.append(unit);numbers.append(tile)}
  poster.append(title,numbers);r.append(poster);
 }
}
function render(){el('reset').disabled=pending||busy||!wins.length;el('pool').textContent='奖池剩余 '+left().length+' / '+base.length;let c=el('choices');c.replaceChildren();prizes.forEach((p,i)=>{let b=button(p.name+' · 剩余 '+remaining(i),()=>{selected=i;el('status').textContent='当前奖项：'+p.name;render()});b.classList.toggle('picked',i===selected);b.disabled=!host||pending||busy||remaining(i)<=0;c.append(b)});el('start').disabled=!host||pending||busy||selected<0||!left().length||remaining(selected)<=0}
function draw(){if(!el('start').disabled)change({action:'draw',i:selected})}
async function resetRound(){if(!busy&&confirm('清除本轮中奖记录，并恢复已设置的奖池和奖项配额？')&&await change({action:'reset'})){selected=-1;render()}}
function generate(){let n=Number(el('total').value);if(!Number.isInteger(n)||n<1||n>1000)return alert('请输入 1–1000 的整数');draftPool=Array.from({length:n},(_,i)=>i+1);renderSettings()}
function addNumber(){let n=Number(el('extra').value);if(!Number.isSafeInteger(n)||n<1||draftPool.includes(n))return alert('请输入未在奖池中的正整数');draftPool.push(n);draftPool.sort((a,b)=>a-b);el('extra').value='';renderSettings()}
function renderSettings(){let ns=el('numbers'),ps=el('prizeFields');ns.replaceChildren();ps.replaceChildren();draftPool.forEach(n=>{let b=button(n+' ×',()=>{draftPool=draftPool.filter(v=>v!==n);renderSettings()});b.setAttribute('aria-label','移除 '+n+' 号');ns.append(b)});draft.forEach((p,i)=>{let row=document.createElement('div');row.className='line';let name=document.createElement('input');name.className='name';name.value=p.name;name.setAttribute('aria-label','奖项名称');name.placeholder='奖项名称';name.oninput=()=>p.name=name.value;let qty=document.createElement('input');qty.type='number';qty.min=1;qty.value=p.qty;qty.setAttribute('aria-label','奖项配额');qty.oninput=()=>p.qty=Number(qty.value);row.append(name,qty,button('删除',()=>{draft.splice(i,1);renderSettings()}));ps.append(row)})}
async function save(){if(!draftPool.length||!draft.length||draft.some(p=>!p.name.trim()||!Number.isInteger(p.qty)||p.qty<1))return alert('请填写奖项名称和配额，并至少保留一个号码。');if(draft.reduce((s,p)=>s+p.qty,0)>draftPool.length)return alert('奖项总配额不能超过奖池号码数。');if(await change({action:'settings',base:draftPool,prizes:draft.map(p=>({name:p.name.trim(),qty:p.qty}))})){selected=-1;show('home');render()}}
render();sync();setInterval(sync,700);
</script></html>
