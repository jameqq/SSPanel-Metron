package main

import (
	"crypto/ed25519"
	"crypto/rand"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"testing"
	"time"
)

func TestAgentSwitchNeedsSignedAck(t *testing.T) {
	a := testAgent(t)
	pub, key, _ := ed25519.GenerateKey(rand.Reader)
	a.Server = pub
	j := journal{Task: Job{ID: 99, Action: "agent_update"}, Last: result{Job: 99, State: "running", Detail: "agent_switch"}}
	j.Task.Release.Version = version
	j.Task.Release.Digest = ownDigest()
	if e := record("journal", j); e != nil {
		t.Fatal(e)
	}
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		var p struct {
			Seq    int64
			Report result
		}
		json.NewDecoder(r.Body).Decode(&p)
		if p.Seq == 1 {
			http.Error(w, "offline", 503)
			return
		}
		if p.Seq == 2 && (p.Report.State != "running" || p.Report.Detail != "agent_ack") {
			t.Error("premature success")
		}
		if p.Seq == 3 {
			var id int64
			if readJSON(filepath.Join(home, "agent-confirmed"), &id) != nil || id != 99 || p.Report.State != "ok" {
				t.Error("missing watchdog confirmation")
			}
			http.Error(w, "offline", 503)
			return
		}
		raw, _ := json.Marshal(reply{ID: 7, Seq: p.Seq, Expires: time.Now().Unix() + 90})
		json.NewEncoder(w).Encode(map[string]string{"data": base64.StdEncoding.EncodeToString(raw), "sig": hex.EncodeToString(ed25519.Sign(key, append([]byte("reply1\n"), raw...)))})
	}))
	defer srv.Close()
	a.Panel = srv.URL
	a.client = srv.Client()
	if _, e := a.cycle(); e == nil {
		t.Fatal("offline")
	}
	var onDisk journal
	if readJSON(filepath.Join(home, "journal"), &onDisk) != nil || onDisk.Last.Detail != "agent_switch" {
		t.Fatal("lost rollback marker")
	}
	if _, e := os.Stat(filepath.Join(home, "agent-confirmed")); !os.IsNotExist(e) {
		t.Fatal("premature confirmation")
	}
	if _, e := a.cycle(); e == nil || a.Seq != 3 {
		t.Fatal("expected lost final report")
	}
}
