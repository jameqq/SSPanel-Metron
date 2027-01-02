package main

import (
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

func TestQueueRisk(t *testing.T) {
	now := time.Now()
	i := Instance{Queue: t.TempDir(), Nodes: []int{712}}
	p := filepath.Join(i.Queue, strings.Repeat("a", 64)+"-712")
	if err := os.Mkdir(p, 0700); err != nil {
		t.Fatal(err)
	}
	f := filepath.Join(p, "1.json")
	if err := os.WriteFile(f, []byte("{}"), 0600); err != nil {
		t.Fatal(err)
	}
	if got := queueRisk(i, now); got != "" {
		t.Fatal(got)
	}
	if got := queueRisk(i, now.Add(3*time.Minute)); got != "queue_stale" {
		t.Fatal(got)
	}
	if err := os.Rename(f, f+".bad"); err != nil {
		t.Fatal(err)
	}
	if got := queueRisk(i, now); got != "queue_isolated" {
		t.Fatal(got)
	}
	i.Nodes = []int{71}
	if got := queueRisk(i, now); got != "" {
		t.Fatal(got)
	}
}
