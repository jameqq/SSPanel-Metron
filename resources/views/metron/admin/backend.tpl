{include file='admin/main.tpl'}
<main class="content">
    <div class="content-header ui-content-header"><div class="container"><h1 class="content-heading">VPS 运维中心</h1></div></div>
    <div class="container" id="bm">
        <div class="bm-top"><span id="bm-time" role="status">正在获取服务器状态…</span><button id="bm-reload">刷新</button></div>
        <div class="bm-kpi" id="bm-stats"></div>
        <nav id="bm-nav" aria-label="运维功能"></nav>
        <div id="bm-content"></div>
        <dialog id="bm-dialog"><form id="bm-form"><h2 id="bm-title"></h2><div id="bm-fields"></div><p id="bm-error" role="alert"></p><div class="bm-tools"><button type="button" id="bm-close">取消</button><button type="submit" class="primary" id="bm-submit">确认</button></div></form></dialog>
    </div>
</main>
<link rel="stylesheet" href="/assets/node457/manager.css?v=ops120">
<script defer src="/assets/node457/manager.js?v=ops120"></script>
{include file='admin/footer.tpl'}
