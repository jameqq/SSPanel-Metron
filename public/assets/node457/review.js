(()=>{
 const box=document.getElementById('admin-review'),root=box.querySelector('div'),button=box.querySelector('button');
 const fmt=n=>n==null?'—':n>=1073741824?(n/1073741824).toFixed(2)+' GB':n>=1048576?(n/1048576).toFixed(2)+' MB':n>=1024?(n/1024).toFixed(2)+' KB':n+' B';
 const when=t=>+t?new Date((+t+28800)*1000).toISOString().slice(5,19).replace('T',' '):'—';
 function add(p,tag,text,cls=''){
  const e=document.createElement(tag);e.textContent=text;e.className=cls;p.append(e);return e;
 }
 const day=document.getElementById('auto_reset_day'),quota=document.getElementById('auto_reset_bandwidth'),tip=document.getElementById('reset-preview');
 if(day&&quota&&tip){
  const preview=()=>{
   const n=Number(day.value),today=new Date(Date.now()+28800000);
   if(!n){tip.textContent='未启用固定日重置';return}
   if(!Number.isInteger(n)||n<1||n>31||!quota.value||+quota.value<0){tip.textContent='请核对重置日和额度';return}
   const at=m=>new Date(Date.UTC(today.getUTCFullYear(),m,Math.min(n,new Date(Date.UTC(today.getUTCFullYear(),m+1,0)).getUTCDate())));
   const m=today.getUTCMonth(),next=at(m)>today?at(m):at(m+1);
   tip.textContent='下次固定日预计 '+next.toISOString().slice(0,10)+' · 重置为 '+quota.value+' GB · 需账号和等级有效'+(n>28?' · 短月取月末':'')
  };
  for(const input of [day,quota])input.addEventListener('input',preview);
  preview()
 }
 function table(label,headers,rows){
  add(root,'h5',label,'mt-5');
  if(!rows.length){add(root,'small','暂无记录');return}
  const scroller=add(root,'div','','table-responsive');scroller.style.maxHeight='320px';
  const t=add(scroller,'table','','table table-sm text-nowrap');
  const tr=add(add(t,'thead',''),'tr','');
  headers.split(' ').forEach(h=>add(tr,'th',h));
  const body=add(t,'tbody','');
  for(const values of rows){
   const line=add(body,'tr','');
   for(const value of values)add(line,'td',value);
  }
 }
 async function load(){
  if(button.disabled)return;
  button.disabled=true;root.textContent='正在读取…';
  try{
   const r=await fetch(box.dataset.api,{cache:'no-store'});
   if(!r.ok)throw Error();
   const d=await r.json();root.replaceChildren();
   if(d.report){
    const m=d.report;
    if(!d.at){root.textContent='等待首次巡检';return}
    const stale=Date.now()/1000-d.at>200;
    add(root,'p',when(d.at)+(stale?' · 巡检数据已超时':' · 最近一次巡检'),stale?'text-danger':'text-muted');
    add(root,'p','CPU '+(m.cpu??'—')+'%　可用内存 '+m.mem+' MB　剩余磁盘 '+m.disk+'%　数据库连接 '+m.db);
    add(root,'p','主节点 '+m.total+'　在线 '+m.online+'　维护 '+m.maint+'　未在线 '+m.offline+'　尚未回传新版信息 '+m.legacy);
    add(root,'p','今日原始流量 '+fmt(m.raw)+'　计费 '+fmt(m.bill)+'　延迟上报 '+fmt(m.late));
    add(root,'p',when(m.hour)+' 起一小时 · '+(m.mismatch?'明细与汇总不一致':'原始与计费流量对账通过')+'　扣量差异 '+m.diff+' 笔',m.mismatch||m.diff?'text-danger':'text-success');
    for(const msg of m.alerts)add(root,'div',msg,'text-warning');
    return;
   }
   add(root,'small','按采样结束时间倒序。跨重置日的历史补报可能计费但不扣当前额度。横向滑动查看批次，— 表示未记录。');
   table('最近 100 条上报','采样结束 节点 原始上传 原始下载 倍率 计费 实扣 延迟 采样开始 到达 批次',d.logs.map(x=>[when(x.log_time),'#'+x.node_id,fmt(x.u),fmt(x.d),'×'+x.rate,fmt(x.billed),fmt(x.charged),+x.received_at?x.received_at-x.log_time+' 秒':'—',when(x.sample_start),when(x.received_at),x.batch||'—']));
   table('流量重置','日期 原因 重置前已用 新额度',d.resets.map(x=>[when(x.period),x.reason==='fixed'?'固定日':'套餐',fmt(x.previous_used),fmt(x.quota)]));
   table('最近变更','时间 操作 内容',d.events.map(x=>[when(x.event_at),x.action==='admin_edit'?'后台修改 · 旧值到新值':'扣量差异',x.details]));
   table('套餐记录','时间 套餐',d.plans.map(x=>[when(x.datetime),'#'+x.shopid]));
   table('最近订阅请求','时间 类型',d.subs.map(x=>[x.request_time,x.subscribe_type]));
   table('24 小时内配置同步','节点 变更时间 确认时间',d.sync.map(x=>['#'+x.node_id,when(x.changed),+x.confirmed?when(x.confirmed):'尚无回执']));
  }catch{root.textContent='读取失败，请刷新重试'}finally{button.disabled=false}
 }
 button.onclick=load;
 box.ontoggle=()=>{if(box.open&&!root.textContent)load()};
 if(box.open)load();
})();
