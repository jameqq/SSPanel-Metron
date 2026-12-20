{include file='include/tutorial/clients.tpl'}
{assign var=sg_client value=$sg_clients[$guide_key]}
<!DOCTYPE html><html lang="zh-CN"><head>
<title>{$sg_client['name']|escape:'html'} 图文教程 — {$config['appName']|escape:'html'}</title>
<link rel="stylesheet" href="/assets/site-guides/20261125/guide.css">
{include file='include/global/head.tpl'}
<div class="d-flex flex-column flex-root"><div class="d-flex flex-row flex-column-fluid page"><div class="d-flex flex-column flex-row-fluid wrapper" id="kt_wrapper">
{include file='include/global/menu.tpl'}
<div class="content d-flex flex-column flex-column-fluid" id="kt_content"><div class="container sg-shell sg-guide" data-sg-theme="{$theme_style|escape:'html'}">
 <div class="sg-guide-heading"><a href="/user#client-downloads">← 返回首页客户端下载</a><h1>{$sg_client['name']|escape:'html'} 图文使用教程</h1><p>{$sg_client['platform']|escape:'html'} · 下载、添加订阅、更新节点和开始连接</p></div>
 <div class="card card-custom gutter-b"><div class="card-body"><div class="sg-actions"><a class="btn btn-primary" href="{$sg_client['download']|escape:'html'}" target="_blank" rel="noopener noreferrer">前往官方下载</a>
 {if !empty($subInfo[$sg_client['sub_key']])}<button type="button" class="btn btn-light-primary copy-text" data-clipboard-text="{$subInfo[$sg_client['sub_key']]|escape:'html'}">复制我的 {$sg_client['format']|escape:'html'} 订阅</button>{/if}
 <a class="btn btn-light" href="/user#home-subscription">返回首页订阅区</a></div><p class="sg-note mb-0">请先确认账户套餐有效且有剩余流量。订阅链接包含账户访问凭据，请勿分享；截图时遮住完整链接和二维码。</p></div></div>
 <section class="card card-custom gutter-b"><div class="card-body sg-step"><div><span class="sg-step-number">01</span><h2>下载并安装客户端</h2><p>{$sg_client['install']|escape:'html'}</p><p class="sg-muted">只从本页列出的官方发布页或 App Store 下载。</p></div><figure><a href="/assets/site-guides/20261125/{if $guide_key == 'shadowrocket'}download-ios{else}download{/if}.svg" target="_blank" rel="noopener"><img src="/assets/site-guides/20261125/{if $guide_key == 'shadowrocket'}download-ios{else}download{/if}.svg" width="760" height="420" alt="从对应的官方来源下载并安装客户端的操作示意"></a><figcaption>操作示意图 · 点击可放大</figcaption></figure></div></section>
 <section class="card card-custom gutter-b"><div class="card-body sg-step"><div><span class="sg-step-number">02</span><h2>复制对应的订阅地址</h2><p>点击上方“复制我的 {$sg_client['format']|escape:'html'} 订阅”。这是当前账户的完整订阅地址，不需要到节点列表逐个复制节点，也不要复制浏览器地址栏中的首页网址。</p><p class="sg-muted">当前客户端对应格式：<strong>{$sg_client['format']|escape:'html'}</strong>。复制成功后切换到客户端。</p></div><figure><a href="/assets/site-guides/20261125/copy.svg" target="_blank" rel="noopener"><img loading="lazy" src="/assets/site-guides/20261125/copy.svg" width="760" height="420" alt="复制订阅示意：点击当前客户端对应的复制订阅按钮"></a><figcaption>操作示意图 · 图中不含真实订阅凭据</figcaption></figure></div></section>
 <section class="card card-custom gutter-b"><div class="card-body sg-step"><div><span class="sg-step-number">03</span><h2>添加订阅并更新节点</h2><p>{$sg_client['add']|escape:'html'}</p><p class="sg-muted">保存订阅后还要更新一次；只有保存地址，节点可能不会立即出现。</p></div><figure><a href="/assets/site-guides/20261125/{$guide_key|escape:'url'}-import.svg" target="_blank" rel="noopener"><img loading="lazy" src="/assets/site-guides/20261125/{$guide_key|escape:'url'}-import.svg" width="760" height="420" alt="{$sg_client['name']|escape:'html'} 添加订阅操作示意"></a><figcaption>操作示意图 · 菜单名称可能随版本略有变化</figcaption></figure></div></section>
 <section class="card card-custom gutter-b"><div class="card-body sg-step"><div><span class="sg-step-number">04</span><h2>选择节点并开始连接</h2><p>{$sg_client['connect']|escape:'html'}</p><p class="sg-muted">使用结束后可在客户端断开；需要更换线路时，选择另一个节点再检查连接。</p></div><figure><a href="/assets/site-guides/20261125/{$guide_key|escape:'url'}-connect.svg" target="_blank" rel="noopener"><img loading="lazy" src="/assets/site-guides/20261125/{$guide_key|escape:'url'}-connect.svg" width="760" height="420" alt="{$sg_client['name']|escape:'html'} 选择节点并启动连接示意"></a><figcaption>操作示意图 · 实际界面以安装的版本为准</figcaption></figure></div></section>
 <section class="card card-custom gutter-b"><div class="card-body"><h2 class="sg-faq-title">常见问题</h2>
 <details><summary>导入后没有节点，或节点数量比较少</summary><p>检查套餐与流量是否有效，确认复制的是本教程对应格式，地址没有缺失，再执行“更新订阅”。客户端不支持的协议可能不会显示；请更新客户端，或换用能支持目标节点协议的客户端。</p></details>
 <details><summary>已经导入，但网页仍打不开</summary><p>先选中节点并启动连接。桌面端确认系统代理已开启，手机端确认已允许 VPN；不要同时开启多个代理或 VPN 客户端。然后换一条节点测试，并检查系统时间是否准确。</p></details>
 <details><summary>订阅更新失败</summary><p>确认当前网络可以访问本站，重新复制完整订阅地址后重试。不要关闭证书校验来绕过 HTTPS 报错；若持续失败，请通过工单提交客户端版本及已遮盖订阅地址的报错截图。</p></details>
 <details><summary>一键导入没有反应，或者复制按钮不可用</summary><p>先安装并打开客户端。本教程同时提供手动添加步骤；复制按钮不可用时，请在同一设备的常用浏览器中重新登录本站并重试，避免在应用内置浏览器操作。</p></details>
 <p class="sg-sources"><a href="{$sg_client['docs']|escape:'html'}" target="_blank" rel="noopener noreferrer">查看客户端官方说明</a> · <a href="/user/ticket">遇到问题，提交工单</a></p>
 </div></section>
</div></div>{include file='include/global/footer.tpl'}
</div></div></div>{include file='include/global/scripts.tpl'}
</body></html>
