{include file='admin/main.tpl'}

<main class="content">
    <div class="content-header ui-content-header">
        <div class="container">
            <h1 class="content-heading">节点列表</h1>
        </div>
    </div>
    <div class="container">
        <div class="col-lg-12 col-sm-12">
            <section class="content-inner margin-top-no">

                <div class="card">
                    <div class="card-main">
                        <div class="card-inner">
                            <details id="subscription-audit" class="card">
<summary>订阅健康检查</summary>
<p>按显示中的 Trojan、VLESS、HY2、TUIC、AnyTLS、NaiveProxy 节点模拟生成，不含真实用户信息。过滤表示客户端不支持，生成通过不代表实连成功。</p>
<button type="button" class="btn btn-primary" id="sub-run">重新检查</button>
<input type="search" aria-label="筛选订阅检查" id="sub-filter" placeholder="节点名、ID、协议或问题">
<p id="sub-summary" role="status"></p>
<div style="overflow:auto;max-height:55vh"><table class="table" style="min-width:680px">
<thead><tr><th>节点</th><th>协议</th><th>ClashMeta</th><th>sing-box</th><th>链接</th><th>诊断</th></tr></thead>
<tbody id="sub-results"></tbody></table></div>
</details>
{literal}<script>
(function(){
 const byId=id=>document.getElementById(id), box=byId('subscription-audit'), run=byId('sub-run'), info=byId('sub-summary'), filter=byId('sub-filter'), body=byId('sub-results');
 let rows=[];
 function render(){
   body.textContent='';
   rows.forEach(r=>{
     const cells=['#'+r.id+' '+r.name,r.protocol,r.meta,r.sing,r.uri,r.status.join(' · ')||'正常'];
     if(!cells.join(' ').toLowerCase().includes(filter.value.trim().toLowerCase()))return;
     const tr=body.insertRow();
     cells.forEach(x=>tr.insertCell().textContent=x);
   });
 }
 async function check(){
   run.disabled=true;info.textContent='检查中…';rows=[];render();
   try{
     const res=await fetch('/admin/node/subscription-health',{cache:'no-store'});
     if(!res.ok)throw Error();
     const data=await res.json(), c=data.counts;
     rows=data.rows;render();
     info.textContent='节点 '+c.total+' · 生成异常 '+c.failed+' · 后端不一致 '+c.mismatch+' · 待完整上报 '+c.waiting+' · sing-box 过滤 '+c.filtered;
   }catch(e){info.textContent='检查失败，请刷新页面确认管理员登录状态';}
   finally{run.disabled=false;}
 }
 box.ontoggle=()=>{if(box.open&&!run.disabled)check();};run.onclick=check;filter.oninput=render;
})();
</script>{/literal}
<details id="ops" class="card">
<summary>节点健康与批量管理</summary>
<p>点击「多地 TCP」将入口地址和端口交给 Ping.pe 检测。境外可达、境内多地持续失败时可能存在区域限制。全部失败时先检查服务和防火墙。此检测无法判断 UDP 或代理认证。旧版 Trojan 按订阅下发端口检测，鼠标悬停可查看目标。</p>
<div class="op-wrap">
<div class="op-line"><strong id="op-summary">展开后加载</strong><button type="button" id="op-refresh">刷新</button><small>展开时每分钟刷新，在线状态来自主节点，TCP 仅检查入口端口。</small></div>
<p id="op-alert" role="status"></p>
<div class="op-line">
<input type="search" id="op-q" aria-label="节点搜索" placeholder="名称或 #ID">
<select id="op-region" aria-label="地区"><option value="">全部地区</option></select>
<select id="op-sort" aria-label="协议"><option value="">全部协议</option></select>
<select id="op-level" aria-label="等级"><option value="">全部等级</option></select>
<select id="op-parent" aria-label="状态来源"><option value="">全部来源</option><option value="0">主节点</option><option value="entries">中转入口</option></select>
<select id="op-state" aria-label="节点状态"><option value="">全部状态</option><option value="maint">维护中</option><option value="offline">离线</option><option value="online">在线</option><option value="high">负载 ≥ 80%</option><option value="duplicate">配置重复</option><option value="queue">上报异常</option><option value="waiting">账号待确认</option><option value="broken">父节点失效</option><option value="hidden">隐藏</option></select>
<label><input id="op-group" type="checkbox"> 按主节点分组</label>
</div>
<div class="op-line">
<button id="op-all" type="button">选中筛选结果</button><button id="op-none" type="button">清空</button><span id="op-count"></span>
<select id="op-field" aria-label="批量操作"><option value="maintenance">维护标记</option><option value="type">显示状态</option><option value="traffic_rate">流量倍率</option><option value="node_class">等级</option><option value="parent_node_id">父节点</option></select>
<span id="op-input"></span><button id="op-save" type="button" class="op-primary" disabled>应用到已选节点</button>
</div>
<div class="op-table"><table><thead><tr><th>选择</th><th>节点 / 配置</th><th>在线状态</th><th>人数</th><th>负载</th><th>状态来源</th><th>最近心跳</th><th>流量上报</th><th>关联 VPS / 部署 / 运行</th><th>后端版本</th><th>用户列表确认</th><th>待确认账号</th><th>待补报 / 隔离</th><th>等级 / 倍率</th><th>入口检测</th></tr></thead><tbody></tbody></table></div>
</div></details>
<link rel="stylesheet" href="/assets/node457/panel.css">
<script defer src="/assets/node457/health.js?v=naive1"></script>

                            <p>显示表项:
                                {include file='table/checkbox.tpl'}
                            </p>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    {include file='table/table.tpl'}
                </div>

                <div class="fbtn-container">
                    <div class="fbtn-inner">
                        <a class="fbtn fbtn-lg fbtn-brand-accent waves-attach waves-circle waves-light"
                           href="/admin/node/create">+</a>

                    </div>
                </div>

                <div aria-hidden="true" class="modal modal-va-middle fade" id="delete_modal" role="dialog"
                     tabindex="-1">
                    <div class="modal-dialog modal-xs">
                        <div class="modal-content">
                            <div class="modal-heading">
                                <a class="modal-close" data-dismiss="modal">×</a>
                                <h2 class="modal-title">确认要删除？</h2>
                            </div>
                            <div class="modal-inner">
                                <p>请您确认。</p>
                            </div>
                            <div class="modal-footer">
                                <p class="text-right">
                                    <button class="btn btn-flat btn-brand-accent waves-attach waves-effect"
                                            data-dismiss="modal" type="button">取消
                                    </button>
                                    <button class="btn btn-flat btn-brand-accent waves-attach" data-dismiss="modal"
                                            id="delete_input" type="button">确定
                                    </button>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                {include file='dialog.tpl'}


        </div>


    </div>
