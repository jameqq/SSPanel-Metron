# NaiveProxy 运维探针

在面板所在的 Linux 主机进入本目录，使用 go.mod 指定的 Go 版本构建。升级前备份旧探针、面板和 systemd 服务文件。

```sh
install -d -m 0700 -o www -g www /www/wwwroot/SSPanel-Metron/storage/manager/naive
install -m 0644 ../metron-probe@.service /etc/systemd/system/metron-probe@.service
systemctl daemon-reload
work=$(mktemp -d)
CGO_ENABLED=0 go build -trimpath -ldflags '-s -w' -mod=readonly -o "$work/naive" .
install -m 0755 "$work/naive" /opt/metron-probe/naive
rm "$work/naive"
rmdir "$work"
```

使用现有的 metron-probe.socket 服务。manager/probe/check.php 从面板生成测试账号的配置，通过标准输入传递给探针。每次最多检查 32 个节点。每个节点按配置通过 HTTP/2 或 HTTP/3 CONNECT 建立隧道，双协议会检查两条线路，分别验证代理和测试目标的 TLS 证书。任一节点无法获得 HTTPS 204，探针退出码为 1。不会降级为 TCP 探测。

面板节点类型为 19。示例地址为 `naive.example.org;port=8443|sni=naive.example.org`，后端设置 `NodeType: NaiveProxy`。用户中心提供单协议和混合订阅，普通订阅默认不下发此类节点。XrayRP 9.12.29 起在地址末尾追加 |transport=dual 启用同端口 TCP 和 UDP，h3 仅使用 UDP，h2 为默认值。旧版后端升级完成前请保留 h2。使用支持 Naive 出站的 sing-box 或 Mihomo。代理和用户凭证均不得写入日志。

Agent 1.2.2 自动模式在升级前后请求面板验证。手动探针模式仍按其原配置运行。用已授权测试账号执行 php manager/probe/check.php --check 节点ID 可独立复测，使用运行面板的用户且需允许 proc_open。测试有少量正常计费流量。实例管理显示最近一次探针结果，未定时产生额外代理流量。TG 运维通知按线路去重。进程累计值为上下行有效字节之和，重启归零，不参与扣费。

回滚时先将传输模式切回 h2，确认订阅和 TCP 可用后再恢复原二进制、探针、面板文件及服务单元，执行 systemctl daemon-reload。无需回退用户流量或数据库。
