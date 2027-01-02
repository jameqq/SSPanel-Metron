(()=>{
 const home=document.querySelector('.ub-home');
 if(!home)return;
 const get=k=>document.getElementById('ub-'+k);
 home.querySelectorAll('.ub-subs>.btn-group>.btn').forEach(button=>{
  const label=button.textContent.trim();
  button.title=label;button.setAttribute('aria-label',label);
  button.textContent=label.replace(/^复制\s*/,'').replace(/\s*订阅$/,'');
 });
 const os=/Android/i.test(navigator.userAgent)?'android':/iPad|iPhone|iPod/i.test(navigator.userAgent)||navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1?'ios':/Mac/.test(navigator.platform)?'macos':'windows';
 if(window.jQuery?.fn.tab&&!location.hash.startsWith('#tab_'))window.jQuery('.sg-tabs a[href="#tab_'+os+'"]').tab('show');
 const fmt=n=>n==null?'暂无记录':n>=1073741824?(n/1073741824).toFixed(2)+' GB':n>=1048576?(n/1048576).toFixed(2)+' MB':n>=1024?(n/1024).toFixed(1)+' KB':n+' B';
 const date=t=>new Date((+t+28800)*1000).toISOString().slice(5,10).replace('-','/');
 const switches=[...document.querySelectorAll('.usage-board [data-span]')];
 let span=7,data,attempt=0,raw=false,timer;
 const more=get('more'),subs=get('subs');
 const favorites=['智能通用','ClashMeta','Shadowrocket','Shadowrocket 规则','Fancyss','NaiveProxy'];
 const groups=[...subs.querySelectorAll(':scope>.btn-group')];
 const labels=groups.map(group=>group.querySelector('.btn').textContent.trim());
 const chosen=favorites.map(name=>groups[labels.indexOf(name)]).filter(Boolean);
 if(chosen.length&&groups.length>chosen.length){
  for(const group of groups)group.classList.toggle('ub-extra',!chosen.includes(group));
  subs.prepend(...chosen,more);
  more.hidden=false;subs.classList.add('ub-short');
  more.onclick=()=>{
   const short=subs.classList.toggle('ub-short');
   more.textContent=short?'更多客户端':'收起其他客户端';
   more.setAttribute('aria-expanded',String(!short));
  };
 }else subs.prepend(...chosen);
 get('mode').onclick=()=>{raw=!raw;get('mode').setAttribute('aria-pressed',String(raw));get('mode').textContent=(raw?'原始':'计费')+'流量 ⇄';draw()};
 let rankState='idle',serial=0;
 get('window').onchange=()=>{rankState='idle';nodes()};
 async function nodes(){
  if(rankState!=='idle')return;
  const list=get('rank'),seq=++serial;
  rankState='loading';get('node-total').textContent='';list.textContent='正在读取节点流量…';
  try{
   const r=await fetch('/user/ajax_data/chart/index_node_traffic?hours='+get('window').value,{cache:'no-store',headers:{'X-Requested-With':'XMLHttpRequest'}});
   if(!r.ok)throw Error();
   const d=await r.json();
   if(seq!==serial)return;
   if(!d||![0,1].includes(d.ret))throw Error();
   const rows=Object.values(d.data||{}).filter(x=>x.ud>0).sort((a,b)=>b.ud-a.ud);
   const sum=rows.reduce((s,x)=>s+Number(x.ud),0);
   get('node-total').textContent=rows.length?fmt(sum)+' · '+rows.length+' 个节点合计':'';
   list.replaceChildren(...rows.map(item=>{
    const row=document.createElement('div'),name=document.createElement('span'),amount=document.createElement('b'),bar=document.createElement('i');
    name.textContent=item.node_name;amount.textContent=fmt(+item.ud)+' · '+(100*item.ud/sum).toFixed(1)+'%';
    bar.style.width=(item.ud/sum*100)+'%';row.append(name,amount,bar);
    return row;
   }));
   if(!rows.length)list.textContent='这段时间没有符合条件的节点';
   rankState='ready';
  }catch{
   if(seq!==serial)return;
   rankState='idle';const retry=document.createElement('button');retry.type='button';retry.textContent='读取失败，点击重试';retry.onclick=nodes;list.replaceChildren(retry);
  }
 }
 function draw(){
  get('daily').hidden=span===0;get('nodes').hidden=span!==0;
  get('mode').hidden=!span;
  if(!span){nodes();return}
  if(!data)return;
  const a=(raw?data.raw:data.series).slice(-span),peak=Math.max(1,...a),known=a.filter(n=>n!=null);
  get('total').textContent=known.length?fmt(known.reduce((s,x)=>s+x,0))+' · '+known.length+' 天合计':'暂无记录';
  get('range').textContent=date(data.first+(30-span)*86400)+' — '+date(data.first+29*86400);
  get('note').textContent=(raw?'按原始字节统计。':'按节点倍率计费，含历史补报。')+(a.includes(null)||+data.since>data.first+(30-span)*86400?'灰线为暂无记录，首日可能不完整。':'');
  get('bars').replaceChildren(...a.map((n,i)=>{
   const b=document.createElement('button'),bar=document.createElement('i');
   b.type='button';b.title=date(data.first+(30-span+i)*86400)+'　'+fmt(n);const up=(raw?data.up:data.billUp)?.[30-span+i];
   if(up!=null)b.title+='　↑ '+fmt(up)+'　↓ '+fmt(n-up);
   b.setAttribute('aria-label',b.title);
   if(n==null)b.className='ub-gap';else if(n===0)b.className='ub-zero';else bar.style.height=(100*n/peak)+'%';
   b.onclick=b.onfocus=b.onmouseenter=()=>{get('readout').textContent=b.title};
   b.append(bar);return b;
  }));
  get('bars').lastChild.onclick();

  if(data.last)get('reset').textContent='上次重置 '+date(data.last.period)+' · '+fmt(+data.last.quota);
 }
 switches.forEach(b=>b.onclick=()=>{span=+b.dataset.span;switches.forEach(x=>x.setAttribute('aria-pressed',String(x===b)));draw()});
 get('refresh').onclick=()=>refresh(true);
 document.addEventListener('visibilitychange',()=>{
  if(!document.hidden&&(!data||Date.now()/1000-data.asOf>300))refresh(true);
 });
 async function refresh(manual=false){
  if(get('refresh').disabled)return;
  get('refresh').disabled=true;clearTimeout(timer);
  if(manual&&rankState!=='loading')rankState='idle';
  try{
   const r=await fetch('/user/usage-summary',{cache:'no-store',headers:{'X-Requested-With':'XMLHttpRequest'}});
   if(!r.ok)throw Error();
   const d=await r.json();if(d.series?.length!==30)throw Error();
   get('asof').textContent=new Date((d.asOf+28800)*1000).toISOString().slice(11,19)+' 更新';
   get('today').textContent=fmt(d.today);
   home.querySelector('.ub-amount').textContent=fmt(Math.max(0,d.quota-d.used));
   get('used').textContent='已用 '+fmt(d.used)+' / '+fmt(d.quota);
   const pct=d.quota?Math.round(1000*d.used/d.quota)/10:0;
   get('pct').textContent=pct+'%';home.querySelector('.ub-meter i').style.width=Math.min(100,pct)+'%';
   get('period').textContent='';
   if(d.period){
    const next=new Date((d.period.next+28800)*1000).toISOString().slice(0,10);
    const left=Math.max(0,Math.ceil((d.period.next-d.asOf)/86400));
    get('next').textContent=d.period.expiresFirst?'重置日 '+next+' · 需先续费':'下次重置 '+next+' · 约 '+left+' 天';
    get('period').textContent='本周期 '+date(d.period.start)+' 起 · 已扣 '+fmt(d.used)+(pct>=100?' · 额度已用完':pct>=90?' · 额度即将用尽':'');
    if(left>0&&!d.period.expiresFirst&&d.quota>d.used){
     get('period').textContent+=' · 至重置日每天可用约 '+fmt((d.quota-d.used)/left);
     const week=d.series.slice(-8,-1);
     if(week.length===7&&week.every(n=>Number.isFinite(n)&&n>=0)&&+d.since<=d.first+22*86400){
      const avg=week.reduce((sum,n)=>sum+n,0)/7;
      if(avg>0){
       const days=Math.floor((d.quota-d.used)/avg);
       get('period').textContent+=' · 近 7 个完整日平均计费 '+fmt(avg)+'/天，'+(days>=left?'预计可用至重置日':days?'预计还可用 '+days+' 天':'预计不足 1 天');
      }
     }
    }
   }
   const expiry=get('expiry');
   if(expiry)expiry.textContent=d.expires>0?'套餐到期 '+new Date((d.expires+28800)*1000).toISOString().slice(0,10)+(d.expires<=d.asOf?' · 已到期':' · 剩余约 '+Math.ceil((d.expires-d.asOf)/86400)+' 天'):'';
   if(d.expires>0)home.querySelector('.ub-amount').title='到期前剩余 '+Math.max(0,Math.ceil((d.expires-d.asOf)/3600))+' 小时';
   data=d;get('yesterday').textContent='昨日　'+fmt(d.series[28]);draw();
   const week=d.series.slice(-8,-1),outlook=get('outlook');
   if(outlook){
    let summary='本月已记录计费 '+fmt(d.month);
    if(week.length===7&&week.every(Number.isFinite)){
     const mean=week.reduce((a,b)=>a+b,0)/7;
     summary+=' · 前 7 天日均 '+fmt(mean);
     if(mean>0&&d.used<d.quota&&d.period&&!d.period.expiresFirst&&d.period.next>d.asOf){
      const days=(d.quota-d.used)/mean;
      summary+=days<(d.period.next-d.asOf)/86400?' · 按此用量预计 '+days.toFixed(1)+' 天后用完':' · 按此用量预计可用至重置日'
     }
    }
    outlook.textContent=summary;
   }
   const s=d.sync;
   get('sync').hidden=!+s.total;
   if(+s.total){
    const done=+s.done||0;
    get('sync').hidden=false;
    get('sync').textContent='订阅更新'+(+s.changed?' '+date(s.changed)+' '+new Date((+s.changed+28800)*1000).toISOString().slice(11,16):'')+' · 已确认应用新账号配置的主节点 '+done+' / '+s.total+(done<+s.total?'。旧版节点无法回传确认，未确认不代表不可用。':'');
    if(done<+s.capable&&++attempt<10)timer=setTimeout(refresh,20000);
   }
  }catch{get('asof').textContent='更新失败';if(!data){get('total').textContent='暂时无法读取记录，请稍后刷新';get('yesterday').textContent='昨日记录不可用'}}finally{get('refresh').disabled=false}
 }
 refresh();
})();
