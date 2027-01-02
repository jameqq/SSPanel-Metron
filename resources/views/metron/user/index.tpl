<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <title>用户中心 &mdash; {$config["appName"]}</title>
    <link href="{$metron['assets_url']}/css/client/metron-icon.css" rel="stylesheet" type="text/css"/>
    <link href="/assets/css/components.css" rel="stylesheet" type="text/css"/>
    {include file='include/global/head.tpl'}
    <div class="d-flex flex-column flex-root">
        <div class="d-flex flex-row flex-column-fluid page">
            <div class="d-flex flex-column flex-row-fluid wrapper" id="kt_wrapper">
                {include file='include/global/menu.tpl'}
                <div class="content d-flex flex-column flex-column-fluid" id="kt_content">
                    <div class="subheader min-h-lg-175px pt-5 pb-7 subheader-transparent" id="kt_subheader">
                        <div class="container d-flex align-items-center justify-content-between flex-wrap flex-sm-nowrap">
                            <div class="d-flex align-items-center flex-wrap mr-2">
                                <div class="d-flex flex-column">
                                    <h2 class="text-white font-weight-bold my-2 mr-5">用户中心</h2>
                                </div>
                            </div>
                            <div class="d-flex align-items-center">
                                {if $user->isAbleToCheckin()}
                                    <a href="javascript:;"
                                       class="btn {$style[$theme_style]['global']['btn_subheader']} font-weight-bold py-3 px-6"
                                       id="checkin" onclick="index.checkin();">每日签到</a>
                                {else}
                                    <a href="javascript:;"
                                       class="btn btn-transparent-white font-weight-bold py-3 px-6 mr-2 disabled"
                                       disabled="disabled">已签到</a>
                                {/if}
                            </div>
                        </div>
                    </div>
<link rel="stylesheet" href="/assets/node457/usage.css?v=ops120">
                    {if $user->class != -1}
                        <div class="d-flex flex-column-fluid">
                            <div class="container ub-home {if $theme_style === 'dark'}usage-dark{/if}">
                                <div id="index-alert"></div>
