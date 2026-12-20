{include file='include/tutorial/clients.tpl'}
<link rel="stylesheet" href="/assets/site-guides/20261125/guide.css">
<div id="client-downloads" class="card card-custom gutter-b sg-shell" data-sg-theme="{$theme_style|escape:'html'}">
 <div class="card-header border-0 pt-5"><div class="card-title"><div><h3 class="font-weight-bolder mb-2">客户端下载与图文教程</h3><p class="text-muted mb-0">选择设备，跟着图示完成安装、添加订阅和连接。</p></div></div></div>
 <div class="card-body pt-3">
  <picture><source media="(max-width:575px)" srcset="/assets/site-guides/20261125/overview-mobile.svg"><img class="sg-overview" src="/assets/site-guides/20261125/overview.svg" width="960" height="170" alt="四步开始：下载客户端、复制订阅、导入并更新、选择节点连接"></picture>
  <ul class="nav nav-pills sg-tabs" role="tablist" aria-label="选择设备系统">
   <li class="nav-item"><a class="nav-link active" data-toggle="pill" href="#tab_windows" role="tab" aria-controls="tab_windows" aria-selected="true">Windows</a></li>
   <li class="nav-item"><a class="nav-link" data-toggle="pill" href="#tab_android" role="tab" aria-controls="tab_android" aria-selected="false">Android</a></li>
   <li class="nav-item"><a class="nav-link" data-toggle="pill" href="#tab_macos" role="tab" aria-controls="tab_macos" aria-selected="false">macOS</a></li>
   <li class="nav-item"><a class="nav-link" data-toggle="pill" href="#tab_ios" role="tab" aria-controls="tab_ios" aria-selected="false">iPhone / iPad</a></li>
  </ul>
  <div class="tab-content">
   <div class="tab-pane active" id="tab_windows" role="tabpanel">
    {assign var=sg_client value=$sg_clients['v2rayn']}
    <div class="sg-client-row"><div class="sg-client-summary"><h4>{$sg_client['name']|escape:'html'}</h4><span class="sg-badge">{$sg_client['tag']|escape:'html'}</span><p>{$sg_client['intro']|escape:'html'}</p></div>
     <div class="sg-actions"><a class="btn btn-primary btn-sm" href="{$sg_client['download']|escape:'html'}" target="_blank" rel="noopener noreferrer">官方下载</a><a class="btn btn-light-primary btn-sm" href="/user/tutorial?os=Windows&amp;client=V2rayN">图文教程</a>
      {if !empty($subInfo[$sg_client['sub_key']])}<button type="button" class="btn btn-light btn-sm copy-text" data-clipboard-text="{$subInfo[$sg_client['sub_key']]|escape:'html'}">复制 {$sg_client['format']|escape:'html'} 订阅</button>{/if}
     </div></div>
    {assign var=sg_client value=$sg_clients['verge']}
    <div class="sg-client-row"><div class="sg-client-summary"><h4>{$sg_client['name']|escape:'html'}</h4><span class="sg-badge">{$sg_client['tag']|escape:'html'}</span><p>{$sg_client['intro']|escape:'html'}</p></div>
     <div class="sg-actions"><a class="btn btn-primary btn-sm" href="{$sg_client['download']|escape:'html'}" target="_blank" rel="noopener noreferrer">官方下载</a><a class="btn btn-light-primary btn-sm" href="/user/tutorial?os=Windows&amp;client=Clash">图文教程</a>
      {if !empty($subInfo[$sg_client['sub_key']])}<button type="button" class="btn btn-light btn-sm copy-text" data-clipboard-text="{$subInfo[$sg_client['sub_key']]|escape:'html'}">复制 {$sg_client['format']|escape:'html'} 订阅</button>{/if}
     </div></div>
   </div>
   <div class="tab-pane" id="tab_android" role="tabpanel">
    {assign var=sg_client value=$sg_clients['v2rayng']}
    <div class="sg-client-row"><div class="sg-client-summary"><h4>{$sg_client['name']|escape:'html'}</h4><span class="sg-badge">{$sg_client['tag']|escape:'html'}</span><p>{$sg_client['intro']|escape:'html'}</p></div>
     <div class="sg-actions"><a class="btn btn-primary btn-sm" href="{$sg_client['download']|escape:'html'}" target="_blank" rel="noopener noreferrer">官方下载</a><a class="btn btn-light-primary btn-sm" href="/user/tutorial?os=Android&amp;client=V2rayNG">图文教程</a>
      {if !empty($subInfo[$sg_client['sub_key']])}<button type="button" class="btn btn-light btn-sm copy-text" data-clipboard-text="{$subInfo[$sg_client['sub_key']]|escape:'html'}">复制 {$sg_client['format']|escape:'html'} 订阅</button>{/if}
     </div></div>
    {assign var=sg_client value=$sg_clients['clashmeta']}
    <div class="sg-client-row"><div class="sg-client-summary"><h4>{$sg_client['name']|escape:'html'}</h4><span class="sg-badge">{$sg_client['tag']|escape:'html'}</span><p>{$sg_client['intro']|escape:'html'}</p></div>
     <div class="sg-actions"><a class="btn btn-primary btn-sm" href="{$sg_client['download']|escape:'html'}" target="_blank" rel="noopener noreferrer">官方下载</a><a class="btn btn-light-primary btn-sm" href="/user/tutorial?os=Android&amp;client=Clash">图文教程</a>
      {if !empty($subInfo[$sg_client['sub_key']])}<button type="button" class="btn btn-light btn-sm copy-text" data-clipboard-text="{$subInfo[$sg_client['sub_key']]|escape:'html'}">复制 {$sg_client['format']|escape:'html'} 订阅</button>{/if}
     </div></div>
   </div>
   <div class="tab-pane" id="tab_macos" role="tabpanel">
    {assign var=sg_client value=$sg_clients['verge']}
    <div class="sg-client-row"><div class="sg-client-summary"><h4>{$sg_client['name']|escape:'html'}</h4><span class="sg-badge">{$sg_client['tag']|escape:'html'}</span><p>{$sg_client['intro']|escape:'html'}</p></div>
     <div class="sg-actions"><a class="btn btn-primary btn-sm" href="{$sg_client['download']|escape:'html'}" target="_blank" rel="noopener noreferrer">官方下载</a><a class="btn btn-light-primary btn-sm" href="/user/tutorial?os=MacOS&amp;client=Clash">图文教程</a>
      {if !empty($subInfo[$sg_client['sub_key']])}<button type="button" class="btn btn-light btn-sm copy-text" data-clipboard-text="{$subInfo[$sg_client['sub_key']]|escape:'html'}">复制 {$sg_client['format']|escape:'html'} 订阅</button>{/if}
     </div></div>
   </div>
   <div class="tab-pane" id="tab_ios" role="tabpanel">
    {assign var=sg_client value=$sg_clients['shadowrocket']}
    <div class="sg-client-row"><div class="sg-client-summary"><h4>{$sg_client['name']|escape:'html'}</h4><span class="sg-badge">{$sg_client['tag']|escape:'html'}</span><p>{$sg_client['intro']|escape:'html'}</p></div>
     <div class="sg-actions"><a class="btn btn-primary btn-sm" href="{$sg_client['download']|escape:'html'}" target="_blank" rel="noopener noreferrer">官方下载</a><a class="btn btn-light-primary btn-sm" href="/user/tutorial?os=iOS&amp;client=Shadowrocket">图文教程</a>
      {if !empty($subInfo[$sg_client['sub_key']])}<button type="button" class="btn btn-light btn-sm copy-text" data-clipboard-text="{$subInfo[$sg_client['sub_key']]|escape:'html'}">复制 {$sg_client['format']|escape:'html'} 订阅</button>{/if}
     </div></div>
   </div>
  </div><div class="sg-note">安装后先看对应教程；订阅格式要与客户端匹配。下载页打不开时，可通过<a href="/user/ticket">工单</a>联系站点客服。</div>
 </div>
</div>
