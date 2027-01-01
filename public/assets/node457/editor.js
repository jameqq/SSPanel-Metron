(()=>{
const $=id=>document.getElementById(id),editor=$('op-editor'),grid=editor.querySelector('.op-grid'),server=$('server'),sort=$('sort'),out=$('op-result');
const labels={port_hop_enable:'自动跳跃（1 开启，0 关闭，留空手动）',mport:'UDP 端口范围（如 25000-25100）',hop_interval:'跳跃间隔（秒）',transport:'传输模式',host:'HTTP Host',path:'路径',mode:'XHTTP 模式',extra:'XHTTP extra',sni:'SNI',servicename:'gRPC 服务名',security:'安全层',flow:'流控',publicKey:'REALITY 公钥',shortId:'短 ID',fp:'客户端指纹',encryption:'VLESS Encryption',ech:'ECH',relayserver:'中转地址',outside_port:'对外端口',port:'端口',alpn:'ALPN',obfs:'混淆',obfs_password:'混淆密码',upmbps:'上传 Mbps',downmbps:'下载 Mbps',insecure:'跳过证书校验 0/1',congestion_control:'拥塞控制',udp_relay_mode:'UDP 转发模式',zero_rtt_handshake:'0-RTT 0/1'};
function load(){
 grid.replaceChildren();out.hidden=true;
 const v=+sort.value,tcp=v===15,parts=server.value.split(';'),first=tcp?5:1;
 const supported=v>=15&&v<=20;
 $('op-guide').textContent=v===20?'MASQUE · sing-box 1.15。填写端口和证书域名。version=3 使用 UDP，2 使用 TCP。MTU 1280。':v===19?'NaiveProxy · H2 使用 TCP，H3 使用 UDP，双协议需同时放行。默认端口 443，强制证书校验。使用 IP 或中转时填写证书域名。':supported?'保留原地址中的其他参数。多项参数使用 | 分隔。':'结构化编辑支持 VLESS、Hysteria2、TUIC、AnyTLS 和 NaiveProxy。';
 $('op-preview').disabled=!supported;if(!supported)return;
 function field(title,value,set,mode=false){
 const l=document.createElement('label'),i=document.createElement(mode?'select':'input');
 if(mode){
   for(const [id,text] of [['h2','HTTPS / HTTP/2'],['h3','QUIC / HTTP/3'],['dual','HTTP/2 + HTTP/3 双协议']])i.add(new Option(text,id));
   value=value||'h2';
 }
 l.textContent=title;i.value=value||'';i.autocomplete='off';
 i.oninput=()=>{
 const val=i.value.trim();out.hidden=true;
 const invalid=val.includes(';')||val.includes('|');i.setCustomValidity(invalid?'不能包含分号或竖线':'');
 if(invalid)i.reportValidity();
 if(invalid)return;
 set(val);
 if(tcp){if(!parts[1])parts[1]='443';if(!parts[2])parts[2]='0';if(!parts[3])parts[3]='tcp';if(!parts[4])parts[4]='none'}
 server.value=parts.join(';');server.dispatchEvent(new Event('change',{bubbles:true}));
 };
 l.append(i);grid.append(l);
 }
 field('服务器',parts[0],x=>parts[0]=x);
 if(tcp){field('端口',parts[1]||443,x=>parts[1]=x);field('传输协议',parts[3]||'tcp',x=>parts[3]=x);field('TLS / 伪装',parts[4]||'none',x=>parts[4]=x)}
 const keys=v===20?'port version':v===19?'port transport':tcp?'host path mode extra servicename security flow publicKey shortId fp encryption':'port insecure '+(v===16?'obfs obfs_password upmbps downmbps port_hop_enable mport hop_interval':v===17?'congestion_control udp_relay_mode zero_rtt_handshake':'');
 for(const k of (keys+(v>=19?' sni relayserver outside_port':' sni alpn ech relayserver outside_port')).split(' ').filter(Boolean)){
 let idx=first,val='';
 for(let j=first;j<parts.length;j++)for(const kv of parts[j].split('|'))if(kv.startsWith(k+'=')){idx=j;val=kv.slice(k.length+1)}
 field(k==='version'?'HTTP 版本（2 或 3）':labels[k],val,x=>{
 const opts=(parts[idx]||'').split('|').filter(y=>y&&!y.startsWith(k+'='));
 if(x)opts.push(k+'='+x);parts[idx]=opts.join('|');
 },k==='transport');
 }
}
editor.ontoggle=()=>{if(editor.open)load()};
sort.addEventListener('change',load);server.addEventListener('input',load);
$('op-config').oninput=()=>out.hidden=true;
$('op-preview').onclick=async()=>{
 out.hidden=false;out.textContent='正在验证…';
 const body=new URLSearchParams({id:$('op-preview').dataset.id||0,sort:sort.value,server:server.value,custom_config:$('op-config').value});
 try{
 const r=await fetch('/admin/node/preview',{method:'POST',headers:{'X-Requested-With':'XMLHttpRequest'},body});
 const data=await r.json();out.replaceChildren();
 if(!data.ret){out.textContent=data.msg;return}
 for(const [name,val] of Object.entries(data.preview)){
  if(val==null)continue;
  const text=typeof val==='string'?val:JSON.stringify(val,null,2);
  out.append(name+'  ');
  if(text.includes('://')||typeof val!=='string'){
   const copy=document.createElement('button');copy.type='button';copy.textContent='复制预览';
   copy.onclick=async()=>{try{await navigator.clipboard.writeText(text);copy.textContent='已复制'}catch{copy.textContent='请手动复制'}};
   out.append(copy)
  }
  out.append('\n'+text+'\n\n')
 }
 }catch{out.textContent='预览失败，请检查配置或登录状态。'}
};
})();