<section class="usage-board" aria-label="账户概览">
 <div class="ub-plan">
  <div class="ub-top"><span>本周期剩余</span><span class="ub-badge">{foreach $metron['user_level'] as $user_level_class => $user_level_name}{if $user->class == $user_level_class}{$user_level_name|escape:'html'}{/if}{/foreach}</span></div>
  <strong class="ub-amount">{$user->unusedTraffic()}</strong>
  <div class="ub-top"><span id="ub-used">已用 {$user->usedTraffic()} / {$user->enableTraffic()}</span><span id="ub-pct">{$user->trafficUsagePercent()}%</span></div>
  <div class="ub-meter"><i style="width:{$user->trafficUsagePercent()}%"></i></div>
  <div class="ub-top"><span id="ub-next">重置日期　{$user->valid_use_loop()|escape:'html'}</span>
  {if $metron['advanceResetFlow'] === true}<button id="advance_reset_flow_onclick" type="button" onclick="index.advanceResetFlow('get');">提前重置</button>{/if}</div>
  <div class="ub-top"><span>{if $user->class >= 1 && $user->class_expire != "1989-06-04 00:05:00"}套餐到期　{substr($user->class_expire,0,10)} · 剩余 {$class_left_days} 天{else}当前等级　{$user->class}{/if}</span></div>
 </div>
 <div class="ub-trend">
  <div class="ub-top"><strong>流量统计</strong><div class="ub-switch" role="group" aria-label="流量统计范围"><button type="button" aria-pressed="true" data-span="7">7 天</button><button type="button" aria-pressed="false" data-span="30">30 天</button><button type="button" aria-pressed="false" data-span="0">节点用量</button></div></div>
  <div class="ub-top ub-controls">
   <button type="button" id="ub-mode" aria-pressed="false">计费流量 ⇄</button>
   <small id="ub-asof" role="status"></small>
   <button type="button" id="ub-refresh">刷新</button>
  </div>
  <div id="ub-daily">
  <div id="ub-total" role="status">正在读取流量记录…</div>
  <div id="ub-bars" aria-label="每日流量"></div>
  <div class="ub-top"><span id="ub-range"></span><span id="ub-readout"></span></div>
  <div id="ub-expiry"></div>
  <small id="ub-period"></small>
  <small id="ub-note"></small>
  </div>
  <div id="ub-nodes" hidden>
   <div id="ub-node-total" role="status"></div>
   <div class="ub-top"><select id="ub-window" aria-label="节点统计时段"><option value="24">近 24 小时</option><option value="72" selected>近 72 小时</option><option value="168">近 7 天</option><option value="720">近 30 天</option></select><small>按倍率统计 · 含补报，历史数据以实际留存为准</small></div>
   <div id="ub-rank" tabindex="0" aria-label="节点计费流量" aria-live="polite"></div>
  </div>
 </div>
 <div class="ub-kpis">
  <div>今日已用<b id="ub-today">{$user->TodayusedTraffic()}</b><small id="ub-yesterday">昨日记录加载中</small></div>
  <div>在线 IP<b>{$user->online_ip_count()} / {if $user->node_connector == 0}不限{else}{$user->node_connector}{/if}</b><small>最近使用　{$user->lastSsTime()|escape:'html'}</small></div>
  <div>钱包余额<b>¥ {$user->money}</b><small>累计返利　¥ {$paybacks_sum}</small></div>
  <div>重置规则<b>{if $user->auto_reset_day > 0}每月 {$user->auto_reset_day} 日{else}按套餐设置{/if}</b><small id="ub-reset">{if $user->auto_reset_day > 28}短月按最后一天重置{elseif $user->auto_reset_day > 0}重置额度　{$user->auto_reset_bandwidth} GB{else}以上方重置时间为准{/if}</small></div>
 </div>
 <nav class="ub-links" aria-label="常用操作">
  <a href="/user/node">查找节点</a><a href="/user/node#favorites">我的收藏</a><a href="#home-subscription">订阅管理</a><a href="#client-downloads">下载与教程</a>
 </nav>
 <div style="grid-column:1/-1;padding:var(--pad)">
 <p id="ub-outlook" style="margin:0 0 8px"></p>
 <p hidden role="status" id="ub-sync"></p>
 <details><summary style="cursor:pointer;color:var(--blue)">更新订阅后无法连接？</summary><p>请先核对剩余额度和到期日，在客户端更新订阅并重新选择节点。若只有一条线路异常，请查看<a href="/user/node">节点状态</a>，提交工单时附节点名和失败时间，请勿发送订阅链接。</p></details>
 </div>
</section>
<script defer src="/assets/node457/usage.js?v=smart4"></script>
<div class="ub-tools">
 <section id="home-subscription" class="ub-card">
  <h3>订阅管理</h3>
  <p class="ub-caption">智能通用订阅支持电脑 v2rayN、安卓 v2rayNG、iOS Shadowrocket、梅林 Fancyss 和 OpenWrt PassWall。电脑增强版、iOS Shadowrocket、Fancyss Full 和 PassWall 可接收 NaiveProxy，需安装相应内核。MASQUE 仅向适配的 v2rayN 增强版和 v2rayNG 下发，Shadowrocket 暂不下发此认证格式。识别有误时可手动选择。Clash 用户请选择 ClashMeta。</p>
  <div class="ub-subs" id="ub-subs">{include file='include/index/sub_button.tpl'}</div>
  <button hidden type="button" id="ub-more" aria-controls="ub-subs" aria-expanded="false">更多客户端</button>
  <details class="mt-3">
    <summary>如何使用 NaiveProxy</summary>
    <p>双协议节点有两条线路，共用流量额度。H2 使用 TCP，H3 使用 QUIC（UDP）。网络不支持 UDP 时请选择 H2。官方客户端请按所选线路下载对应配置。</p>
    <p>请确认客户端内核支持 Naive 出站（sing-box 1.13+ 需含 Naive 组件，Mihomo 建议使用 v1.19.36 或更新的兼容版本），在上方 NaiveProxy 菜单复制对应链接，在客户端添加远程订阅并更新。若套餐没有此类节点，请继续使用原订阅。“仅 Naive”只包含该协议，“混合”同时保留其他兼容节点。</p>
    <p>使用 <a href="https://github.com/klzgrad/naiveproxy/releases" target="_blank" rel="noopener noreferrer">官方桌面客户端</a> 时，打开节点详情，下载 config.json 到程序目录，启动 naive 后将应用的 SOCKS5 代理设为 127.0.0.1:1080。入口与证书域名不同时请使用专用订阅。</p>
    <p>请勿分享订阅链接或配置。重置订阅后需重新导入。</p>
  </details>
 </section>
 <div class="ub-download">{include file='include/index/client.tpl'}</div>
 <section class="ub-card ub-news">
  <div class="ub-top"><h3>最新公告</h3>{if $ann}<time>{$ann->date|escape:'html'}</time>{/if}</div>
  <div class="ub-post">{if $ann}{$ann->content}{else}暂无公告{/if}</div>
 </section>
