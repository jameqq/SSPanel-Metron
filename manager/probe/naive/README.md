# NaiveProxy 运维探针

在面板所在的 Linux 主机进入本目录，使用 Go 1.22 或更高版本构建。探针只使用 Go 标准库。

```sh
work=$(mktemp -d)
CGO_ENABLED=0 go build -trimpath -ldflags '-s -w' -o "$work/naive" main.go
install -m 0755 "$work/naive" /opt/metron-probe/naive
rm "$work/naive"
rmdir "$work"
```

使用现有的 metron-probe.socket 服务。manager/probe/check.php 从面板生成测试账号的配置，通过标准输入传递给探针。每次最多检查 32 个节点。通过 HTTP/2 CONNECT 建立隧道，分别验证代理和测试目标的 TLS 证书。任一节点无法获得 HTTPS 204，探针退出码为 1。不会降级为 TCP 探测。

面板节点类型为 19。示例地址为 `naive.example.org;port=8443|sni=naive.example.org`，后端设置 `NodeType: NaiveProxy`。用户中心提供单协议和混合订阅，普通订阅默认不下发此类节点。使用支持 Naive 出站的 sing-box 或 Mihomo。代理和用户凭证均不得写入日志。
