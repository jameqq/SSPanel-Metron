# 订阅参数规范 v3

适用 SSPanel-Metron 与 XrayRP 9.12.33。调整参数时先更新样例和断言，再改生成器。旧地址、用户权限、流量计费和数据库结构保持不变。

## 输入与归一化

节点类型由面板 sort 决定。VLESS 使用 `地址;端口;0;传输;TLS;参数`，其他示例使用 `地址;参数`。参数之间用竖线分隔，键值在第一个等号处分开。值里可以包含等号。不要在值中直接写分号或竖线。URI 输出时由程序对每个值编码一次，面板填写原始值。示例域名仅供演示。

```text
edge.invalid;443;0;xhttp;tls;enable_vless=1|sni=cert.invalid|host=cdn.invalid|path=/a?x=1|mode=packet-up|extra={"noGRPCHeader":true,"xPaddingBytes":"100-900"}
origin.invalid;port=443|sni=cert.invalid|relayserver=edge.invalid|outside_port=8443|mport=8443,10000-10100|hop_interval=15
```

| 字段 | 规范 |
| --- | --- |
| type、address、port | 内部类型使用小写。中转优先使用 relayserver 和 outside_port。公网端口为 1 至 65535，VLESS 旧格式中 0 或空端口按 443 解析。IPv6 用原始地址，URI 由生成器补方括号。 |
| net、path、host | raw 归为 tcp，splithttp 归为 xhttp。XHTTP 路径缺省为 /。host 是传输层 HTTP Host。gRPC 使用 serviceName。 |
| tls、security、sni | REALITY 启用 TLS。sni 是握手服务器名，有中转时请显式填写证书域名。VLESS 缺省优先取 host，再取连接地址。Trojan 优先取 sni、host、原地址。HY2、TUIC 和 AnyTLS 缺省取原地址。 |
| insecure、verify_cert | 默认校验证书。用 true 或 false，避免同时设置这两个相反选项。归一化时显式 insecure 优先。不可通过自动关闭校验解决握手失败。 |
| alpn、fp、ech | ALPN 用逗号分隔，去空格并按原顺序去重。fp 别名 fingerprint，缺省 chrome，只在支持该选项的格式中使用。ECH 可用配置内容或查询指令。域名加解析器地址的写法如 query.invalid+https://dns.invalid/query，Meta 与 sing-box 映射查询名，客户端使用自身解析设置。 |

## 协议差异

- **VLESS / REALITY** 使用 publicKey、shortId（兼容 pbk、sid）。shortId 是不超过 16 位的偶数位十六进制字符串，保留前导零。ClashMeta 的 reality-opts 默认启用 support-x25519mlkem768。24 小时内明确上报 false 才省略，缺报或过期恢复默认。没有自身记录时，仅同 REALITY 公钥的父节点可提供该开关。普通 TLS 和通用分享 URI 不附加这个 Meta 开关。
- **VLESS Encryption** 单独配置 encryption。关闭时 URI 使用 none，Meta 省略该字段。启用时只填写客户端参数，格式为 mlkem768x25519plus、模式（native、xorpub、random）、0rtt 或 1rtt、可选填充段和无填充 Base64URL 公钥，以点连接。不要把服务端 VlessDecryption 填进订阅。后端明确未启用 Vision 时，生成器按有效状态省略 flow。
- **XHTTP** 可用 auto、packet-up、stream-up、stream-one。extra 为客户端 JSON 对象。noGRPCHeader 优先于 no_grpc_header。Meta 映射 xPaddingBytes、scMaxEachPostBytes、scMinPostsIntervalMs 和 xmux 至 xhttp-opts 对应字段。maxConcurrency 和 maxConnections 不可同时启用。downloadSettings 支持下载地址、端口、XHTTP 路径、Host、请求头及 TLS 的服务器名、ALPN、指纹。stream-one 不使用独立下载通道。URI 保留 extra，noSSEHeader 等未映射字段不能假设 Meta 会生效。禁止在 extra 中放置服务端密钥或口令。
- **Hysteria2** 默认 ALPN 为 h3。upmbps 和 downmbps 为非负整数 Mbps。obfs 为空或 plain 表示不混淆，salamander 需要 obfs_password。mport（别名 ports）允许单个端口和逗号分隔的闭区间。hop_interval 需已配置跳跃端口，单位秒，范围 5 至 86400。Meta 使用 ports 和 hop-interval，sing-box 使用 server_ports 和带 s 的 hop_interval 并移除单端口，URI 使用 mport，未附加通用间隔。先在入口实际配置 UDP 转发，订阅不会修改防火墙。
- **TUIC** 使用用户 UUID 与协议密码，拥塞控制为 bbr、cubic 或 new_reno，udp_relay_mode 为 native 或 quic。zero_rtt_handshake 默认关闭，ALPN 默认 h3。
- **AnyTLS、Trojan** 使用用户 UUID 作为协议密码。AnyTLS 默认 ALPN 为 h2、http/1.1。Trojan 中转入口可覆盖地址和端口。NaiveProxy 沿用独立凭证和 h2、h3、dual 入口。
- **旧版客户端** 保留 SS、SSR、SS2022、VMess、传统 Clash、Surge 和 Fancyss 既有入口与筛选规则。不可把 Meta 扩展直接套用到旧格式。

