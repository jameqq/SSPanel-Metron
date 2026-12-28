package main

import (
	"crypto/ed25519"
	"crypto/rand"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func testAgent(t *testing.T) *agent {
	home = t.TempDir()
	_, k, _ := ed25519.GenerateKey(rand.Reader)
	return &agent{identity: identity{Private: k, ID: 7}}
}
func TestShellBackup(t *testing.T) {
	a := testAgent(t)
	root := t.TempDir()
	i := Instance{Kind: "shell", Ref: "shell:XrayR.service", Config: root + "/config.yml", Binary: home + "/XrayR", Unit: "XrayR.service"}
	os.WriteFile(i.Config, []byte("test-secret"), 0600)
	os.WriteFile(i.Binary, []byte("before"), 0755)
	os.Mkdir(root+"/.traffic", 0700)
	q := root + "/.traffic/queue"
	os.WriteFile(q, []byte("old"), 0600)
	if e := a.backup(i, 3); e != nil {
		t.Fatal(e)
	}
	if strings.Contains(content(folder(3)+"/snapshot"), "test-secret") {
		t.Fatal("plaintext")
	}
	os.WriteFile(q, []byte("new"), 0600)
	os.WriteFile(i.Config, []byte("other"), 0600)
	saved := run
	defer func() { run = saved }()
	run = func(s string, args ...string) (string, error) {
		if s != "systemctl" || args[0] != "restart" {
			t.Fatal(s)
		}
		return "", nil
	}
	bin, _, err := stage(filepath.Dir(i.Binary), strings.NewReader("after"), maxBinary, 0755)
	if err != nil {
		t.Fatal(err)
	}
	if apply(i, bin, "") != nil || a.restore(i, 3, true) != nil || content(i.Config) != "test-secret" || content(i.Binary) != "before" || content(q) != "new" {
		t.Fatal("restore")
	}
	os.WriteFile(folder(3)+"/XrayR", []byte("tampered"), 0600)
	j := journal{Task: Job{ID: 3}, Old: i}
	a.undo(&j)
	if j.Last.State != "rollback_failed" {
		t.Fatal("unsafe revert")
	}
}
func TestComposeTarget(t *testing.T) {
	raw := "services:\n  a:\n    image: a:old\n  b:\n    image: 'b:old' # note\n    restart: always\n    network_mode: host\n    volumes: [./config:/etc/XrayR]\n    environment: [K=test]\n"
	x, e := replaceImage([]byte(raw), "b", "b:old", "b:new@sha256:abc")
	if e != nil || string(x) != strings.Replace(raw, "'b:old'", "b:new@sha256:abc", 1) {
		t.Fatal("compose drift")
	}
	if _, e := replaceImage([]byte(raw), "a", "other", "bad"); e == nil {
		t.Fatal("mismatch")
	}
}
func TestMultiInstance(t *testing.T) {
	root := t.TempDir()
	for _, n := range []string{"one", "two"} {
		d := filepath.Join(root, n)
		os.Mkdir(d, 0700)
		os.WriteFile(d+"/XrayR", []byte("synthetic"), 0755)
		os.WriteFile(d+"/config.yml", []byte("Nodes:\n - PanelType: SSpanel\n   ApiConfig: {ApiHost: 'https://site.invalid', NodeID: 41, ApiKey: private_demo}\n - PanelType: SSpanel\n   ApiConfig: {ApiHost: 'https://site.invalid', NodeID: 45}\n"), 0600)
	}
	saved := run
	defer func() { run = saved }()
	run = func(s string, args ...string) (string, error) {
		if s == "docker" {
			return "", nil
		}
		if args[0] == "list-units" {
			return "XrayR-one.service loaded active\nXrayR-two.service loaded active", nil
		}
		if args[0] == "show" {
			d := root + "/one"
			if strings.Contains(args[3], "two") {
				d = root + "/two"
			}
			return "argv[]=" + d + "/XrayR -c " + d + "/config.yml ;", nil
		}
		return "XrayR 9.12.20", nil
	}
	rows := discover("https://site.invalid")
	if len(rows) != 2 || !rows[1].Safe || !same(rows[0].Nodes, []int{41, 45}) {
		t.Fatal("parse")
	}
	if discover("https://other.invalid")[0].Safe {
		t.Fatal("other tenant")
	}
	b, _ := json.Marshal(inventory(rows))
	if strings.Contains(string(b), "private_demo") || strings.Contains(string(b), root) {
		t.Fatal("exposed")
	}
}
func TestOfflineAndForged(t *testing.T) {
	a := testAgent(t)
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) { w.Write([]byte("{}")) }))
	a.Panel = srv.URL
	a.client = srv.Client()
	a.Server = make([]byte, 32)
	if _, e := a.call(map[string]any{}); e == nil {
		t.Fatal("fake signature")
	}
	srv.Close()
	record("journal", journal{Task: Job{ID: 1}, Last: result{Job: 1, State: "ok"}})
	if _, e := a.cycle(); e == nil || !strings.Contains(content(home+"/journal"), "ok") {
		t.Fatal("lost job")
	}
	if allowed("https://evil.invalid/bin", []string{"https://github.com/org/repo/"}) {
		t.Fatal("source")
	}
}
