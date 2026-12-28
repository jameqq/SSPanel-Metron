(()=>{
const root=document.getElementById('ops'), el=id=>document.getElementById('op-'+id), tbody=root.querySelector('tbody');
const names={0:'SS',1:'SS2022',9:'多用户',11:'VMess',14:'Trojan',15:'VLESS',16:'HY2',17:'TUIC',18:'AnyTLS',19:'NaiveProxy'};
let servers={};
let rows=[],byId={},visible=[],selected=new Set(),loading=false, saving=false;
const send=async(path,body)=>{
 const r=await fetch('/admin/node/'+path,{method:body?'POST':'GET',headers:{'X-Requested-With':'XMLHttpRequest'},body:body?new URLSearchParams(body):undefined,cache:'no-store'});
 if(!r.ok)throw Error();return r.json();
};
const age=t=>t?new Date(t*1000).toLocaleString('zh-CN',{hour12:false}):'暂无';
function options(id,list){
 const s=el(id),old=s.value;
 while(s.options.length>(id==='parent'?3:1))s.remove(s.options.length-1);
 list.forEach(([v,label])=>s.add(new Option(label,v)));
 s.value=old;if(s.selectedIndex<0)s.selectedIndex=0;
}
function input(){
 const field=el('field').value;
 const s=document.createElement(['type','parent_node_id','maintenance'].includes(field)?'select':'input');
 s.setAttribute('aria-label','新值');
 if(field==='maintenance'){for(const h of [1,4,12,24,0])s.add(new Option(h?'标记维护 '+h+' 小时':'取消维护',h))}else if(field==='type'){s.add(new Option('显示',1));s.add(new Option('隐藏',0))}
 else if(field==='parent_node_id'){
 s.add(new Option('不继承',0));rows.filter(n=>!n.parent).forEach(n=>s.add(new Option('#'+n.id+' '+n.name,n.id)));
 }else{s.type='number';s.min=0;s.step=field==='node_class'?1:0.0001;s.placeholder='输入新值'}
 el('input').replaceChildren(s);
}
function count(){
 el('count').textContent='匹配 '+visible.length+' · 已选 '+selected.size;
 el('save').disabled=!selected.size||saving;
}
function render(){
 const q=el('q').value.trim().toLowerCase(),state=el('state').value,p=el('parent').value;
 visible=rows.filter(n=>(!q||('#'+n.id+' '+n.name).toLowerCase().includes(q))
  &&['region','sort','level'].every(k=>!el(k).value||el(k).value===String(n[k]))
  &&(!p||(p==='entries'?n.parent>0:String(n.parent)===p))
  &&(!state||({offline:n.online===false,online:n.online,high:n.load>=80,duplicate:n.dup,broken:n.broken,hidden:!n.visible,maint:n.maintenance>Date.now()/1000,queue:n.pending||n.isolated||n.failures,waiting:n.waiting})[state]));
 const rank=n=>n?.online===false?0:n?.load>=80?1:2;
 visible.sort((a,b)=>el('group').checked?rank(byId[a.parent||a.id])-rank(byId[b.parent||b.id])||(a.parent||a.id)-(b.parent||b.id)||a.parent-b.parent:rank(a)-rank(b)||a.id-b.id);
 const frag=document.createDocumentFragment();
 for(const n of visible){
 const tr=document.createElement('tr'),cell=(v,cls='')=>{const t=tr.insertCell();t.textContent=v;t.className=cls;return t};
 const cb=document.createElement('input');cb.type='checkbox';cb.checked=selected.has(n.id);cb.setAttribute('aria-label','选择 #'+n.id);
 cb.onchange=()=>{cb.checked?selected.add(n.id):selected.delete(n.id);count()};cell('').append(cb);
 const a=document.createElement('a');a.href='/admin/node/'+n.id+'/edit';a.textContent='#'+n.id+' '+n.name;
 cell((n.visible?'':'隐藏 · ')+(names[n.sort]||n.sort)+' ').append(a);
 cell(n.maintenance>Date.now()/1000?'维护至 '+age(n.maintenance):n.online===null?'未知':n.online?'在线':'离线',n.online?'op-good':'op-warn');
 cell(n.users??'—');cell(n.load===null?'—':n.load+'%',n.load>=80?'op-warn':'');
 cell(n.broken?'父节点失效':n.parent?'#'+n.parent+' '+byId[n.parent].name:'自身',n.broken?'op-warn':'');
 cell(age(n.beat));cell(age(n.traffic));cell(servers[n.parent||n.id]||'未绑定');cell((n.version||'—')+(n.latency!=null?' · '+n.latency+' ms':''));cell(age(n.applied));cell(n.waiting||0,n.waiting?'op-warn':'');
 const qcell=cell(n.version==='未报告'||n.version==='v2'?'—':(n.pending||0)+' / '+(n.isolated||0),n.pending||n.isolated||n.failures?'op-warn':'');
 if(n.bytes!=null)qcell.textContent+=n.bytes<0?' · 大队列':' · '+(n.bytes/1048576).toFixed(2)+' MB';
 qcell.title=(n.gap!=null?'上报时差 '+n.gap+' 秒 · ':'')+'最早积压 '+age(n.oldest)+' · 连续失败 '+(n.failures||0);
 cell('Lv.'+n.level+' / ×'+n.rate);
 const check=cell('');
 if(n.tcp_target){
  const link=document.createElement('a');
  link.href='https://tcp.ping.pe/'+n.tcp_target;link.target='_blank';link.rel='noopener noreferrer';
  link.referrerPolicy='no-referrer';link.textContent='多地 TCP';link.title='通过 Ping.pe 测试 '+n.tcp_target;
  check.append(link,document.createTextNode(' '));
 }else check.textContent=[16,17].includes(n.sort)?'仅 UDP':'—';
 if(n.tcp_target&&n.parent&&[11,15,18,19].includes(n.sort)){
 const b=document.createElement('button');b.type='button';b.textContent=n.probe===1?'TCP 可达':n.probe===0?'TCP 未通':'检测 TCP';
 b.onclick=async()=>{b.disabled=true;b.textContent='连接中';try{b.textContent=(await send(n.id+'/entry-check',{})).msg}catch{b.textContent='检测失败'}b.disabled=false};check.append(b)
 }
 frag.append(tr);
 }
 tbody.replaceChildren(frag);count();
}
async function refresh(){
 if(loading||saving)return;loading=true;
 try{
 const data=await send('health');if(!Array.isArray(data.nodes))throw Error();
 servers={};
 try{
  const result=await fetch('/admin/backend/data?nodes=1');
  for(const s of await result.json())for(const id of JSON.parse(s.nodes))
   servers[id]=servers[id]?'归属冲突':s.name+' · '+s.kind+' · '+s.version+(s.cpu==null?'':' · CPU '+s.cpu+'% / 内存 '+s.mem+'%')+' · '+(Date.now()/1000-s.seen>90?'失联':+s.running?'运行':'已停');
 }catch(e){/* Keep the node list available during manager maintenance. */}
 const prev=byId;rows=data.nodes;byId=Object.fromEntries(rows.map(n=>[n.id,n]));
 const alerts=[],main=rows.filter(n=>!n.parent);
 for(const n of rows){
 n.dup=n.duplicate;n.broken=n.parent&&(!byId[n.parent]||byId[n.parent].parent);
 const old=prev[n.id];if(!old||n.parent)continue;
 if(old.online!==n.online&&n.online!==null)alerts.push('#'+n.id+(n.online?' 恢复在线':' 已离线'));
 if(old.load<80&&n.load>=80)alerts.push('#'+n.id+' 高负载');
 }
 el('summary').textContent='主节点 '+main.length+' · 在线 '+main.filter(n=>n.online).length+' · 离线 '+main.filter(n=>n.online===false).length+' · 高负载 '+main.filter(n=>n.load>=80).length+' · 入口 '+(rows.length-main.length);
 el('alert').textContent=alerts.length?alerts.slice(0,8).join('，'):'更新于 '+new Date().toLocaleTimeString();
 for(const k of ['region','sort','level'])options(k,[...new Set(rows.map(n=>n[k]))].sort((a,b)=>String(a).localeCompare(String(b),'zh',{numeric:true})).map(v=>[v,k==='sort'?names[v]||v:k==='level'?'等级 '+v:v]));
 options('parent',main.filter(n=>rows.some(x=>x.parent===n.id)).map(n=>[n.id,'#'+n.id+' '+n.name]));
 if(!el('input').firstChild)input();
 render();
 }catch{el('alert').textContent='刷新失败，请检查登录状态并重试。'}finally{loading=false}
}
['q','region','sort','level','parent','state','group'].forEach(k=>el(k).oninput=()=>{selected.clear();render()});
el('all').onclick=()=>{selected=new Set(visible.map(n=>n.id));render()};
el('none').onclick=()=>{selected.clear();render()};
el('field').onchange=input;el('refresh').onclick=refresh;
el('save').onclick=async()=>{
 const s=el('input').firstChild,field=el('field'),value=s.value;
 if(!selected.size||saving||loading||value===''||!s.checkValidity()){s.reportValidity();return}
 if(!confirm('将 '+selected.size+' 个节点的'+field.selectedOptions[0].text+'改为「'+(s.selectedOptions?s.selectedOptions[0].text:value)+'」？'))return;
 const params=new URLSearchParams({field:field.value,value});selected.forEach(id=>params.append('ids[]',id));
 saving=true;count();
 try{const r=await send('bulk',params);if(!r.ret){alert(r.msg);return}alert('已更新 '+r.count+' 个节点');location.reload()}
 catch{alert('提交结果未知，请刷新核对')}finally{saving=false;count()}
};
root.ontoggle=()=>{if(root.open)refresh()};setInterval(()=>{if(root.open&&!document.hidden)refresh()},60000);
})();
