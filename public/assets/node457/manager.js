(()=>{
'use strict';
const el=id=>document.getElementById('bm-'+id), content=el('content'), dialog=el('dialog');
const tabs=['运维总览','服务器','实例管理','版本管理','批量升级','备份回滚','实时监控','任务日志','自动升级'];
const labels={probe_ok:'主动验证通过 · 任务',probe_failed:'主动验证失败 · 任务',bind:'添加服务器',revoke:'撤销凭证',release:'登记版本',restart:'重启',upgrade:'升级',backup:'备份',rollback:'回滚',cancel:'取消剩余任务',schedule:'定时升级',unschedule:'取消计划',pending:'等待中',active:'进行中',ok:'成功',failed:'失败',paused:'已暂停',running:'执行中',unknown:'失联待核实',rollback_failed:'回滚未通过',rolled_back:'已回滚',complete:'已完成',submitted:'已提交',cancelled:'已取消',registered:'注册成功',denied:'验证失败',inventory_changed:'实例变更',schedule_failed:'定时任务失败'};
let d,tab=0,query='',group='',kind='',watch=0,history=[],busy=false;
const chosen=new Set();
function item(p,tag,text,cls){
 const e=document.createElement(tag);if(text!=null)e.textContent=text;if(cls)e.className=cls;p.append(e);return e
}
function button(p,text,click,cls){const b=item(p,'button',text,cls);b.type='button';b.onclick=click;return b}
const date=t=>+t?new Date(t*1000).toLocaleString('zh-CN',{hour12:false}):'—';
const online=h=>!+h.revoked&&+h.seen>0&&d.time-h.seen<=90;
const host=i=>d.hosts.find(h=>+h.id===+i.host);
const info=h=>JSON.parse(h.info||'{}');
const status=h=>+h.revoked?'已撤销':!+h.seen?(h.expires>d.time?'待绑定':'绑定过期'):online(h)?'在线':'离线';
const active=h=>online(h)&&+h.writable;
const rate=n=>n>1048576?(n/1048576).toFixed(1)+' MB/s':Math.round((n||0)/1024)+' KB/s';
const text=x=>labels[x]||x;
function select(p,options,selected){
 const e=item(p,'select');for(const [id,name] of options)e.add(new Option(name,id));if(selected!==undefined)e.value=selected;return e
}
function openTab(t){tab=t;query=group=kind='';chosen.clear();watch=0;render()}
async function request(body){
 const res=await fetch('/admin/backend/data',body?{method:'POST',headers:{'Content-Type':'application/json','X-Manager-CSRF':d.csrf},body:JSON.stringify(body)}:{cache:'no-store'});
 if(res.redirected)throw Error('登录已过期，请重新登录');
 const data=await res.json();
 if(!res.ok)throw Error(data.error||'读取失败');return data
}
async function reload(){
 if(busy)return;busy=true;
 try{d=await request();if(watch)history=await request({op:'monitor',id:watch});render();el('time').textContent='最近同步 '+date(d.time)}
 catch(e){el('time').textContent='未能更新，请刷新或重新登录'}
 finally{busy=false}
}
function field(name,title,type='text',options){
 const box=item(el('fields'),'label',title);
 const input=options?select(box,options):item(box,'input');input.name=name;input.required=true;
 if(!options)input.type=type;return input
}
function modal(op,id=0,ids=[]){
 const fields=el('fields'),submit=el('submit');
 fields.replaceChildren();el('title').textContent=text(op);el('error').textContent='';submit.hidden=false;submit.disabled=false;el('close').textContent='取消';
 if(op==='bind'){field('name','服务器名称');field('region','地区或分组');item(fields,'p','绑定码有效期 15 分钟，每台服务器单独生成。')}
 if(op==='release'){
  field('kind','部署方式','',[['shell','Shell'],['docker','Docker']]);
  field('arch','架构','',[['amd64','amd64'],['arm64','arm64']]);
  field('channel','渠道','',['Stable','Beta','Custom','Legacy'].map(x=>[x,x]));
  field('version','版本号');field('source','GitHub Release ZIP 或完整镜像地址（含标签）');
  field('digest','SHA-256 或镜像摘要（64 位小写十六进制）').pattern='[a-f0-9]{64}'
 }
 if(ids.length){
  const rows=d.instances.filter(i=>ids.includes(+i.id));
  const nodes=new Set(rows.flatMap(i=>JSON.parse(i.nodes)));
  item(fields,'p',new Set(rows.map(i=>i.host)).size+' 台服务器 · '+rows.length+' 个实例 · '+nodes.size+' 个节点');
  item(fields,'p',rows.map(i=>host(i).name+' / '+i.ref).join('、'));
  if(op==='upgrade'||op==='schedule'){
   const match=d.releases.filter(r=>rows.every(i=>i.kind===r.kind&&info(host(i)).arch===r.arch)&&(op!=='schedule'||r.channel==='Stable'));
   field('id','指定版本','',[['','选择兼容版本'],...match.map(r=>[r.id,r.version+' · '+r.channel+' · '+r.digest.slice(0,10)])]);
   if(!match.length)item(fields,'p','没有适用于全部所选实例的版本，请按架构及部署方式分别选择。');
   if(op==='schedule')field('due','执行时间（浏览器本地时间）','datetime-local')
  }
  if(op!=='backup')item(fields,'p','逐节点检查最近 3 分钟的心跳和双向流量，空闲线路由面板测试账号主动验证。切换后重新检查。已配置本机探针的实例沿用原设置。');
  item(fields,'p',op==='backup'?'配置备份保存在 VPS 本地。':'操作可能中断连接。先执行第一台，每个实例通过后观察 5 分钟，再处理下一个。失败时暂停。')
 }
 if(op==='revoke')item(fields,'p','撤销 '+d.hosts.find(h=>+h.id===+id).name+' 的身份。已在本机执行的操作仍可能继续。');
 if(op==='cancel')item(fields,'p','仅取消尚未下发的任务，不中断已开始的升级。');
 field('password','再次输入管理员密码','password').autocomplete='current-password';
 const token=crypto.randomUUID().replaceAll('-','');
 el('form').onsubmit=async e=>{
  e.preventDefault();submit.disabled=true;
  const body={op,id,ids,request:token,...Object.fromEntries(new FormData(e.target))};
  if(body.due)body.due=Math.floor(new Date(body.due).getTime()/1000);
  try{
   const out=await request(body);
   if(out.code){
    fields.replaceChildren();el('title').textContent='绑定服务器';el('error').textContent='';
    const cmd=agentCommand();
    for(const [title,value] of [['在 VPS 执行安装命令',cmd],['按提示输入一次性绑定码，仅显示本次',out.code]]){
     item(fields,'p',title);const box=item(fields,'textarea');box.readOnly=true;box.value=value;
     button(fields,'复制',async ev=>{try{await navigator.clipboard.writeText(value);ev.target.textContent='已复制'}catch{box.select()}})
    }
    submit.hidden=true;el('close').textContent='完成'
   }else{dialog.close();if(ids.length)openTab(op==='schedule'?8:7)}
   await reload()
  }catch(err){el('error').textContent=err.message;submit.disabled=false}
 };
 dialog.showModal()
}
el('close').onclick=()=>dialog.close();
dialog.onclose=()=>{el('fields').replaceChildren();el('form').onsubmit=null};
function agentCommand(update=false){
 return "( umask 077 && cd \"$(mktemp -d)\" && curl -fsS "+location.origin+"/manager/install.sh -o install.sh && echo '"+d.installer+"  install.sh' | sha256sum -c - && bash install.sh "+location.origin+(update?" update":"")+" )"
}
function card(p,h){
 const c=item(p,'article'),head=item(c,'div',null,'bm-head'),f=info(h);
 item(head,'h3',h.name);item(head,'span',status(h),'status '+(online(h)?'ok':+h.seen?'bad':'idle'));
 item(c,'p',[h.region,f.os,f.arch,f.agent?'Agent '+f.agent:'',+h.writable?'可管理':'仅监控'].filter(Boolean).join(' · '));
 if(+h.seen){
  const grid=item(c,'div',null,'bm-data');
  for(const [label,n] of [['CPU',f.cpu],['内存',f.mem],['磁盘',f.disk],['实例',d.instances.filter(i=>+i.host===+h.id).length]]){
   const a=item(grid,'div');item(a,'small',label);item(a,'b',n+(label==='实例'?'':'%'));
   if(label!=='实例'){const bar=item(a,'progress');bar.max=100;bar.value=n}
  }
  item(c,'p','接收 '+rate(f.rx)+'  ·  发送 '+rate(f.tx));item(c,'small','心跳 '+date(h.seen))
 }
 const tools=item(c,'div',null,'bm-tools');
 if(!+h.revoked){
  if(f.agent==='1.0.0'&&d.installer){
   item(c,'small','自动验证需更新 Agent。请在任务空闲时于原绑定网站复制命令，在 VPS 上执行一次。');
   button(tools,'复制 Agent 更新命令',async ev=>{
    try{await navigator.clipboard.writeText(agentCommand(true));ev.target.textContent='已复制'}catch{window.prompt('复制更新命令',agentCommand(true))}
   })
  }
  if(+h.seen)button(tools,'查看监控',()=>{tab=6;watch=+h.id;history=[];render();reload()});
  if(tab===1)button(tools,'撤销凭证',()=>modal('revoke',h.id),'danger')
 }
}

function instances(){
 const tools=item(content,'div',null,'bm-tools');
 const search=item(tools,'input');search.placeholder='搜名称、版本、节点 ID';search.value=query;
 const regions=select(tools,[['','全部地区'],...Array.from(new Set(d.hosts.map(h=>h.region))).map(x=>[x,x])],group);
 const modes=select(tools,[['','全部部署'],['docker','Docker'],['shell','Shell']],kind);
 const actions=item(content,'div',null,'bm-tools');const list=item(content,'div',null,'bm-list');
 const draw=()=>{
  actions.replaceChildren();list.replaceChildren();
  const rows=d.instances.filter(i=>{
   const h=host(i);return (!group||h.region===group)&&(!kind||kind===i.kind)&&[h.name,i.ref,i.nodes,i.version].join(' ').toLowerCase().includes(query.toLowerCase())
  });
  if(tab===4){
   const eligible=rows.filter(i=>active(host(i))&&+i.safe);
   button(actions,'选中全部可管理实例',()=>{eligible.forEach(i=>chosen.add(+i.id));draw()});
   button(actions,'清空',()=>{chosen.clear();draw()});
   for(const op of ['upgrade','schedule'])button(actions,text(op)+' · '+chosen.size,()=>modal(op,0,[...chosen]),op==='upgrade'?'primary':'').disabled=!chosen.size
  }
  for(const i of rows){
   const h=host(i),c=item(list,'article'),head=item(c,'div',null,'bm-head'),title=item(head,'h3');
   if(tab===4){
    const check=item(title,'input');check.type='checkbox';check.checked=chosen.has(+i.id);check.disabled=!active(h)||!+i.safe;check.setAttribute('aria-label','选择 '+h.name+' '+i.ref);
    check.onchange=()=>{check.checked?chosen.add(+i.id):chosen.delete(+i.id);draw()}
   }
   title.append(h.name);const good=online(h)&&+i.running;
   item(head,'span',!online(h)?'失联':good?'运行中':'已停止','status '+(good?'ok':'bad'));
   item(c,'p',i.ref+' · '+(i.version||'未知版本')+' · '+info(h).arch);
   item(c,'p',JSON.parse(i.nodes).map(n=>'#'+n).join('  ')||'无匹配的主节点');
   if(!+i.safe)item(c,'small','当前实例仅可查看，请检查配置路径、节点归属与持久化挂载');
   if(tab===2&&active(h)&&+i.safe){
    const bar=item(c,'div',null,'bm-tools');
    for(const op of ['backup','restart','upgrade'])button(bar,text(op),()=>modal(op,0,[+i.id]))
   }else if(!+h.writable)item(c,'small','本机策略仅允许监控')
  }
  if(!rows.length)item(list,'p','没有匹配的实例','bm-sheet bm-empty')
 };
 search.oninput=()=>{query=search.value;chosen.clear();draw()};
 regions.onchange=modes.onchange=()=>{group=regions.value;kind=modes.value;chosen.clear();draw()};draw()
}
function render(){
 const stats=el('stats'),nav=el('nav');stats.replaceChildren();nav.replaceChildren();content.replaceChildren();
 const bound=d.hosts.filter(h=>+h.seen&&!+h.revoked),live=bound.filter(online);
 for(const [key,num] of [['在线服务器',live.length],['离线服务器',bound.length-live.length],['后端实例',d.instances.length],['运行中任务',d.jobs.filter(j=>j.state==='running').length]]){
  const box=item(stats,'div');item(box,'span',key);item(box,'b',num)
 }
 tabs.forEach((t,n)=>button(nav,t,()=>openTab(n),n===tab?'active':''));
 const header=item(content,'div',null,'bm-head');
 item(header,'h2',tabs[tab]);
 if(tab<=1)button(header,'＋ 添加服务器',()=>modal('bind'),'primary');
 if(tab===3)button(header,'＋ 登记版本',()=>modal('release'),'primary');
 if(tab===2||tab===4)return instances();
 if(tab===6){
  const options=bound.map(h=>[h.id,h.name]);
  const s=select(header,[['0','选择服务器'],...options],watch);s.onchange=()=>{watch=+s.value;history=[];reload()};
  const h=bound.find(v=>+v.id===watch);
  if(h){
   card(content,h);const g=item(content,'article');item(g,'h3','CPU · 最近两小时');
   if(!history.length)item(g,'p','等待采样');
   const bars=item(g,'div',null,'bm-bars');
   for(const r of history.slice().reverse()){
    const bar=item(bars,'i'),n=JSON.parse(r.sample).cpu;bar.style.height=Math.max(2,n)+'%';bar.title=date(r.minute_at)+' '+n+'%'
   }
  }else item(content,'p','选择已绑定的服务器查看资源与网络速率。','bm-sheet');return
 }
 if(tab<=1){
  const list=item(content,'div',null,'bm-list');
  const hosts=tab===1?d.hosts:bound.slice().sort((a,b)=>online(a)-online(b)).slice(0,6);
  for(const h of hosts)card(list,h);
  if(!hosts.length){
   const box=item(list,'article',null,'bm-empty');item(box,'h3',tab===0?'还没有绑定的服务器':'暂无服务器');
   item(box,'p','添加服务器，复制安装命令，在 VPS 输入一次性绑定码。');
   if(d.hosts.length&&tab===0)button(box,'查看待绑定服务器',()=>openTab(1))
  }
  if(tab===1)return;
  item(content,'h2','最近任务')
 }
 const box=item(content,'div',null,'bm-sheet');
 if(tab===3){
  const sync=d.releaseSync;
  if(sync){
   item(box,'p','每 10 分钟检查 Linux amd64 和 arm64 版本。只登记版本，不自动升级。');
   for(const [name,source,label] of [['GitHub · jameqq/XrayRP',sync,'正式版'],['Docker Hub · jamqi20/xray2023',sync.docker,'固定标签']]){
    item(box,'h3',name);
    if(!source){item(box,'p','等待首次同步');continue}
    const message=source.error?'暂时无法读取发布记录':source.conflicts?'校验或版本冲突，已保留原记录':source.pending?'部分文件尚未就绪，稍后自动重试':d.time-source.checked>1500?'同步超时，请检查定时任务':'同步正常';
    item(box,'p',message+' · 最近检查 '+date(source.checked)+(source.latest?' · 最新'+label+' '+source.latest:''));
   }
  }
  item(box,'p','升级锁定到已登记的 SHA-256。下载来源还需通过 VPS 本机策略。');
  for(const r of d.releases){
   const row=item(box,'div',null,'bm-line');item(row,'h3',r.version+' · '+r.channel+' · '+r.kind+' / '+r.arch);item(row,'p',r.source);item(row,'small',r.digest)
  }
  if(!d.releases.length)item(box,'p','尚未登记版本。');return
 }
 if(tab===8){
  item(box,'p','默认关闭。通过批量升级选择实例和稳定版，按指定时间执行一次。');
  button(box,'设置升级计划',()=>openTab(4));
  for(const s of d.schedules){
   const row=item(box,'div',null,'bm-line');item(row,'h3','#'+s.id+' · '+date(s.due)+' · '+text(s.state));
   item(row,'p','版本 #'+s.target+' · '+JSON.parse(s.ids).length+' 个实例');
   if(s.state==='pending')button(row,'取消计划',()=>modal('unschedule',s.id))
  }
  return
 }
 const jobs=tab===0?d.jobs.slice(0,5):tab===5?d.jobs.filter(j=>+j.snapshot_id):d.jobs;
 if(!jobs.length)item(box,'p',tab===5?'暂无备份，前往实例管理创建。':'暂无任务记录。');
 const batches=new Set();
 for(const j of jobs){
  const row=item(box,'div',null,'bm-line'),head=item(row,'div',null,'bm-head');
  item(head,'h3','#'+j.id+' · '+j.name+' · '+text(j.action));item(head,'span',text(j.state),'status '+(j.state==='ok'?'ok':['pending','running'].includes(j.state)?'idle':'bad'));
  item(row,'p',j.ref+' · 批次 '+j.batch+' '+text(j.batch_state)+' · '+date(j.updated));
  if(j.detail)item(row,'small',({inventory:'实例检查',backup:'备份检查',probe_required:'旧版 Agent 缺少本地探针，请先更新 Agent',preflight:'检查近期心跳和双向流量',probe_api:'面板或节点心跳不可用，未切换',probe_offline:'实例未运行，未切换',probe_local:'本机探针配置不完整或检测失败',probe_idle:'空闲节点未通过主动验证，未切换。请检查测试账号权限和线路连通性',probe_start:'等待切换后的新心跳与流量',download:'下载与校验',applying:'切换版本',verify:'验证服务',healthy:'验证通过',saved:'已备份',restored:'已恢复',interrupted:'执行中断',bad_backup:'备份无效',rollback:'回滚待核实',accepted:'已领取'})[j.detail]||j.detail);
  if(tab===5)button(row,'回滚到备份 #'+j.snapshot_id,()=>modal('rollback',+j.snapshot_id,[+j.instance]));
  if(tab===7&&!batches.has(j.batch)&&['active','paused'].includes(j.batch_state)){
   button(row,'取消剩余任务',()=>modal('cancel',j.batch));batches.add(j.batch)
  }
 }
 if(tab===7){
  item(box,'h2','操作审计');
  for(const a of d.audit)item(box,'div',date(a.stamp)+' · '+(+a.actor?'管理员 #'+a.actor:'系统')+' · '+text(a.action)+' #'+a.subject,'bm-line')
 }
}
el('reload').onclick=reload;
setInterval(()=>{if(!document.hidden&&!dialog.open&&!content.contains(document.activeElement)&&(!chosen.size||tab!==4))reload()},15000);
reload()
})();
