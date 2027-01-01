# 东京隔离测试 · XrayRP 9.13.0 / Agent 1.5.0

仅供测试。后端固定 sing-box v1.15.0-beta.8，构建时启用 with_quic。客户端也要有 masque-client 端点能力。没有新增数据库表，部署前确认节点类型 20 未被其他扩展占用。

1. 在测试面板创建 MASQUE 节点，示例为 `example.org;port=18443|sni=example.org|version=3`。替换为独立测试地址和有效证书域名。默认 3 使用 UDP，2 使用 TCP。HTTP/2 需要在启动测试进程前设置 `GODEBUG=http2xconnect=1`。单个节点仅启用一个版本。
2. 在独立的 XrayRP 配置中，用现有 SSPanel 连接参数和新节点 ID，设置 ApiConfig.NodeType 为 MASQUE。将 ControllerConfig.CertConfig 的 CertMode 设为 file，指定 CertDomain、CertFile 和 KeyFile。不要共享正式节点的监听端口、状态目录或密钥。默认隧道使用 10.85.0.1/16，MTU 1280，测试前检查地址冲突。限制测试环境出口，隔离内网和云元数据服务。
3. 为测试用户授权后，在用户首页 sing-box 菜单复制 MASQUE 专用订阅。查询参数为 `?singbox=1&type=masque&masque=1`。客户端配置只监听 127.0.0.1:2080。普通 sing-box 订阅不混入此节点。智能订阅 sub=5 识别支持原生记录的 v2rayN 时下发 v2rayn://masque/，可追加 &masque=0 排除。H2 和 H3 分别指定单一 ALPN。Shadowrocket 的密钥模式与这里的用户名密码认证不兼容，默认过滤。凭证从用户 UUID 独立派生，重置后需刷新订阅。用户列表变化可能导致该实例内其他连接重建。
4. 先检查服务日志，再验证 TCP 和 UDP 回显及流量上报。在线 IP 可能为隧道地址，不用于判断真实来源。Agent 只报告配置和服务状态。NaiveProxy 文件证书更新需要域名和密钥匹配，更新失败保留上一次证书。
5. 回滚时先停止测试实例并撤下类型 20 的测试节点，恢复原有配置、二进制和面板代码，刷新订阅。不要覆盖生产库或将测试包替换为正式更新源。
