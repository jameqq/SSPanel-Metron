package main

import (
	"os"
	"path/filepath"
	"testing"
)

func TestNaiveDiscovery(t *testing.T) {
	f := filepath.Join(t.TempDir(), "config.yml")
	if err := os.WriteFile(f, []byte("Nodes:\n - PanelType: SSPanel\n   ApiConfig:\n     NodeType: NaiveProxy\n     NodeID: 990\n     ApiHost: https://panel.invalid\n"), 0600); err != nil {
		t.Fatal(err)
	}
	var i Instance
	ids, safe := i.readNodes(f, "https://panel.invalid")
	if !safe || len(ids) != 1 || ids[0] != 990 {
		t.Fatal("NaiveProxy node missing")
	}
	if _, safe = i.readNodes(f, "https://else.invalid"); safe {
		t.Fatal("wrong panel")
	}
}

func TestMasqueInventory(t *testing.T) {
	f := t.TempDir() + "/config.yml"
	if err := os.WriteFile(f, []byte("Nodes:\n - PanelType: SSPanel\n   ApiConfig: {NodeType: MASQUE, NodeID: 991, ApiHost: https://panel.invalid}\n - PanelType: SSPanel\n   ApiConfig: {NodeType: NaiveProxy, NodeID: 992, ApiHost: https://panel.invalid}\n"), 0600); err != nil {
		t.Fatal(err)
	}
	var i Instance
	ids, ok := i.readNodes(f, "https://panel.invalid")
	if !ok || len(ids) != 2 || i.MasqueNodes != 1 || i.NaiveNodes != 1 {
		t.Fatal("protocol inventory")
	}
	if _, ok = i.readNodes(f, "https://other.invalid"); ok || i.MasqueNodes != 0 || i.NaiveNodes != 0 {
		t.Fatal("foreign inventory")
	}
}
