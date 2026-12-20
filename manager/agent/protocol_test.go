package main

import (
	"crypto/ed25519"
	"crypto/rand"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"os"
	"strings"
	"testing"
	"time"
)

func TestRegistrationAndReplay(t *testing.T) {
	a := testAgent(t)
	server, key, _ := ed25519.GenerateKey(rand.Reader)
	saved := run
	defer func() { run = saved }()
	run = func(name string, args ...string) (string, error) { return "", nil }
	var cached []byte
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		raw, _ := io.ReadAll(r.Body)
		sig, _ := hex.DecodeString(r.Header.Get("X-Agent-Signature"))
		if !ed25519.Verify(a.Private.Public().(ed25519.PublicKey), append([]byte("bm1\n"), raw...), sig) {
			t.Error("signature")
		}
		var req struct {
			ID, Seq int64
			Code    string
		}
		json.Unmarshal(raw, &req)
		if req.Seq == 1 && len(req.Code) != 48 {
			t.Error("binding")
		}
		if req.Seq > 1 && req.Code != "" {
			t.Error("one time token repeated")
		}
		payload, _ := json.Marshal(map[string]any{"id": req.ID, "seq": req.Seq, "expires": time.Now().Unix() + 90})
		if req.Seq <= 2 {
			cached, _ = json.Marshal(map[string]string{"data": base64.StdEncoding.EncodeToString(payload), "sig": hex.EncodeToString(ed25519.Sign(key, append([]byte("reply1\n"), payload...)))})
		}
		w.Write(cached)
	}))
	defer srv.Close()
	a.client = srv.Client()
	if a.enroll(srv.URL, "7."+strings.Repeat("a", 48)+"."+hex.EncodeToString(server)) != nil {
		t.Fatal("enroll")
	}
	if _, e := a.cycle(); e != nil {
		t.Fatal(e)
	}
	if _, e := a.cycle(); e == nil {
		t.Fatal("replayed task reply")
	}
}
func TestDockerRecreateFailure(t *testing.T) {
	a := testAgent(t)
	root := t.TempDir()
	i := Instance{Kind: "docker", Ref: "docker:demo", Image: "example:old", ImageID: "sha256:test", Compose: root + "/compose.yml", Config: root + "/config.yml", Service: "xrayr", Project: "demo"}
	os.WriteFile(i.Config, []byte("demo"), 0600)
	os.WriteFile(i.Compose, []byte("services:\n  xrayr:\n    image: example:old\n    network_mode: host\n  sidecar:\n    image: demo:keep\n"), 0600)
	calls := 0
	saved := run
	defer func() { run = saved }()
	run = func(s string, args ...string) (string, error) {
		if s != "docker" {
			t.Fatal("unexpected command")
		}
		if args[0] == "image" {
			return i.ImageID, nil
		}
		if args[0] != "compose" || args[len(args)-1] != "xrayr" || !strings.Contains(strings.Join(args, " "), "--no-deps") {
			t.Fatal("unsafe target")
		}
		calls++
		if calls == 1 {
			return "", errSafe
		}
		return "", nil
	}
	if a.backup(i, 1) != nil {
		t.Fatal("backup")
	}
	if apply(i, nil, "example:broken") == nil {
		t.Fatal("expected failure")
	}
	if a.restore(i, 1, false) != nil || calls != 2 || !strings.Contains(content(i.Compose), "metron-backup:job-1") || !strings.Contains(content(i.Compose), "demo:keep") {
		t.Fatal("restore")
	}
}
func TestNoArbitraryJob(t *testing.T) {
	a := testAgent(t)
	j := journal{Task: Job{ID: 1, Action: "command"}, Last: result{State: "failed"}}
	a.perform(&j)
	if _, e := os.Stat(folder(1)); !os.IsNotExist(e) || j.Last.State != "failed" {
		t.Fatal("arbitrary action")
	}
}
