package main

import "testing"

func TestSocketCounts(t *testing.T) {
	m := map[string]any{}
	socketCounts(m, "TCP: inuse 5 orphan 13\nUDP: inuse 3\nRAW: inuse 9\nTCP: inuse -5")
	socketCounts(m, "TCP6: inuse 4\nUDP6: inuse 0\nUDP: inuse bad")
	if m["tcp_sockets"] != int64(9) || m["udp_sockets"] != int64(3) || len(m) != 2 {
		t.Fatal(m)
	}
	if sampleRate(100, 40, 2) != 30 || sampleRate(5, 100, 10) != 0 || sampleRate(100, 10, 0) != 0 {
		t.Fatal("invalid rate after interface reset")
	}
}
