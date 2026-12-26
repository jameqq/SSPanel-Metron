package main

import (
	"context"
	"encoding/json"
	xnet "github.com/xtls/xray-core/common/net"
	"github.com/xtls/xray-core/core"
	_ "github.com/xtls/xray-core/main/distro/all"
	"io"
	"net"
	"net/http"
	"os"
	"time"
)

func check(raw []byte) bool {
	v, err := core.StartInstance("json", raw)
	if err != nil {
		return false
	}
	defer v.Close()
	for _, host := range []string{"cp.cloudflare.com", "www.gstatic.com"} {
		if checkTarget(v, host) {
			return true
		}
	}
	return false
}

func checkTarget(v *core.Instance, host string) bool {
	t := &http.Transport{DisableKeepAlives: true, DialContext: func(ctx context.Context, network, addr string) (net.Conn, error) {
		return core.Dial(ctx, v, xnet.TCPDestination(xnet.DomainAddress(host), 443))
	}}
	c := http.Client{Transport: t, Timeout: 3 * time.Second, CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse }}
	res, err := c.Get("https://" + host + "/generate_204")
	if err != nil {
		return false
	}
	res.Body.Close()
	return res.StatusCode == 204
}

// One isolated outbound per idle XHTTP node. No inbound or direct fallback.
func main() {
	var configs []json.RawMessage
	if json.NewDecoder(io.LimitReader(os.Stdin, 2<<20)).Decode(&configs) != nil || len(configs) == 0 || len(configs) > 32 {
		os.Exit(1)
	}
	done := make(chan bool, len(configs))
	for _, cfg := range configs {
		go func(c json.RawMessage) { done <- check(c) }(cfg)
	}
	for range configs {
		if !<-done {
			os.Exit(1)
		}
	}
}
