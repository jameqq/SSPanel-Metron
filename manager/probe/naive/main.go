// Probe one fixed HTTPS target through each Naive HTTP/2 CONNECT tunnel.
package main

import (
	"bufio"
	"context"
	"crypto/tls"
	"encoding/base64"
	"encoding/binary"
	"encoding/json"
	"io"
	"net"
	"net/http"
	"net/url"
	"os"
	"strconv"
	"time"
)

type proxy struct {
	Server, SNI, Username, Password string
	Port                            uint16
}

// Naive frames the first eight writes in each direction.
func send(dst *io.PipeWriter, src net.Conn) {
	defer dst.Close()
	b := make([]byte, 16387)
	for i := 0; i < 8; i++ {
		n, err := src.Read(b[3:])
		if n > 0 {
			binary.BigEndian.PutUint16(b, uint16(n))
			if _, werr := dst.Write(b[:n+3]); werr != nil {
				return
			}
		}
		if err != nil {
			return
		}
	}
	io.Copy(dst, src)
}
func receive(dst net.Conn, src io.Reader) {
	defer dst.Close()
	var h [3]byte
	for i := 0; i < 8; i++ {
		if _, err := io.ReadFull(src, h[:]); err != nil {
			return
		}
		if _, err := io.CopyN(dst, src, int64(binary.BigEndian.Uint16(h[:]))); err != nil {
			return
		}
		if _, err := io.CopyN(io.Discard, src, int64(h[2])); err != nil {
			return
		}
	}
	io.Copy(dst, src)
}
func check(p proxy, host string) bool {
	if p.Server == "" || p.Port == 0 || p.SNI == "" || p.Username == "" || p.Password == "" {
		return false
	}
	ctx, cancel := context.WithTimeout(context.Background(), 2800*time.Millisecond)
	defer cancel()
	tr := &http.Transport{ForceAttemptHTTP2: true, TLSClientConfig: &tls.Config{ServerName: p.SNI, MinVersion: tls.VersionTLS12}}
	defer tr.CloseIdleConnections()
	rd, wr := io.Pipe()
	defer wr.Close()
	req := &http.Request{Method: "CONNECT", URL: &url.URL{Scheme: "https", Host: net.JoinHostPort(p.Server, strconv.Itoa(int(p.Port)))}, Host: host + ":443", Header: make(http.Header), Body: rd, ContentLength: -1}
	req.Header.Set("Padding", "AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA")
	req.Header.Set("Proxy-Authorization", "Basic "+base64.StdEncoding.EncodeToString([]byte(p.Username+":"+p.Password)))
	response, err := tr.RoundTrip(req.WithContext(ctx))
	if err != nil {
		return false
	}
	defer response.Body.Close()
	if response.ProtoMajor != 2 || response.StatusCode != 200 || response.Header.Get("Padding") == "" {
		return false
	}
	a, b := net.Pipe()
	defer a.Close()
	defer b.Close()
	deadline, _ := ctx.Deadline()
	a.SetDeadline(deadline)
	go send(wr, b)
	go receive(b, response.Body)
	inner := tls.Client(a, &tls.Config{ServerName: host, MinVersion: tls.VersionTLS12})
	if _, err = io.WriteString(inner, "GET /generate_204 HTTP/1.1\r\nHost: "+host+"\r\nConnection: close\r\n\r\n"); err != nil {
		return false
	}
	reply, err := http.ReadResponse(bufio.NewReader(inner), nil)
	if err != nil {
		return false
	}
	defer reply.Body.Close()
	return reply.StatusCode == 204
}
func main() {
	var list []proxy
	if json.NewDecoder(io.LimitReader(os.Stdin, 1<<20)).Decode(&list) != nil || len(list) == 0 || len(list) > 32 {
		os.Exit(1)
	}
	done := make(chan bool, len(list))
	for _, p := range list {
		go func(p proxy) { done <- (check(p, "cp.cloudflare.com") || check(p, "www.gstatic.com")) }(p)
	}
	for range list {
		if !<-done {
			os.Exit(1)
		}
	}
}
