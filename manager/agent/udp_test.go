package main

import "testing"

func TestUDPCounters(t *testing.T) {
	d := map[string]any{}
	udpCounters(d, "Udp: RcvbufErrors InErrors\nUdp: 12\n")
	if len(d) != 0 {
		t.Fatal(d)
	}
	udpCounters(d, "Tcp: unrelated\nUdp: RcvbufErrors InErrors\nUdp: 2 15\n")
	if d["udp_in_errors"] != int64(15) || d["udp_rcvbuf_errors"] != int64(2) {
		t.Fatal(d)
	}
}
