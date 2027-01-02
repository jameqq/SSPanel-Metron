(()=>{
'use strict';
const el=id=>document.getElementById('bm-'+id), content=el('content'), dialog=el('dialog');
const tabs=['运维总览','服务器','实例管理','版本管理','批量升级','备份回滚','实时监控','任务日志','自动升级','流量核查'];
const labels={probe_ok:'主动验证通过 · 任务',probe_failed:'主动验证失败 · 任务',bind:'新增节点服务器',rename:'编辑服务器',revoke:'撤销凭证',release:'登记版本',restart:'重启',upgrade:'升级 XrayR',backup:'备份',rollback:'回滚',cancel:'取消剩余任务',schedule:'定时升级',unschedule:'取消计划',pending:'等待中',active:'进行中',ok:'成功',failed:'失败',paused:'已暂停',running:'执行中',unknown:'失联待核实',rollback_failed:'回滚未通过',rolled_back:'已回滚',complete:'已完成',submitted:'已提交',cancelled:'已取消',registered:'注册成功',denied:'验证失败',inventory_changed:'实例变更',schedule_failed:'定时任务失败'};
Object.assign(labels,{remove_instance:'移除实例',restore_instance:'恢复实例',restore_node:'恢复节点设置',resolve:'解除未接单任务',agent_update:'升级 Agent',accepted:'已接单',confirmed_not_accepted:'核实未接单',not_accepted:'已核实未接单',agent_ack:'确认新版通信',agent_rollback:'Agent 已恢复旧版',agent_ready:'Agent 已更新',agent_switch:'Agent 切换中',agent_signature:'安装包签名不匹配'});
let page=0,hours=2,metric='cpu',sort='',state='',uid='',node='',epoch=0,queued=false;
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
const baseStatus=h=>+h.revoked?'已撤销':!+h.seen?(h.expires>d.time?'待绑定':'绑定过期'):online(h)?'在线':'离线';
const maintenance=h=>+h.maint_until>d.time;
const status=h=>maintenance(h)?'维护中':!online(h)?baseStatus(h):({signature:'签名不匹配',unconfirmed:'双向待确认',ok:'双向正常'}[info(h).link]||'在线 · 旧版');
const active=h=>!maintenance(h)&&online(h)&&+h.writable&&!['signature','unconfirmed'].includes(info(h).link);
const newer=(v,current)=>{
 v=String(v||'').replace(/^v\.?/i,'');current=String(current||'').replace(/^v\.?/i,'');
 return /^\d+\.\d+\.\d+$/.test(current)&&/^\d+\.\d+\.\d+$/.test(v)&&v.localeCompare(current,'en',{numeric:true})>0
};
const upgrade=i=>d.releases.some(r=>r.channel==='Stable'&&r.arch===info(host(i)).arch&&r.kind===i.kind&&newer(r.version,i.version));
const rate=n=>n>1048576?(n/1048576).toFixed(1)+' MB/s':Math.round((n||0)/1024)+' KB/s';
const text=x=>labels[x]||x;
function select(p,options,selected){
 const e=item(p,'select');for(const [id,name] of options)e.add(new Option(name,id));if(selected!==undefined)e.value=selected;return e
}
function openTab(t){epoch++;page=0;tab=t;query=group=kind=sort=state='';chosen.clear();watch=0;reload()}
async function request(body,light=false){
 const res=await fetch('/admin/backend/data'+(body?'':'?'+new URLSearchParams({tab,page,uid,node,light:+light})),body?{method:'POST',headers:{'Content-Type':'application/json','X-Manager-CSRF':d.csrf},body:JSON.stringify(body)}:{cache:'no-store',signal:typeof AbortSignal!=='undefined'&&AbortSignal.timeout?AbortSignal.timeout(20000):undefined});
 if(res.redirected)throw Error('登录已过期，请重新登录');
 const data=await res.json();
 if(!res.ok)throw Error(data.error||'读取失败');return data
}
let fullAt=0,retryAt=0;
async function reload(poll){
 if(poll===true&&Date.now()<retryAt)return;
 if(busy){queued=true;return}busy=true;const at=epoch;
 try{
 const light=poll===true&&d&&[0,1,2,4,7].includes(tab)&&Date.now()-fullAt<60000;
 const next=await request(null,light);if(epoch!==at)return;
 if(light)next.releases=d.releases;else fullAt=Date.now();
 if(tab===9){d={...d,time:next.time,csrf:next.csrf,review:next.review}}else d=next;
 if(tab===6&&watch)history=await request({op:'monitor',id:watch,hours});if(epoch!==at)return;retryAt=0;render();el('time').textContent='最近同步 '+date(d.time)}
 catch(e){retryAt=Date.now()+60000;el('time').textContent='未能更新，请刷新或重新登录'}
 finally{busy=false;if(queued){queued=false;reload()}}
}
function field(name,title,type='text',options){
 const box=item(el('fields'),'label',title);
 const input=options?select(box,options):item(box,'input');input.name=name;input.required=true;
 if(!options)input.type=type;return input
}
function modal(op,id=0,ids=[]){
 const fields=el('fields'),submit=el('submit');
 fields.replaceChildren();el('title').textContent=text(op);el('error').textContent='';submit.hidden=false;submit.disabled=false;el('close').textContent='取消';
 if(op==='bind'||op==='rename'){
  const h=d.hosts.find(x=>+x.id===+id);
  field('name','服务器名称').value=h?.name||'';
  const region=field('region','地区或分组（选填）');region.required=false;region.value=h?.region||'';
  const renew=field('renew_on','续费日期（选填）','date');renew.required=false;renew.value=h?.renew_on||'';
  const quota=field('quota_gib','月流量提醒（收发合计 GiB，留空关闭）','number');quota.required=false;quota.min=1;quota.max=99999999;quota.value=+h?.quota_gib||'';
  for(const [key,label,len] of [['provider','供应商',80],['labels','标签',120],['memo','备注（请勿填写凭证）',255]]){
   const input=field(key,label+' · 选填');input.required=false;input.maxLength=len;input.value=h?.[key]||''
  }
  const cost=field('cost','月费用（选填）','number');cost.required=false;cost.min=0;cost.step='0.01';cost.value=h?.cost??'';
  field('currency','费用币种','',['CNY','USD','HKD','JPY','EUR'].map(k=>[k,k])).value=h?.currency||'CNY';
  const until=field('maint_until','维护至（本地时间，最长 30 天，留空结束）','datetime-local');until.required=false;
  if(+h?.maint_until>d.time){const t=new Date(h.maint_until*1000);until.value=new Date(t.getTime()-t.getTimezoneOffset()*60000).toISOString().slice(0,16)}
  if(op==='bind'){
   field('mode','安装方式','',[['full','新 VPS · Agent + XrayR（Shell）'],['managed','已有后端 · 仅装 Agent，允许管理'],['monitor','已有后端 · 仅装 Agent，只监控']]);
   item(fields,'p','每台 VPS 生成独立绑定码，15 分钟有效。联合安装允许后台升级，XrayR 等你配置后手动启动。已有 Shell 或 Docker 后端请选择仅装 Agent。')
  }
 }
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
   for(const key of new Set(rows.map(i=>+i.host))){
    const h=d.hosts.find(x=>+x.id===key),f=info(h);
    const tips=[!active(h)?'不具备下发条件':'',f.available_mb==null?'内存余量未知':f.available_mb<64?'可用内存不足 64 MiB':f.available_mb<128?'可用内存偏低':'',f.free_mb<512?'磁盘不足 512 MiB':'',f.swap_mb===0?'无 Swap':'',newer(d.agent,f.agent)?'Agent 可更新':''].filter(Boolean);
    item(fields,'p',h.name+' · '+(tips.join(' / ')||'当前资源未发现异常')+' · 最终以执行前检查为准',tips.length?'bm-warn':'')
   }
   const match=d.releases.filter(r=>rows.every(i=>i.kind===r.kind&&info(host(i)).arch===r.arch)&&(op!=='schedule'||r.channel==='Stable'));
   const latest=match.filter(r=>r.channel==='Stable'&&rows.every(i=>newer(r.version,i.version))).sort((a,b)=>newer(a.version,b.version)?-1:newer(b.version,a.version)?1:0)[0];
   const target=field('id','指定版本','',[['','选择兼容版本'],...match.map(r=>[r.id,r.version+' · '+r.channel+' · '+r.digest.slice(0,10)])]);
   if(latest)target.value=latest.id;
   if(!match.length)item(fields,'p','没有适用于全部所选实例的版本，请按架构及部署方式分别选择。');
   if(op==='schedule')field('due','执行时间（浏览器本地时间）','datetime-local')
  }
  if(op==='agent_update')item(fields,'p','只更新运维 Agent，按服务器去重。更新失败自动恢复原程序。');else if(op!=='backup')item(fields,'p','逐节点检查最近 3 分钟的心跳和双向流量，空闲线路由面板测试账号主动验证。切换后重新检查。已配置本机探针的实例沿用原设置。');
  item(fields,'p',op==='backup'?'配置备份保存在 VPS 本地。':'操作可能中断连接。先执行第一台，每个实例通过后观察 5 分钟，再处理下一个。失败时暂停。')
 }
 let expected;
 if(op==='remove_instance'||op==='restore_instance'){
  const remove=op==='remove_instance',i=(remove?d.instances:d.removed).find(x=>+x.id===+id);
  expected=i.nodes;
  item(fields,'p',host(i).name+' · '+i.ref+' · '+JSON.parse(i.nodes).map(n=>'#'+n).join(' '));
  item(fields,'p',remove?'仅从运维管理和升级列表移除该实例。VPS 上的服务继续运行，节点、备份和记录均保留。可在「已移除实例」恢复。':'恢复后按 Agent 最新上报显示。不会启动或重启服务。')
 }
 if(op==='restore_node')item(fields,'p','确认恢复变更 #'+id+' 中的设置？恢复后的倍率仅适用于后续采样。');
 if(op==='resolve')item(fields,'p','仅当 Agent 已恢复双向通信、无在途任务，且从未确认接单时才能解除。不会重发原任务。');
 if(op==='revoke')item(fields,'p','撤销 '+d.hosts.find(h=>+h.id===+id).name+' 的身份。已在本机执行的操作仍可能继续。');
 if(op==='cancel')item(fields,'p','仅取消尚未下发的任务，不中断已开始的升级。');
 field('password','再次输入管理员密码','password').autocomplete='current-password';
 const token=crypto.randomUUID().replaceAll('-','');
 el('form').onsubmit=async e=>{
  e.preventDefault();submit.disabled=true;
  const body={op,id,ids,expected,request:token,...Object.fromEntries(new FormData(e.target))};
  if('maint_until' in body)body.maint_until=body.maint_until?Math.floor(new Date(body.maint_until).getTime()/1000):0;
  if(body.due)body.due=Math.floor(new Date(body.due).getTime()/1000);
  try{
   const out=await request(body);
   if(out.code){
    fields.replaceChildren();el('title').textContent='绑定服务器';el('error').textContent='';
    const cmd=agentCommand(body.mode);
    for(const [title,value] of [['在 VPS 执行安装命令',cmd],['按提示输入一次性绑定码，仅显示本次',out.code]]){
     item(fields,'p',title);const box=item(fields,'textarea');box.readOnly=true;box.value=value;
     button(fields,'复制',async ev=>{try{await navigator.clipboard.writeText(value);ev.target.textContent='已复制'}catch{box.select()}})
    }
    if(body.mode==='full'){
     item(fields,'p','安装后编辑 /etc/XrayR/config.yml。ApiHost 填 '+panelOrigin()+'，手动填写 NodeID 和 ApiKey。');
     item(fields,'p','配置好后执行 systemctl enable --now XrayR。等待一次心跳后，在实例管理中升级。')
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
function panelOrigin(){const u=d.panel||location.origin;if(!/^https:\/\/[a-zA-Z0-9.-]+(:[0-9]+)?$/.test(u))throw Error('面板地址无效');return u}
function agentCommand(mode){
 return "( umask 077 && cd \"$(mktemp -d)\" && curl -fsS "+panelOrigin()+"/manager/install.sh -o install.sh && echo '"+d.installer+"  install.sh' | sha256sum -c - && bash install.sh "+panelOrigin()+" "+mode+" )"
}
function card(p,h){
 const c=item(p,'article'),head=item(c,'div',null,'bm-head'),f=info(h);
 item(head,'h3',h.name);item(head,'span',status(h),'status '+(online(h)?'ok':+h.seen?'bad':'idle'));
 item(c,'p',[h.region,f.os,f.arch,f.agent?'Agent '+f.agent:'',+h.writable?'可管理':'仅监控'].filter(Boolean).join(' · '));
 if(h.provider||h.labels||h.cost!=null)item(c,'p',[h.provider,h.labels,h.cost!=null?h.cost+' '+h.currency+' / 月':''].filter(Boolean).join(' · '));
 if(h.memo)item(c,'p',h.memo);
 if(maintenance(h))item(c,'p','维护至 '+date(h.maint_until)+'，暂停派发新任务','bm-warn');
 if(f.load1_x100!=null)item(c,'p','1 分钟负载 '+(f.load1_x100/100).toFixed(2)+' · '+f.cores+' 核'+(f.inode_pct==null?'':' · 文件索引占用 '+f.inode_pct+'%'));
 if(f.load5_x100!=null&&f.load15_x100!=null)item(c,'p','5 分钟负载 '+(f.load5_x100/100).toFixed(2)+' · 15 分钟负载 '+(f.load15_x100/100).toFixed(2));
 if(f.nft_available!=null)item(c,'p','nft 工具 · '+(f.nft_available?'已安装':'未检测到'));
 if(f.udp_in_errors!=null)item(c,'p','UDP 累计接收错误 '+f.udp_in_errors+' · 其中缓冲区不足 '+(f.udp_rcvbuf_errors??'—'));
 if(f.tcp_sockets!=null&&f.udp_sockets!=null)item(c,'p','系统套接字 · TCP '+f.tcp_sockets+' · UDP '+f.udp_sockets);
 if(f.masque_nodes||f.naive_nodes)item(c,'p','配置节点 · MASQUE '+f.masque_nodes+' · NaiveProxy '+f.naive_nodes+' · 所属实例未运行 '+f.tunnel_stopped);
 if(f.available_mb!=null)item(c,'p','可用内存 '+f.available_mb+' / '+f.total_mb+' MiB · Swap '+f.swap_mb+' MiB · 剩余磁盘 '+(f.free_mb==null?'未知':(f.free_mb/1024).toFixed(1)+' GiB'));
 if(h.renew_on){
  const days=Math.floor((Date.parse(h.renew_on)-Math.floor((d.time+28800)/86400)*86400000)/86400000);
  item(c,'p','续费日 '+h.renew_on+' · '+(days<0?'已过期':days===0?'今日到期':'剩余 '+days+' 天'),days<=7?'status bad':'')
 }
 if(f.month){
  const used=f.bytes/1073741824;
  item(c,'p',f.month+' 收发估算 '+used.toFixed(2)+' GiB'+(+h.quota_gib?' / '+h.quota_gib+' GiB · 剩余 '+Math.max(0,h.quota_gib-used).toFixed(2)+' GiB':''),+h.quota_gib&&used>=h.quota_gib*.9?'status bad':'');
  item(c,'small','自 '+date(f.since)+' 起按网卡计数器差值估算，含其他服务，重启或断报可能缺失，不参与计费')
 }else if(+h.quota_gib)item(c,'small','月流量提醒需 Agent 1.2.1 上报网卡计数器');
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
  button(tools,'编辑服务器',()=>modal('rename',h.id));
  const targets=d.instances.filter(i=>+i.host===+h.id&&active(h)&&+i.safe);
  if(!maintenance(h)&&+h.seen&&!targets.length&&+h.writable)item(c,'small','请确认配置中的 ApiHost 与绑定网站一致，填写 NodeID 和 ApiKey 后手动启动 XrayR。');
  if(f.link==='ok'&&targets.length){
   const b=button(tools,newer(d.agent,f.agent)?'升级 Agent 至 '+d.agent:'Agent 已是最新',()=>modal('agent_update',0,[+targets[0].id]));
   b.disabled=!newer(d.agent,f.agent)
  }
  if(+h.seen&&f.link!=='ok'&&newer(d.agent,f.agent)&&d.installer){
   item(c,'small','自动验证需更新 Agent。请在任务空闲时于原绑定网站复制命令，在 VPS 上执行一次。');
   button(tools,'复制 Agent 更新命令',async ev=>{
    try{await navigator.clipboard.writeText(agentCommand("update"));ev.target.textContent='已复制'}catch{window.prompt('复制更新命令',agentCommand('update'))}
   })
  }
  if(f.link==='signature'){
   item(c,'p','请在可信 SSH 核对面板公钥，先备份身份，确认无活动任务后再执行。');
   const cmd='systemctl stop metron-agent && ( /usr/local/bin/metron-agent trust-panel '+d.key+'; systemctl start metron-agent )';
   button(tools,'查看重新绑定命令',()=>window.prompt('核对公钥后在此服务器执行',cmd))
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
   button(actions,'仅选可升级版本',()=>{chosen.clear();eligible.filter(upgrade).forEach(i=>chosen.add(+i.id));draw()});
   const agents=eligible.filter(i=>chosen.has(+i.id)&&info(host(i)).link==='ok'&&newer(d.agent,info(host(i)).agent));
   button(actions,'升级 Agent',()=>modal('agent_update',0,agents.map(i=>+i.id))).disabled=!agents.length;
   button(actions,'清空',()=>{chosen.clear();draw()});
   for(const op of ['upgrade','schedule'])button(actions,text(op)+' · '+chosen.size,()=>modal(op,0,[...chosen]),op==='upgrade'?'primary':'').disabled=!chosen.size
  }
  for(const i of rows){
   const h=host(i),c=item(list,'article'),head=item(c,'div',null,'bm-head'),title=item(head,'h3');
   if(tab===4){
    const check=item(title,'input');check.type='checkbox';check.checked=chosen.has(+i.id);check.disabled=!active(h)||!+i.safe;check.setAttribute('aria-label','选择 '+h.name+' '+i.ref);
    check.onchange=()=>{check.checked?chosen.add(+i.id):chosen.delete(+i.id);draw()}
   }
   title.append(h.name+' · '+(i.kind==='docker'?'Docker':'Shell'));const good=online(h)&&+i.running;
   item(head,'span',!online(h)?'失联':good?'运行中':'已停止','status '+(good?'ok':'bad'));
   item(c,'p',i.ref+' · '+(i.version||'未知版本')+' · '+info(h).arch);
   item(c,'p',JSON.parse(i.nodes).map(n=>'#'+n).join('  ')||'无匹配的主节点');
   if(tab===2)for(const id of JSON.parse(i.nodes)){
    const row=d.naive?.[id];if(!row)continue;
    const s=row.stats,p=row.probe;
    if(s){
     const size=v=>v<1024?v+' B':v<1048576?(v/1024).toFixed(1)+' KiB':(v/1048576).toFixed(2)+' MiB';
     item(c,'p','#'+id+' · 进程累计 H2 '+size(s.h2)+' / H3 '+size(s.h3)+' · 上报 '+date(s.at));
     item(c,'p','证书到期 '+date(s.expires));
    }
    if(p)item(c,'p','最近实测 '+date(p.at)+' · '+Object.entries(p.lines).map(([k,ok])=>k.toUpperCase()+(ok?' 通过':' 失败')).join(' / '));
   }
   if(!+i.safe)item(c,'small','当前实例仅可查看，请检查配置路径、节点归属与持久化挂载');
   if(tab===2&&active(h)&&+i.safe){
    const bar=item(c,'div',null,'bm-tools');
    for(const op of ['backup','restart','upgrade'])button(bar,text(op),()=>modal(op,0,[+i.id]));
    if(info(h).link==='ok'&&newer(d.agent,info(h).agent))button(bar,'升级 Agent',()=>modal('agent_update',0,[+i.id]))
   }else if(!+h.writable)item(c,'small','本机策略仅允许监控')
   if(tab===2)button(c.querySelector('.bm-tools')||item(c,'div',null,'bm-tools'),'移除实例',()=>modal('remove_instance',i.id))
  }
  if(!rows.length)item(list,'p','没有匹配的实例','bm-sheet bm-empty')
 };
 if(tab===2&&d.removed?.length){
  const bin=item(content,'details',null,'bm-sheet');
  item(bin,'summary','已移除实例 · '+d.removed.length);
  for(const i of d.removed){
   const row=item(bin,'div',null,'bm-tools');
   item(row,'span',host(i).name+' · '+i.ref+' · '+JSON.parse(i.nodes).map(n=>'#'+n).join(' ')+' · '+date(i.removed_at));
   button(row,'恢复实例',()=>modal('restore_instance',i.id))
  }
 }
 search.oninput=()=>{query=search.value;chosen.clear();draw()};
 regions.onchange=modes.onchange=()=>{group=regions.value;kind=modes.value;chosen.clear();draw()};draw()
}
function fleet(bound){
 const controls=item(content,'div',null,'bm-tools');
 const q=item(controls,'input');q.type='search';q.placeholder='名称、节点 ID、版本、供应商或标签';q.value=query;
 const reg=select(controls,[['','全部地区'],...[...new Set(bound.map(x=>x.region))].map(v=>[v,v])],group);
 const filter=select(controls,[['','全部状态'],['maintenance','维护中'],['unhealthy','需处理'],['upgrade','有新版本'],['online','在线'],['offline','离线']],state);
 const order=select(controls,[['','异常优先'],['cpu','CPU ↓'],['mem','内存 ↓'],['disk','磁盘 ↓'],['rx','接收 ↓'],['tx','发送 ↓']],sort);
 const box=item(content,'div',null,'bm-fleet');
 function draw(){
  query=q.value;group=reg.value;sort=order.value;state=filter.value;
  box.replaceChildren();
  const all=bound.map(h=>{
   const a=d.instances.filter(i=>+i.host===+h.id);
   const f=info(h),bad=!online(h)||['signature','unconfirmed'].includes(f.link)||a.some(i=>!+i.running);
   const versions=[...new Set(a.map(i=>i.version||'未知'))].join(' / ');
   const nodes=a.flatMap(i=>JSON.parse(i.nodes)).map(n=>'#'+n).join(' ');
   return {h,f,bad,versions,nodes,can:a.some(upgrade)}
  }).filter(({h,f,bad,versions,nodes,can})=>(!group||group===h.region)&&(!state||({maintenance:maintenance(h),unhealthy:bad,upgrade:can,online:online(h),offline:!online(h)})[state])&&[h.name,nodes,versions,f.agent,h.provider,h.labels,h.memo].join(' ').toLowerCase().includes(query.trim().toLowerCase()));
  all.sort((a,b)=>sort?(+b.f[sort]||0)-(+a.f[sort]||0):b.bad-a.bad);
  for(const {h,f,bad,versions,nodes,can} of all){
   const row=item(box,'details'),r=item(row,'summary');
   const title=item(r,'div');item(title,'b',h.name);item(title,'small',nodes||h.region);
   const ver=item(r,'div');item(ver,'b',versions||'暂无实例');item(ver,'small','Agent '+(f.agent||'—')+(can?' · 可升级':''));
   for(const [label,v] of [['CPU',f.cpu],['内存',f.mem],['磁盘',f.disk]]){
    const cell=item(r,'div');item(cell,'small',label);item(cell,'b',v==null?'—':v+'%',v>85?'bm-warn':'')
   }
   const net=item(r,'div');item(net,'small','↓ '+rate(f.rx));item(net,'small','↑ '+rate(f.tx));
   item(r,'span',status(h),'status '+(bad?'bad':'ok'));
   row.ontoggle=()=>{if(row.open&&row.children.length===1)card(row,h)}
  }
  if(!all.length)item(box,'p','没有匹配的服务器')
 }
 q.oninput=reg.onchange=filter.onchange=order.onchange=draw;draw()
}
function review(){
 const form=item(content,'form',null,'bm-tools'),user=item(form,'input'),nid=item(form,'input');
 for(const [e,v,t] of [[user,uid,'用户 ID'],[nid,node,'节点 ID']]){e.type='number';e.min='1';e.placeholder=t;e.setAttribute('aria-label',t);e.value=v}
 item(form,'button','查询最近 24 小时','primary').type='submit';
 button(form,'清空筛选',()=>{user.value=nid.value=uid=node='';epoch++;reload()}).type='button';
 form.onsubmit=e=>{e.preventDefault();uid=user.value;node=nid.value;epoch++;reload()};
 const fmt=v=>(Number(v||0)/1048576).toFixed(2)+' MiB';
 const data=d.review;
 item(content,'p','原始流量按采集时间统计。实扣已排除重置前的补报。重复上报从本次升级开始单独记录。');
 for(const [title,rows] of Object.entries(data)){
  const sheet=item(content,'div',null,'bm-sheet');item(sheet,'h3',title);
  if(!rows.length)item(sheet,'p','暂无记录');
  for(const row of rows){
   const line=item(sheet,'div',null,'bm-review');
   for(const [k,v] of Object.entries(row)){
    const cell=item(line,'div');item(cell,'small',k);
    item(cell,'b',v==null?'—':/时间|上报于|发生于/.test(k)?(+v?date(v):'未确认'):/流量|实扣|补报|积压字节|原始|计费|未扣/.test(k)&&v>=0?fmt(v):String(v))
   }
  }
 }
}
function render(){
 const stats=el('stats'),nav=el('nav');stats.replaceChildren();nav.replaceChildren();content.replaceChildren();
 const bound=d.hosts.filter(h=>+h.seen&&!+h.revoked),live=bound.filter(online);
 for(const [key,num] of [['在线服务器',live.length],['离线服务器',bound.length-live.length],['后端实例',d.instances.length],['运行中任务',d.running]]){
  const box=item(stats,'div');item(box,'span',key);item(box,'b',num)
 }
 tabs.forEach((t,n)=>button(nav,t,()=>openTab(n),n===tab?'active':''));
 const header=item(content,'div',null,'bm-head');
 item(header,'h2',tabs[tab]);
 if(tab===9)return review();
 if(!d.probe&&tab===0)item(content,'p','自动探针配置不完整，请检查测试账号和通信文件。','bm-warn');
 if(tab<=1)button(header,'＋ 新增节点 / VPS',()=>modal('bind'),'primary');
 if(tab===3)button(header,'＋ 登记版本',()=>modal('release'),'primary');
 if(tab===2||tab===4)return instances();
 if(tab===6){
  const options=bound.map(h=>[h.id,h.name]);
  const s=select(header,[['0','选择服务器'],...options],watch);s.onchange=()=>{watch=+s.value;history=[];reload()};
  const h=bound.find(v=>+v.id===watch);
  if(h){
   card(content,h);const g=item(content,'article');
   const period=select(g,[[2,'2 小时'],[24,'24 小时'],[168,'7 天'],[720,'30 天']],hours);
   const type=select(g,[['cpu','CPU'],['mem','内存'],['disk','磁盘'],['rx','接收'],['tx','发送'],['inode_pct','文件索引'],['load1_x100','1 分钟负载'],['tcp_sockets','TCP 套接字'],['udp_sockets','UDP 套接字']],metric);
   period.onchange=()=>{hours=+period.value;epoch++;reload()};type.onchange=()=>{metric=type.value;render()};
   const net=['rx','tx'].includes(metric),percent=['cpu','mem','disk','inode_pct'].includes(metric);
   const values=history.map(r=>JSON.parse(r.sample)[metric]).filter(Number.isFinite);
   const max=percent?100:Math.max(1,...values);
   const label=n=>net?rate(n):metric==='load1_x100'?(n/100).toFixed(2):n+(percent?'%':'');
   if(values.length)item(g,'p','区间峰值 '+label(Math.max(...values))+' · 最近有效值 '+label(values[0]));
   if(history.length)item(g,'small','实际采样 '+date(history.at(-1).minute_at)+' 至 '+date(history[0].minute_at));
   if(!values.length)item(g,'p','所选时段暂无此指标');
   const bars=item(g,'div',null,'bm-bars');
   for(const r of history.slice().reverse()){
    const bar=item(bars,'i'),n=JSON.parse(r.sample)[metric];
    bar.style.height=Number.isFinite(n)?Math.max(2,n*100/max)+'%':'0';bar.title=date(r.minute_at)+' '+(Number.isFinite(n)?label(n):'未上报')
   }
  }else item(content,'p','选择已绑定的服务器查看资源与网络速率。','bm-sheet');return
 }
 if(tab<=1){
  const hosts=tab===1?d.hosts:bound;
  if(tab===1){
   const costs={};
   for(const h of bound)if(h.cost!=null)costs[h.currency]=(costs[h.currency]||0)+Math.round(+h.cost*100);
   if(Object.keys(costs).length)item(content,'p','月费合计 · '+Object.entries(costs).map(([k,v])=>(v/100).toFixed(2)+' '+k).join(' / '))
  }
  if(hosts.length)fleet(hosts);
  const list=item(content,'div',null,'bm-list');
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
 if(tab===5||tab===7){
  const controls=item(box,'div',null,'bm-tools');
  button(controls,'上一页',()=>{page--;reload()}).disabled=!page;
  item(controls,'span','第 '+(page+1)+' 页');
  button(controls,'下一页',()=>{page++;reload()}).disabled=jobs.length<=50;
  button(controls,'重新核实状态',reload)
 }
 for(const j of jobs.slice(0,50)){
  const row=item(box,'div',null,'bm-line'),head=item(row,'div',null,'bm-head');
  item(head,'h3','#'+j.id+' · '+j.name+' · '+text(j.action));item(head,'span',text(j.state),'status '+(j.state==='ok'?'ok':['pending','running'].includes(j.state)?'idle':'bad'));
  item(row,'p',j.ref+' · 批次 '+j.batch+' '+text(j.batch_state)+' · '+date(j.updated));
  if(j.detail)item(row,'small',({queue_stale:'存在超过 2 分钟未确认的流量，已停止升级。请检查面板通信并等待补报',queue_isolated:'发现隔离账单，已停止升级。请先核查流量队列',queue_unreadable:'无法读取流量队列，请核查挂载及权限',inventory:'实例检查',backup:'备份检查',probe_required:'旧版 Agent 缺少本地探针，请先更新 Agent',preflight:'检查近期心跳和双向流量',probe_api:'面板或节点心跳不可用，未切换',probe_offline:'实例未运行，未切换',probe_local:'本机探针配置不完整或检测失败',probe_idle:'空闲节点未通过主动验证，未切换。请检查测试账号权限和线路连通性',probe_start:'等待切换后的新心跳与流量',download:'下载与校验',applying:'切换版本',verify:'验证服务',healthy:'验证通过',saved:'已备份',restored:'已恢复',out_of_memory:'内存耗尽，系统终止 Agent，请核查资源后重试',inode_low:'可用文件索引不足 32 个，已中止操作',memory_low:'可用内存不足 64 MiB，未切换',disk:'磁盘可用空间不足或无法读取',interrupted:'Agent 执行中断，请核对系统日志和当前版本',bad_backup:'备份无效',rollback:'回滚待核实',accepted:'已领取'})[j.detail]||text(j.detail));
  if(j.steps){
   const log=item(row,'details');item(log,'summary','执行记录 · '+JSON.parse(j.expected||'[]').map(id=>'#'+id).join(' '));
   const steps=JSON.parse(j.steps);
   j.initial_version=steps.issued?.[1];
   for(const [k,[t]] of Object.entries(steps).sort((a,b)=>a[1][0]-b[1][0]))item(log,'p',date(t)+' · '+(({issued:'下发',preflight:'连通性预检',applying:'切换版本',verify:'验证服务',download:'下载与校验',healthy:'通过验证',probe_start:'等待心跳',saved:'备份完成',restored:'已恢复'})[k]||text(k)))
  }
  const target=d.releases.find(r=>+r.id===+j.target);
  if(j.action==='upgrade'&&target)item(row,'small',(j.initial_version?' 升级前 '+j.initial_version+' ·':'')+' 当前 '+j.version+' · 目标 '+target.version);
  if(j.state==='running'){const p=item(row,'progress');p.max=6;p.value=({accepted:1,preflight:2,download:3,applying:4,probe_start:5,verify:5})[j.detail]||0}
  if(tab===7&&j.state==='unknown'&&!j.detail&&!+j.snapshot_id)button(row,'核实后解除',()=>modal('resolve',+j.id));
  const managed=d.instances.some(i=>+i.id===+j.instance);
  if(managed&&tab===7&&['failed','rolled_back'].includes(j.state)&&j.action==='upgrade')button(row,'重新选择版本升级',()=>modal('upgrade',0,[+j.instance]));
  if(managed&&tab===5)button(row,'回滚到备份 #'+j.snapshot_id,()=>modal('rollback',+j.snapshot_id,[+j.instance]));
  if(tab===7&&!batches.has(j.batch)&&['active','paused'].includes(j.batch_state)){
   button(row,'取消剩余任务',()=>modal('cancel',j.batch));batches.add(j.batch)
  }
 }
 if(tab===7){
  item(box,'h2','节点设置记录');
  const names={parent_node_id:'父节点',type:'显示',traffic_rate:'倍率',node_class:'等级'};
  for(const r of d.changes||[]){
   const line=item(box,'div',null,'bm-line'),after=JSON.parse(r.after_json);
   item(line,'b','#'+r.node_id+' · '+date(r.stamp)+' · 管理员 #'+r.actor);
   item(line,'p',Object.entries(JSON.parse(r.before_json)).map(([k,v])=>names[k]+' '+v+' → '+after[k]).join(' · '));
   if(!r.restored)button(line,'恢复此项',()=>modal('restore_node',+r.id));else item(line,'small','已恢复')
  }
  item(box,'h2','操作审计');
  for(const a of d.audit)item(box,'div',date(a.stamp)+' · '+(+a.actor?'管理员 #'+a.actor:'系统')+' · '+text(a.action)+' #'+a.subject,'bm-line')
 }
}
el('reload').onclick=reload;
setInterval(()=>{if(!document.hidden&&!dialog.open&&!content.querySelector('details[open]')&&tab!==9&&!content.contains(document.activeElement)&&(!chosen.size||tab!==4))reload(true)},15000);
const account=new URLSearchParams(location.search).get('uid');
reload().then(()=>{if(d&&epoch===0&&/^[1-9]\d*$/.test(account)){uid=account;openTab(9)}})
})();