## 导出与兼容性

| 入口 | 验证范围 | 筛选 |
| --- | --- | --- |
| ?sub=5 | 按客户端生成的 Base64 混合列表，详见 v3 | VLESS、HY2、AnyTLS、TUIC，按用户权限下发 |
| ?list=shadowrocket | Shadowrocket URI 生成与解码 | 按权限下发 NaiveProxy，可追加 &naive=0 关闭。排除 Trojan。未做真机导入保证 |
| ?clashmeta=1 | Mihomo 1.19.36 样例解析 | 支持本规范中的 XHTTP 映射，保留 VLESS Encryption，排除 Trojan |
| ?singbox=1 | sing-box 1.14.12 样例解析 | 过滤 XHTTP 和启用 VLESS Encryption 的节点，禁止静默改成普通 TCP 或明文 |
| ?clashmeta=1&type=naive&naive=1 或 ?singbox=1&type=naive&naive=1 | NaiveProxy 专用 | 仅显式请求时下发，默认混合订阅不含 NaiveProxy |

矩阵描述本项目测试版本。用户代理不能证明实际内核具备某项能力。配置能解析也不能证明线路可连接。订阅按请求生成，响应要求 private、no-store，客户端需刷新订阅。编辑节点连接参数后清理本节点旧能力记录。

## 后端上报和巡检

沿用节点心跳接口。backend_version 标记版本。vless_profile 中 transport、vision、encrypted 描述运行设置，xhttp_mode、public_sha256 可选。摘要为算法、模式、无填充 Base64URL 公钥逐项用点连接后的 SHA-256，不包含 RTT、填充段、解密参数和用户身份。摘要只用于核对，不能替代握手。

管理员在节点列表打开「订阅健康检查」。巡检覆盖启用的 sort 14 至 19，使用虚拟用户。统计配置生成失败、目标格式过滤、等待本节点上报和后端不匹配。父节点的开关不替代子节点的完整上报。定时维护运行时约每 15 分钟检查一次。生成失败数或不匹配数变化，以及上次至少 10 个节点且本次数量下降超过 20% 时，进入已有管理员私聊告警队列。

## 回归与回退

在仓库根目录执行以下命令。第一条无需生产数据库，第二条还需要 Python 3、Mihomo 和 sing-box。也可在 PHP 机器上将第一条的输出保存为测试文件，在客户端机器上用 --fixtures 指定这个文件。禁止把真实订阅或登录信息放进测试文件。

```sh
php test/subscriptions.php fixtures
python3 test/check-clients.py --mihomo /path/to/mihomo --sing-box /path/to/sing-box
```

发布前比较授权测试账号各入口的协议计数、无权限节点过滤及响应缓存头。上线后分别复查页面、定时巡检和节点心跳。异常时恢复同一批备份的生成器、模型、控制器、模板、路由及安装脚本，复测相同账号。无需回退数据库。后端单独固定至先前已验证版本，保留原配置。

