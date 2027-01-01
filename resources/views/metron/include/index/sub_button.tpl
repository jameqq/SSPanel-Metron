                                                        {if in_array('ssr',$metron['index_sub'])}
                                                        <!-- SSR订阅 -->
                                                        <div class="btn-group mb-3 mr-3">
                                                            <button type="button" class="btn btn-pill btn-ssr dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false"><i class="metron-ssr1 text-white"></i>&nbsp;&nbsp;SSR 订阅&nbsp;&nbsp;</button>
                                                            <div class="dropdown-menu">
                                                                <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo["ssr"]}">复制 SSR 订阅</button>
                                                                <div class="dropdown-divider">
                                                                </div>
                                                                <button type="button" class="dropdown-item" href="##" onclick="importSublink('ssr')">一键导入 SSR</button>
                                                            </div>
                                                        </div>
                                                        {/if}
                                                        {if in_array('clash',$metron['index_sub'])}
                                                        <!-- Clash订阅 -->
                                                        <div class="btn-group mb-3 mr-3">
                                                            <button type="button" class="btn btn-pill btn-clash dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false"><i class="metron-clash text-white"></i>&nbsp;&nbsp;Clash 订阅&nbsp;&nbsp;</button>
                                                            <div class="dropdown-menu">
                                                                <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo["clash"]}">复制 Clash 订阅</button>
                                                                <div class="dropdown-divider">
                                                                </div>
                                                                <button type="button" class="dropdown-item" href="##" onclick="importSublink('clash')">一键导入 Clash</button>
                                                            </div>
                                                        </div>
                                                        <!-- ClashMeta订阅 -->
                                                        <div class="btn-group mb-3 mr-3">
                                                            <button type="button" class="btn btn-pill btn-clash dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false"><i class="metron-clash text-white"></i>&nbsp;&nbsp;ClashMeta 订阅&nbsp;&nbsp;</button>
                                                            <div class="dropdown-menu">
                                                                <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo["clashmeta"]}">复制 ClashMeta 订阅</button>
                                                                <div class="dropdown-divider">
                                                                </div>
                                                                <button type="button" class="dropdown-item" href="##" onclick="importSublink('clashmeta')">一键导入 ClashMeta</button>
                                                            </div>
                                                        </div>
                                                        {/if}
                                                        {if in_array('sing-box',$metron['index_sub'])}
                                                        <!-- SingBox订阅 -->
                                                        <div class="btn-group mb-3 mr-3">
                                                            <button type="button" class="btn btn-pill btn-clash dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                                                <i class="metron-surfboard text-white"></i>&nbsp;&nbsp;SingBox 订阅&nbsp;&nbsp;</button>
                                                            <div class="dropdown-menu">
                                                                <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo["singbox"]}">复制 SingBox 订阅</button>
                                                                <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo['masque']|escape:'html'}">复制 MASQUE 专用订阅（sing-box 1.15 测试版）</button>
                                                                <div class="dropdown-divider">
                                                                </div>
                                                                <button type="button" class="dropdown-item" href="##" onclick="importSublink('singbox')">一键导入 SingBox</button>
                                                            </div>
                                                        </div>
                                                        {/if}
                                                        {if in_array('surge',$metron['index_sub'])}
                                                        <!-- Surge订阅 -->
                                                        <div class="btn-group mb-3 mr-3">
                                                            <button type="button" class="btn btn-pill btn-surge dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false"><i class="metron-surge text-white"></i>&nbsp;&nbsp;Surge 订阅&nbsp;&nbsp;</button>
                                                            <div class="dropdown-menu">
                                                                <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo["surge2"]}">复制 Surge 2 节点订阅</button>
                                                                <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo["surge3"]}">复制 Surge 3 节点订阅</button>
                                                                <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo["surge4"]}">复制 Surge 4 节点订阅</button>
                                                            </div>
                                                        </div>
                                                        {/if}
                                                        {if in_array('shadowrocket',$metron['index_sub'])}
                                                        <!-- Shadowrocket订阅 -->
                                                        <div class="btn-group mb-3 mr-3">
                                                            <button type="button" class="btn btn-pill btn-shadowrocket dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false"><i class="metron-shadowrocket text-white"></i>&nbsp;&nbsp;Shadowrocket 订阅&nbsp;&nbsp;</button>
                                                            <div class="dropdown-menu">
                                                                <button type="button" class="dropdown-item" href="##" onclick="qrcodeSublink('shadowrocket')">扫描二维码添加订阅</button>
                                                                <div class="dropdown-divider"></div>
                                                                <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo["shadowrocket"]}">复制 Shadowrocket 订阅</button>
                                                                <div class="dropdown-divider"></div>
                                                                <button type="button" class="dropdown-item" href="##" onclick="importSublink('shadowrocket')">一键导入 Shadowrocket</button>
                                                            </div>
                                                        </div>
                                                        <div class="btn-group mb-3 mr-3" id="sr-rules">
                                                            <button type="button" class="btn btn-pill dropdown-toggle text-white" style="background:linear-gradient(105deg,#167f99,#345dce);box-shadow:0 1px 6px #6394cf" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false"><i class="fa fa-shield-alt text-white"></i>&nbsp;&nbsp;Shadowrocket 规则&nbsp;&nbsp;</button>
                                                            <div class="dropdown-menu">
                                                                <a class="dropdown-item" href="shadowrocket://config/add/{$config['baseUrl']}/rules/shadowrocket.conf">一键导入优化规则</a>
                                                                <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$config['baseUrl']}/rules/shadowrocket.conf">复制规则下载地址</button>
                                                                <button type="button" class="dropdown-item" data-toggle="modal" data-target="#sr-rules-qr">扫码导入规则</button>
                                                                <a class="dropdown-item" href="{$config['baseUrl']}/rules/shadowrocket.conf" download="shadowrocket.conf">下载配置文件</a>
                                                                <div class="dropdown-divider"></div>
                                                                <button type="button" class="dropdown-item" data-toggle="modal" data-target="#sr-rules-guide">使用说明</button>
                                                            </div>
                                                        </div>
                                                        <div class="modal fade" id="sr-rules-qr" tabindex="-1" role="dialog" aria-labelledby="sr-qr-title" aria-hidden="true">
                                                            <div class="modal-dialog modal-dialog-centered" role="document">
                                                                <div class="modal-content shadow-lg">
                                                                    <div class="modal-header"><h4 class="modal-title" id="sr-qr-title">扫码导入 Shadowrocket 规则</h4></div>
                                                                    <div class="modal-body text-center">
                                                                        <img width="228" class="img-fluid" src="/rules/shadowrocket.png" loading="lazy" alt="Shadowrocket 配置导入二维码">
                                                                        <p class="mt-3 mb-0">请用 iPhone 相机扫码，导入后选择「使用配置」。</p>
                                                                        <small class="text-muted">仅含 DNS、分流和广告过滤规则，节点请从原订阅添加。</small>
                                                                    </div>
                                                                    <div class="modal-footer"><button type="button" class="btn btn-primary" data-dismiss="modal">关闭</button></div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="modal fade" id="sr-rules-guide" tabindex="-1" role="dialog" aria-labelledby="sr-guide-title" aria-hidden="true">
                                                            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" role="document">
                                                                <div class="modal-content shadow-lg">
                                                                    <div class="modal-header"><h4 class="modal-title" id="sr-guide-title">Shadowrocket 规则使用说明</h4></div>
                                                                    <div class="modal-body">
                                                                        <p>内置 DNS、国内直连、国外代理和广告过滤。已有节点无需重新订阅。</p>
                                                                        <ol class="pl-5 mb-3">
                                                                            <li class="mb-2">首次使用请先在「Shadowrocket 订阅」中导入节点。</li>
                                                                            <li class="mb-2">在 Safari 点「一键导入优化规则」。如未唤起小火箭，复制规则下载地址，在小火箭「配置」右上角点「＋」，粘贴并下载。</li>
                                                                            <li class="mb-2">点新配置，选择「使用配置」，将「全局路由」切换为「配置」。</li>
                                                                            <li>在「设置 → 自动更新 → 配置」开启后台更新，间隔选 1 天，并允许 iOS 后台 App 刷新。</li>
                                                                        </ol>
                                                                        <small class="text-muted">服务器每天北京时间 08:30 检查更新。手机实际更新由 iOS 调度。远程更新会覆盖此配置的本地修改。</small>
                                                                    </div>
                                                                    <div class="modal-footer"><button type="button" class="btn btn-primary" data-dismiss="modal">关闭</button></div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <script>
                                                            document.body.appendChild(document.getElementById('sr-rules-qr'));
                                                            document.body.appendChild(document.getElementById('sr-rules-guide'));
                                                        </script>
                                                        {/if}
                                                        {if in_array('stash',$metron['index_sub'])}
                                                            <!-- Stash -->
                                                            <div class="btn-group mb-3 mr-3">
                                                                <button type="button" class="btn btn-pill btn-surfboard dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                                                    <i class="text-white"></i>&nbsp;&nbsp;Stash 订阅&nbsp;&nbsp;</button>
                                                                <div class="dropdown-menu">
                                                                    <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo["stash"]}">复制 Stash 订阅</button>
                                                                    <div class="dropdown-divider"></div>
                                                                    <button type="button" class="dropdown-item" href="##" onclick="importSublink('stash')">一键导入 Stash</button>
                                                                </div>
                                                            </div>
                                                        {/if}
                                                        {if in_array('quantumult',$metron['index_sub'])}
                                                        <!-- Quantumult订阅 -->
                                                        <div class="btn-group mb-3 mr-3">
                                                            <button type="button" class="btn btn-pill btn-quantumult dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false"><i class="metron-quantumult text-white"></i>&nbsp;&nbsp;Quantumult 订阅&nbsp;&nbsp;</button>
                                                            <div class="dropdown-menu">
                                                                <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo["ssr"]}">复制 SSR 节点订阅</button>
                                                                <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo["quantumult_v2"]}">复制 V2ray 节点订阅</button>
                                                                <div class="dropdown-divider"></div>
                                                                <button type="button" class="dropdown-item" href="##" onclick="importSublink('quantumult')">一键导入 SSR 节点订阅</button>
                                                                <button type="button" class="dropdown-item" href="##" onclick="importSublink('quantumult_v2')">一键导入 V2Ray 节点订阅</button>
                                                            </div>
                                                        </div>
                                                        {/if}
                                                        {if in_array('quantumultx',$metron['index_sub'])}
                                                        <!-- QuantumultX订阅 -->
                                                        <div class="btn-group mb-3 mr-3">
                                                            <button type="button" class="btn btn-pill btn-quantumultx copy-text" data-clipboard-text="{$subInfo["quantumultx"]}"><i class="metron-quantumultx text-white"></i>&nbsp;&nbsp;复制 Quantumult X 订阅&nbsp;&nbsp;</button>
                                                        </div>
                                                        {/if}
                                                        {if in_array('v2ray',$metron['index_sub'])}
                                                        <!-- V2Ray订阅 -->
                                                        <div class="btn-group mb-3 mr-3">
                                                            <button type="button" class="btn btn-pill btn-v2ray copy-text" data-clipboard-text="{$subInfo["v2ray"]}"><i class="metron-v2rayng text-white"></i>&nbsp;&nbsp;复制 V2Ray 订阅&nbsp;&nbsp;</button>
                                                        </div>
                                                        {/if}
                                                        {if in_array('v2ray',$metron['index_sub'])}
                                                            <!-- V2Ray订阅 -->
                                                            <div class="btn-group mb-3 mr-3">
                                                                <button type="button" class="btn btn-pill btn-v2ray dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">智能通用订阅</button>
