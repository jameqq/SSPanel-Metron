(()=>{
const el=k=>document.getElementById('nf-'+k),cards=[...document.querySelectorAll('.nf-card')];
const key='node-stars-'+document.getElementById('nf').dataset.user;
const protos={0:'SS',1:'SS2022',10:'SS',11:'VMess',12:'VMess',13:'插件',14:'Trojan',15:'VLESS',16:'Hysteria2',17:'TUIC',18:'AnyTLS',19:'NaiveProxy'};
let stars=new Set();
try{stars=new Set(JSON.parse(localStorage.getItem(key)||'[]'))}catch{}
el('stars').checked=location.hash==='#favorites';
const groups=new Map();
cards.forEach((c,i)=>{
 const d=c.dataset;d.proto=protos[d.proto]||d.proto;d.rank=i;
 const group=c.closest('.accordion');group.classList.add('nf-section');
 if(!groups.has(group))groups.set(group,[]);groups.get(group).push(c);
 const b=c.querySelector('button.nf-star');
 function mark(){
 const on=stars.has(d.id);b.textContent=on?'★':'☆';b.setAttribute('aria-pressed',on);b.setAttribute('aria-label',(on?'取消收藏':'收藏')+' '+d.name);
 }
 mark();b.onclick=e=>{e.stopPropagation();if(stars.has(d.id))stars.delete(d.id);else stars.add(d.id);
 try{localStorage.setItem(key,JSON.stringify([...stars]))}catch{}mark();draw()};
 c.querySelector('.nf-protocol').textContent=d.proto;
});
for(const k of ['proto','region','route'])for(const v of [...new Set(cards.map(c=>c.dataset[k]))].sort((a,b)=>a.localeCompare(b,'zh')))el(k).add(new Option(v==='un'?'其他':v,v));
function draw(){
 let count=0;
 const q=el('q').value.trim().toLowerCase(),sort=el('order').value;
 for(const [group,list] of groups){
 let shown=0;
 for(const c of list){
 const d=c.dataset;
 const maintenance=Number(d.maint)>Date.now()/1000;
 const badge=c.querySelector('.nf-maint');if(badge)badge.hidden=!maintenance;
 c.hidden=!('#'+d.id+' '+d.name+' '+d.proto+' '+d.region+' '+d.route).toLowerCase().replace(/\s+/g,'').includes(q.replace(/\s+/g,''))||['region','proto','route'].some(k=>el(k).value&&d[k]!==el(k).value)||(el('online').checked&&(d.online!=='1'||maintenance))||(el('stars').checked&&!stars.has(d.id));
 if(!c.hidden)shown++;
 }
 group.hidden=!shown;count+=shown;
 if(shown&&(q||el('stars').checked||el('online').checked||el('region').value||el('proto').value||el('route').value)){
 group.querySelector('.collapse').classList.add('show');group.querySelector('[data-toggle]').setAttribute('aria-expanded','true');
 }
 const value=c=>sort?(Number(c.dataset[sort])>=0?Number(c.dataset[sort]):Infinity):+c.dataset.rank;
 list.slice().sort((a,b)=>{
  const order=!sort?Number(stars.has(b.dataset.id))-Number(stars.has(a.dataset.id)):
   sort==='region'?a.dataset.region.localeCompare(b.dataset.region,'zh'):value(a)-value(b);
  return order||a.dataset.rank-b.dataset.rank;
 }).forEach((c,i)=>c.style.order=i);
 }
 el('count').textContent=count?'匹配 '+count+' / '+cards.length:'没有匹配的节点';
}
for(const k of ['q','region','proto','route','order','online','stars'])el(k).oninput=draw;
el('reset').onclick=()=>{for(const k of ['q','region','proto','route','order'])el(k).value='';el('online').checked=el('stars').checked=false;draw()};
draw();
if(cards.some(c=>+c.dataset.maint))setInterval(()=>{if(!document.hidden)draw()},60000);
const qr=el('qr');
el('showqr').onclick=()=>{
 if(qr.hasChildNodes()){qr.replaceChildren();return}
 try{
 const code=qrcode(0,'L');code.addData(document.getElementById('nodeinfo-modern-url').value);code.make();
 qr.innerHTML=code.createSvgTag(4,16);
 }catch{qr.textContent='无法生成二维码，请复制分享链接。'}
};
if(window.jQuery)jQuery('#nodeinfo-modern-modal').on('hidden.bs.modal',()=>{
 if(typeof modernNodeRequest!=='undefined'&&modernNodeRequest)modernNodeRequest.abort();
 qr.replaceChildren();jQuery('#nodeinfo-modern-fields').empty();jQuery('#nodeinfo-modern-url').val('');jQuery('#nodeinfo-modern-copy').removeAttr('data-clipboard-text');
});
})();
