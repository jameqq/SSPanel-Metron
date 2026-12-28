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
	ids, safe := nodes(f, "https://panel.invalid")
	if !safe || len(ids) != 1 || ids[0] != 990 {
		t.Fatal("NaiveProxy node missing")
	}
	if _, safe = nodes(f, "https://else.invalid"); safe {
		t.Fatal("wrong panel")
	}
}