<div class="dropdown-menu">
    <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo['v2ray_vless']|escape:'html'}">复制智能订阅（推荐）</button>
    <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo['v2ray_vless']|escape:'html'}&amp;client=v2rayn">复制电脑 v2rayN 订阅</button>
    <a class="dropdown-item" href="v2rayng://install-sub?url={$subInfo['v2ray_vless']|cat:'&client=v2rayng'|escape:'url'}">导入安卓 v2rayNG</a>
    <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo['v2ray_vless']|escape:'html'}&amp;client=v2rayng">复制安卓 v2rayNG 订阅</button>
    <button type="button" class="dropdown-item" data-url="{$subInfo['v2ray_vless']|escape:'html'}&amp;client=shadowrocket" onclick="index.oneclickImport('shadowrocket',this.dataset.url)">导入 iOS Shadowrocket</button>
    <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo['v2ray_vless']|escape:'html'}&amp;client=shadowrocket">复制 Shadowrocket 订阅</button>
    <div class="dropdown-divider"></div>
    <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo['v2ray_vless']|escape:'html'}&amp;client=fancyss">复制 梅林 Fancyss Full 订阅</button>
    <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo['v2ray_vless']|escape:'html'}&amp;client=fancyss-lite">复制 梅林 Fancyss Lite 订阅</button>
    <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo['v2ray_vless']|escape:'html'}&amp;client=passwall">复制 OpenWrt PassWall 订阅</button>
    <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo['v2ray_vless']|escape:'html'}&amp;client=generic">复制兼容订阅（标准链接）</button>