</main>


{include file='admin/footer.tpl'}

<script>
    function copy_node(id) {
        $.ajax({
            type:"POST",
            url:"/admin/node/copy",
            dataType:"json",
            data:{
                id: id
            },
            success:function(data){
                if(data.ret){
                    $("#result").modal();
                    $("#msg").html(data.msg);
                }else{
                    $("#result").modal();
                    $("#msg").html(data.msg);
                }
            },
            error:function(jqXHR){
                $("#result").modal();
                $("#msg").html(data.msg+"  发生错误了。");
            }
        });
    }

    function delete_modal_show(id) {
        deleteid = id;
        $("#delete_modal").modal();
    }

    {include file='table/js_1.tpl'}

    window.addEventListener('load', () => {
        {include file='table/js_2.tpl'}


        function delete_id() {
            $.ajax({
                type: "DELETE",
                url: "/admin/node",
                dataType: "json",
                data: {
                    id: deleteid
                },
                success: data => {
                    if (data.ret) {
                        $("#result").modal();
                        $$.getElementById('msg').innerHTML = data.msg;
                        {include file='table/js_delete.tpl'}
                    } else {
                        $("#result").modal();
                        $$.getElementById('msg').innerHTML = data.msg;
                    }
                },
                error: jqXHR => {
                    $("#result").modal();
                    $$.getElementById('msg').innerHTML = `${ldelim}data.msg{rdelim} 发生错误了。`;
                }
            });
        }

        $$.getElementById('delete_input').addEventListener('click', delete_id);
    })
</script>
