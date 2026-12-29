(()=>{
 const get=id=>document.getElementById('ov-'+id);
 const time=stamp=>new Date((+stamp+28800)*1000).toISOString().slice(5,19).replace('T',' ');
 const set=(id,text)=>{get(id).textContent=text};
 function value(id,n,unit=''){
  const el=get(id);
  el.textContent=n==null?'—':n;
  if(n!=null&&unit){
   const small=document.createElement('small');small.textContent=unit;el.append(small);
  }
 }
 function bytes(id,amount){
  const units=['B','KB','MB','GB','TB','PB'];
  let u=0;
  while(amount>=1024&&u<units.length-1){amount/=1024;u++}
  value(id,amount==null?null:Number(amount.toFixed(u?2:0)),units[u]);
 }
 const button=get('refresh');
 async function refresh(){
  if(button.disabled)return;
  button.disabled=true;
  const stamp=get('stamp');
  try{
   const response=await fetch('/admin/ops/overview',{cache:'no-store'});
   if(!response.ok)throw Error();
   const {at,report:m,capacity}=await response.json();
   if(!+at){set('stamp','等待首次巡检');get('data').hidden=true;return}
   const stale=Date.now()/1000-at>200;
   stamp.classList.toggle('ov-warning',stale);
   set('stamp',(stale?'巡检超时 · ':'最近巡检　')+time(at));
   const issue=m.mismatch||+m.diff>0;
   get('audit').classList.toggle('ov-issue',issue);
   set('mark',issue?'!':'✓');
   set('result',issue?'流量对账需复核':'流量对账通过');
   set('window',time(m.hour).slice(0,-3)+' – '+time(+m.hour+3600).slice(6,11));
   set('diff','扣量差异 '+m.diff+' 笔');
   const alerts=get('alerts');
   for(const id of ['raw','bill','late'])bytes(id,m[id]);
   for(const id of ['online','offline','maint','db'])value(id,m[id]);
   set('total','共 '+m.total+' 个');
   for(const id of ['online','offline'])get(id+'-bar').style.width=(m.total?100*m[id]/m.total:0)+'%';
   set('legacy',m.legacy?'在线节点中有 '+m.legacy+' 个还未回传新版信息':'');
   value('cpu',m.cpu,'%');value('mem',m.mem,'MB');value('disk',capacity?capacity.free:m.disk,capacity?'GiB':'%');
   const details=[];
   if(capacity){
    details.push('磁盘已用 '+capacity.used+'%');
    if(capacity.binlog!=null&&Date.now()/1000-capacity.binlogAt<2100)details.push('MySQL 二进制日志 '+capacity.binlog+' GiB');
    if(capacity.days!=null)details.push('按近期净增长预计可用 '+capacity.days+' 天');
    m.alerts.push(...capacity.issues);
   }
   set('capacity',details.join(' · '));
   alerts.replaceChildren(...m.alerts.map(text=>{const li=document.createElement('li');li.textContent=text;return li}));
   alerts.hidden=!m.alerts.length;
   get('data').hidden=false;
  }catch{
   stamp.classList.add('ov-warning');
   set('stamp',get('data').hidden?'读取失败，请重试':'刷新失败，当前显示上次结果');
  }finally{button.disabled=false}
 }
 button.onclick=refresh;
 refresh();
})();