</div>
                                                            </div>
                                                        {/if}
                                                        {if in_array('surfboard',$metron['index_sub'])}
                                                        <!-- Surfboard订阅 -->
                                                        <div class="btn-group mb-3 mr-3">
                                                            <button type="button" class="btn btn-pill btn-surfboard copy-text" data-clipboard-text="{$subInfo["surfboard"]}"><i class="metron-surfboard text-white"></i>&nbsp;&nbsp;复制 Surfboard 订阅&nbsp;&nbsp;</button>
                                                        </div>
                                                        {/if}
                                                        {if in_array('kitsunebi',$metron['index_sub'])}
                                                        <!-- Kitsunebi订阅 -->
                                                        <div class="btn-group mb-3 mr-3">
                                                            <button type="button" class="btn btn-pill btn-kitsunebi copy-text" data-clipboard-text="{$subInfo["kitsunebi"]}"><i class="metron-kitsunebi text-white"></i>&nbsp;&nbsp;复制 Kitsunebi 订阅&nbsp;&nbsp;</button>
                                                        </div>
                                                        {/if}
                                                        <!-- Fancyss subscription -->
                                                        <div class="btn-group mb-3 mr-3">
                                                            <button type="button" class="btn btn-pill btn-primary copy-text" data-clipboard-text="{$subInfo["fancyss"]}">复制 Fancyss 订阅</button>
                                                        </div>

<div class="btn-group mb-3 mr-3">
    <button type="button" class="btn btn-pill btn-primary dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">NaiveProxy</button>
    <div class="dropdown-menu">
        <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo['naive_meta']|escape:'html'}">复制 Mihomo · 仅 Naive</button>
        <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo['naive']|escape:'html'}">复制 sing-box · 仅 Naive</button>
        <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo['naive_all_meta']|escape:'html'}">复制 Mihomo · 混合</button>
        <button type="button" class="dropdown-item copy-text" data-clipboard-text="{$subInfo['naive_all']|escape:'html'}">复制 sing-box · 混合</button>
    </div>
</div>