</div>
                            </div>
                        </div>
                    {else}
                        <div class="d-flex flex-column-fluid">
                            <div class="container">
                                <div id="index-alert">
                                </div>
                                <div class="row">
                                    <div class="col-12">
                                        <div class="card">
                                            <div class="card-body">
                                                <h3 class="animated tada mt-5 text-center" style="color:#191d21;font-size: 2rem;">👋
                                                    Hi, {$user->user_name}</h3>
                                                <h5 class="mb-5 mt-2 text-center"
                                                    style="color:#191d21d5">按照下面步骤开始使用吧!</h5>
                                                <div class="row mt-4">
                                                    <div class="col-12 col-lg-8 offset-lg-2">
                                                        <div class="wizard-steps">
                                                            <div class="wizard-step wizard-step-active"
                                                                 onclick="location='/user/shop'">
                                                                <div class="wizard-step-icon">
                                                                    <i class="fas fa-shopping-cart" style="color: #fff;"></i>
                                                                </div>
                                                                <div class="wizard-step-label">
                                                                    前往商店购买会员订阅计划或免费试用
                                                                </div>
                                                            </div>
                                                            <div class="wizard-step wizard-step-active"
                                                                 onclick="location='/user/help'">
                                                                <div class="wizard-step-icon">
                                                                    <i class="fas fa-download" style="color: #fff;"></i>
                                                                </div>
                                                                <div class="wizard-step-label">
                                                                    下载客户端并按照教程安装
                                                                </div>
                                                            </div>
                                                            <div class="wizard-step wizard-step-success">
                                                                <div class="wizard-step-icon">
                                                                    <i class="fas fa-grin-squint" style="color: #fff;"></i>
                                                                </div>
                                                                <div class="wizard-step-label">
                                                                    开开心心看世界
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                {include file='include/index/client.tpl'}
                                </section>
                            </div>
                        </div>
                    {/if}
                </div>
                {include file='include/global/footer.tpl'}
            </div>
        </div>
    </div>

    <div class="modal fade" id="qrcode-sublink-modal" data-backdrop="static" tabindex="-1" role="dialog"
         aria-labelledby="qrcode-sublink-modal-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content shadow-lg">
                <div class="modal-header">
                    <h4 class="modal-title {$style[$theme_style]['modal']['text_title']}"
                        id="qrcode-sublink-modal-title"><strong>扫码二维码添加订阅</strong></h4>
                </div>
                <div class="modal-body" id="qrcode-sublink-content">

                </div>
                <div class="modal-footer">
                    <button type="button" class="btn {$style[$theme_style]['modal']['btn_close']} font-weight-bold"
                            data-dismiss="modal">关闭
                    </button>
                </div>
            </div>
        </div>
    </div>

    {if $metron['advanceResetFlow'] === true}
        <div class="modal fade" id="advanceResetFlow-modal" data-backdrop="static" tabindex="-1" role="dialog"
             aria-labelledby="advanceResetFlow-modal-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered" role="document">
                <div class="modal-content shadow-lg">
                    <div class="modal-header">
                        <h4 class="modal-title {$style[$theme_style]['modal']['text_title']}"
                            id="advanceResetFlow-modal-title"><strong>流量重置确认</strong></h4>
                    </div>
                    <div class="modal-body">
                        <label class="row col-12 col-form-label kt-font-boldest">您的套餐重置日期为：<code>{$user->valid_use_loop()}
                                00:00 </code> </label>
                        <label class="row col-12 col-form-label kt-font-boldest" id="ResetFlow_day"></label>
                        <div class="kt-divider mt-4 mb-4"><span></span><span>根据距离下次重置的日期按比例为您重置流量</span><span></span>
                        </div>
                        <label class="row col-12 col-form-label kt-font-boldest" id="ResetFlow_sub_time_day"></label>
                        <label class="row col-12 col-form-label kt-font-boldest" id="ResetFlow_add_flow_gib"></label>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-primary" data-dismiss="modal"
                                id="advanceResetFlow-modal-ok" onclick="index.advanceResetFlow('set');">确定
                        </button>
                        <button type="button" class="btn {$style[$theme_style]['modal']['btn_close']} font-weight-bold"
                                data-dismiss="modal" onclick="">取消
                        </button>
                    </div>
                </div>
            </div>
        </div>
    {/if}
    <div class="modal fade" id="userClassExpire" data-backdrop="static" tabindex="-1" role="dialog"
         aria-labelledby="qrcode-sublink-modal-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content shadow-lg">
                <div class="modal-header">
                    <h4 class="modal-title {$style[$theme_style]['modal']['text_title']}"
                        id="qrcode-sublink-modal-title"><strong>账号等级过期</strong></h4>
                </div>
                <div class="modal-body">
                    您套餐已过期或还未购买套餐，请先购买套餐后使用
                </div>
                <div class="modal-footer">
                    <a href="/user/shop" class="btn btn-primary">前往购买</a>
                    <button type="button" class="btn {$style[$theme_style]['modal']['btn_close']} font-weight-bold"
                            data-dismiss="modal">关闭
                    </button>
                </div>
            </div>
        </div>
    </div>

    {include file='include/global/scripts.tpl'}
    {include file='include/global/import_sublink.tpl'}

    {if $metron['enable_pop'] === true}
        <!-- 重要公告 -->
        {include file='include/index/pop.tpl'}
        <script> mt.pop('{$metron['pop_time']}') </script>
    {/if}
    <script>
        {if $user->class == 0}
        $('#userClassExpire').modal()
        {/if}
        {if $user->class > 0 && substr($user->unusedTraffic(),0,-2) > 0 && ((substr($user->unusedTraffic(),0,-2) <= 5 && substr($user->unusedTraffic(),-2) == 'GB') || (substr($user->unusedTraffic(),0,-2) <= 1024 && substr($user->unusedTraffic(),-2) == 'MB'))}
        $('#index-alert').append('\
                <div class="alert alert-custom alert-white alert-shadow fade mb-8 show {$metron['style_shadow']}" role="alert">\
                    <div class="alert-icon">\
                        <i class="flaticon-warning"></i>\
                    </div>\
                    <div class="alert-text"><font style="vertical-align: inherit;"><font style="vertical-align: inherit;">您的流量已不足 5GB, 请注意使用! </font></font></div>\
                </div>\
            ');
        {/if}
        {if $user->class === -1}
        $('#index-alert').append('\
                <div class="alert alert-custom alert-danger alert-shadow fade mb-8 show {$metron['style_shadow']}" role="alert">\
                    <div class="alert-icon">\
                        <i class="flaticon-warning"></i>\
                    </div>\
                    <div class="alert-text"><font style="vertical-align: inherit;"><font style="vertical-align: inherit;">您的账号还未激活, 请前往商店购买套餐进行激活账号! </font></font></div>\
                </div>\
            ');
        {/if}
    </script>
    </body>
</html>
