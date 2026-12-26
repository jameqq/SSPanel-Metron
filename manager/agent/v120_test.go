package main

import (
	"crypto/ed25519"
	"crypto/rand"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"testing"
	"time"
)

func TestBidirectional(t *testing.T) {
	a := testAgent(t)
	pub, key, _ := ed25519.GenerateKey(rand.Reader)
	a.Server = pub
	_, a.Private, _ = ed25519.GenerateKey(rand.Reader)
	a.ID = 2
	srv := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		var q struct {
			Seq, Confirmed int64
			Issue          string
			FP             string `json:"panel_fp"`
		}
		json.NewDecoder(r.Body).Decode(&q)
		if q.FP != checksum(pub) || q.Seq == 2 && (q.Confirmed != 0 || q.Issue != "signature") || q.Seq == 3 && q.Confirmed != 2 {
			t.Errorf("ack %v", q)
		}
		payload, _ := json.Marshal(map[string]any{"id": 2, "seq": q.Seq, "expires": time.Now().Unix() + 90})
		sig := ed25519.Sign(key, append([]byte("reply1\n"), payload...))
		if q.Seq == 1 {
			sig[0] ^= 1
		}
		json.NewEncoder(w).Encode(map[string]string{"data": base64.StdEncoding.EncodeToString(payload), "sig": hex.EncodeToString(sig)})
	}))
	defer srv.Close()
	a.Panel = srv.URL
	a.client = srv.Client()
	for n := 0; n < 3; n++ {
		_, e := a.call(map[string]any{})
		if (e != nil) != (n == 0) {
			t.Fatalf("step %d %v", n, e)
		}
	}
}