## v2 自动跳跃与能力上报

`origin.invalid;port=443|alpn=h3|port_hop_enable=1|mport=25000-25100|hop_interval=15`

仅限 Linux IPv4 直连，须提前预留并放行对应 UDP 范围，确保 nft 可用且有网络管理权限。规则冲突检查覆盖本机 UDP 监听和简单的 UDP 转发规则，复杂的地址集、云安全组和外部 NAT 需自行核对。Docker 要确认规则所在的网络命名空间能收到入口流量。默认不授予容器新权限。

自动模式需要 1–32 段互不重叠的端口，跳跃端口从 1024 起。仅当最近 10 分钟内对应节点的主端口、跳跃范围和就绪状态均匹配时才下发多端口。更改范围或失去确认后，刷新订阅恢复主端口。设为 0 关闭自动跳跃并只下发主端口。未填写开关的旧配置仍采用手工转发。规则就绪不保证公网 UDP 可达。

订阅响应头 X-Subscription-Spec 为 3。REALITY 目标探测只测试后端配置中的首个 SNI 及 TLS 1.3，跳过需要代理协议的目标。核对允许的域名、短 ID 摘要和目标证书有效期。探测结果只用于诊断，不改写订阅密钥。告警比较异常节点与原因的摘要，即使异常数不变也能检测变化。

## v3 智能通用订阅

现有 `?sub=5` 保持有效。先识别明确指定的 client，再匹配 User-Agent。响应包含 X-Subscription-Client、Vary: User-Agent 和 private/no-store。订阅地址含凭证，请勿在日志中记录完整 URL。客户端选择只控制输出格式，原来的账号、等级和节点权限保持生效。

| client | 输出 |
| --- | --- |
| v2rayn | 8.0.6 起的 8.x 使用标准 URI 和原生 HY2 混合列表。显式选择且无版本号时按增强模式处理。已识别的旧版本仍返回标准 URI。 |
| fancyss | 梅林 Full，标准 URI 和 NaiveProxy。识别到 Lite 标识时自动过滤 TUIC 和 NaiveProxy。 |
| fancyss-lite | 梅林精简版，仅 VLESS、HY2、AnyTLS。 |
| passwall | OpenWrt PassWall，标准 URI 和 NaiveProxy，需安装对应组件。 |
| v2rayn-uri | 电脑标准链接，供旧版本或无法处理原生记录的工具使用。 |
| v2rayng | 安卓标准 URI，过滤当前解析器未覆盖的 AnyTLS 与 TUIC。 |
| shadowrocket | 保留 HY2 优先的 iOS 排序，使用 Shadowrocket 生成入口。 |
| generic | 标准 URI，不混入原生记录。无法识别客户端时使用。 |

普通 HY2 URI 传递 mport，客户端可能忽略 upmbps 和 downmbps。桌面增强格式通过 ProtoExtraObj 传递 Ports、HopInterval、UpMbps、DownMbps 和 SalamanderPass。间隔只有在跳跃范围有效时才会传递。安卓及 iOS 不承诺写入标准分享链接未定义的参数。自动识别取决于客户端实际发送的请求头。

ClashMeta 使用独立的 `?clashmeta=1`。旧 `?clash=1` 请求若标明 Mihomo 或 Clash.Meta，也走 Meta 模板。ClashMeta 默认不包含 NaiveProxy。

`sub=5` 仅对 v2rayN 增强、Shadowrocket、Fancyss Full 和 PassWall 追加有权限的 NaiveProxy 节点。Shadowrocket 的两个入口使用 http2 和 http3 链接，启用 padding，其他客户端使用 naive+https 和 naive+quic。dual 同时返回两项。可追加 `&naive=0` 关闭。路由器使用自定义 UA 时可追加 `&client=fancyss`、`&client=fancyss-lite` 或 `&client=passwall`。HY2 使用标准链接并在启用跳跃时传递 mport 和 hop-interval，实际支持取决于插件版本。
