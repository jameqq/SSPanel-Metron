package main

import (
	"bytes"
	"crypto/ed25519"
	"crypto/rand"
	"crypto/sha256"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"log"
	"math/big"
	"net/http"
	"net/url"
	"os"
	"path/filepath"
	"strconv"
	"strings"
	"syscall"
	"time"
)

const version = "1.5.1"

var home = "/var/lib/metron-agent"
var errSafe = errors.New("safety check failed")

type identity struct {
	Panel   string
	ID, Seq int64
	Server  []byte
	Private ed25519.PrivateKey
	Code    string
}
type policy struct {
	Writable bool
	Sources  []string
	Proxies  map[int]string
	Probe    string
}
type Job struct {
	ID, Restore int64
	Ref, Action string
	Nodes       []int
	Release     struct{ Kind, Arch, Version, Source, Digest string }
}
type result struct {
	Job    int64  `json:"job"`
	State  string `json:"state"`
	Detail string `json:"detail"`
	Backup bool   `json:"backup"`
	Auto   bool   `json:"auto,omitempty"`
	Since  int64  `json:"since"`
}
type reply struct {
	ID, Seq, Expires         int64
	Job                      *Job
	Healthy, Fast, Connected bool
	Checked                  int64
}
type agent struct {
	identity
	policy
	client    *http.Client
	confirmed int64
	issue     string
}

func save(path string, b []byte, perm os.FileMode) error {
	f, e := os.CreateTemp(filepath.Dir(path), ".bm-")
	if e != nil {
		return e
	}
	defer os.Remove(f.Name())
	if _, e = f.Write(b); e == nil {
		e = f.Chmod(perm)
	}
	if e == nil {
		e = f.Sync()
	}
	if ce := f.Close(); e == nil {
		e = ce
	}
	if e != nil {
		return e
	}
	return commitFile(f.Name(), path)
}
func commitFile(tmp, path string) error {
	if e := os.Rename(tmp, path); e != nil {
		return e
	}
	d, e := os.Open(filepath.Dir(path))
	if e != nil {
		return e
	}
	defer d.Close()
	return d.Sync()
}
func record(name string, v any) error {
	b, e := json.Marshal(v)
	if e != nil {
		return e
	}
	return save(filepath.Join(home, name), b, 0600)
}
func readJSON(path string, v any) error {
	b, e := os.ReadFile(path)
	if e != nil {
		return e
	}
	return json.Unmarshal(b, v)
}
func (a *agent) call(p map[string]any) (reply, error) {
	var out reply
	a.Seq++
	if e := record("identity", a.identity); e != nil {
		return out, e
	}
	p["id"] = a.ID
	p["time"] = time.Now().Unix()
	p["seq"] = a.Seq
	p["confirmed"] = a.confirmed
	p["panel_fp"] = checksum(a.Server)
	p["issue"] = a.issue
	raw, e := json.Marshal(p)
	if e != nil {
		return out, e
	}
	r, e := http.NewRequest("POST", a.Panel+"/api/agent/v1/exchange", bytes.NewReader(raw))
	if e != nil {
		return out, e
	}
	r.Header.Set("Content-Type", "application/octet-stream")
	r.Header.Set("X-Agent-Signature", hex.EncodeToString(ed25519.Sign(a.Private, append([]byte("bm1\n"), raw...))))
	a.issue = "network"
	res, e := a.client.Do(r)
	if e != nil {
		return out, e
	}
	defer res.Body.Close()
	a.issue = "http_" + strconv.Itoa(res.StatusCode)
	if res.StatusCode != 200 {
		return out, fmt.Errorf("HTTP %d", res.StatusCode)
	}
	a.issue = "response"
	var envelope struct{ Data, Sig string }
	if json.NewDecoder(io.LimitReader(res.Body, 65536)).Decode(&envelope) != nil {
		return out, errSafe
	}
	data, e := base64.StdEncoding.DecodeString(envelope.Data)
	if e != nil {
		return out, e
	}
	sig, e := hex.DecodeString(envelope.Sig)
	if e != nil || !ed25519.Verify(a.Server, append([]byte("reply1\n"), data...), sig) {
		a.issue = "signature"
		return reply{}, errSafe
	}
	if json.Unmarshal(data, &out) != nil || out.Seq != a.Seq || out.ID != a.ID || out.Expires < time.Now().Unix() {
		a.issue = "expired_or_sequence"
		return reply{}, errSafe
	}
	a.confirmed = a.Seq
	a.issue = ""
	return out, nil
}
func (a *agent) report(r result) (reply, error) { return a.call(map[string]any{"report": r}) }
func (a *agent) enroll(panel, code string) error {
	u, e := url.Parse(panel)
	parts := strings.Split(code, ".")
	if e != nil || u.Scheme != "https" || u.Host == "" || u.User != nil || u.Path != "" || u.RawQuery != "" || u.Fragment != "" || len(parts) != 3 || len(parts[1]) != 48 {
		return errSafe
	}
	if _, e = os.Stat(filepath.Join(home, "identity")); !os.IsNotExist(e) {
		return errors.New("already bound")
	}
	a.Panel = panel
	a.ID, e = strconv.ParseInt(parts[0], 10, 64)
	if e != nil {
		return e
	}
	a.Server, e = hex.DecodeString(parts[2])
	if e != nil || len(a.Server) != 32 {
		return errSafe
	}
	_, a.Private, e = ed25519.GenerateKey(rand.Reader)
	if e != nil {
		return e
	}
	a.Code = parts[1]
	return a.register()
}
func (a *agent) register() error {
	_, e := a.call(map[string]any{"code": a.Code, "pub": hex.EncodeToString(a.Private.Public().(ed25519.PublicKey))})
	if e != nil {
		return e
	}
	a.Code = ""
	return record("identity", a.identity)
}

type journal struct {
	Task    Job
	Last    result
	Changed bool
	PID     int
	Started int64
	Old     Instance
}

func (a *agent) cycle() (bool, error) {
	var j journal
	if e := readJSON(filepath.Join(home, "journal"), &j); e != nil && !os.IsNotExist(e) {
		return false, e
	}
	if j.Task.ID > 0 {
		if j.Task.Action == "agent_update" && j.Last.State == "running" && j.Last.Detail == "agent_switch" {
			j.Last.State = "failed"
			j.Last.Detail = "agent_rollback"
			if version == j.Task.Release.Version && ownDigest() == j.Task.Release.Digest {
				// Confirm the return path before publishing a terminal result.
				if _, e := a.report(result{Job: j.Task.ID, State: "running", Detail: "agent_ack"}); e != nil {
					return false, e
				}
				if e := record("agent-confirmed", j.Task.ID); e != nil {
					return false, e
				}
				j.Last.State = "ok"
				j.Last.Detail = "agent_ready"
			}
			// Keep agent_switch on disk until the signed panel acknowledgement.
			// The previous binary's watchdog also depends on this state.
		}
		if j.Last.State == "running" {
			j.Last.State = "failed"
			j.Last.Detail = "interrupted"
			if j.PID > 0 && j.Started > 0 {
				pattern := fmt.Sprintf("Killed process %d \\(metron-agent\\)", j.PID)
				lines, e := run("journalctl", "-k", "-b", "--no-pager", "-o", "cat", "--since=@"+strconv.FormatInt(j.Started, 10), "--grep="+pattern, "-n", "1")
				if e == nil && strings.Contains(lines, fmt.Sprintf("Killed process %d (metron-agent)", j.PID)) {
					j.Last.Detail = "out_of_memory"
				}
			}
			if j.Changed {
				a.undo(&j)
			}
			if e := record("journal", j); e != nil {
				return false, e
			}
		}
		if _, e := a.report(j.Last); e != nil {
			return false, e
		}
		if e := record("last", j.Last.Job); e != nil {
			return false, e
		}
		if e := record("journal", journal{}); e != nil {
			return false, e
		}
	}
	list := discover(a.Panel)
	var last int64
	if e := readJSON(filepath.Join(home, "last"), &last); e != nil && !os.IsNotExist(e) {
		return false, e
	}
	info := metrics()
	masque, naive, stopped := 0, 0, 0
	for _, instance := range list {
		if !instance.Safe {
			continue
		}
		masque += instance.MasqueNodes
		naive += instance.NaiveNodes
		if !instance.Running {
			stopped += instance.MasqueNodes + instance.NaiveNodes
		}
	}
	info["masque_nodes"], info["naive_nodes"], info["tunnel_stopped"] = masque, naive, stopped
	out, e := a.call(map[string]any{"writable": a.Writable, "instances": inventory(list), "info": info, "completed": last})
	if e != nil || out.Job == nil {
		return out.Fast, e
	}
	if !a.Writable || out.Job.ID <= last {
		return false, errSafe
	}
	j = journal{PID: os.Getpid(), Started: time.Now().Unix(), Task: *out.Job, Last: result{Job: out.Job.ID, State: "running", Detail: "accepted"}}
	if e := record("journal", j); e != nil {
		return false, e
	}
	if _, e := a.report(j.Last); e != nil {
		return false, e
	}
	j.Last.State = "failed"
	j.Last.Detail = "inventory"
	for _, i := range list {
		if i.Ref == j.Task.Ref && same(i.Nodes, j.Task.Nodes) && len(i.Nodes) > 0 && i.Safe {
			if j.Task.Action == "agent_update" {
				return a.updateAgent(&j)
			}
			j.Old = i
			a.perform(&j)
			break
		}
	}
	if e := record("journal", j); e != nil {
		return false, e
	}
	return true, nil
}
func same(a, b []int) bool { return fmt.Sprint(a) == fmt.Sprint(b) }
func main() {
	if len(os.Args) == 3 && os.Args[1] == "restore-agent" {
		if restoreAgent(os.Args[2]) != nil {
			log.Fatal("restore failed")
		}
		return
	}
	if len(os.Args) == 2 && os.Args[1] == "version" {
		fmt.Println(version)
		return
	}
	if len(os.Args) == 2 && os.Args[1] == "status" {
		var j journal
		if e := readJSON(filepath.Join(home, "journal"), &j); e != nil && !os.IsNotExist(e) {
			log.Fatal("invalid task journal")
		}
		fmt.Printf("version=%s task=%d state=%s detail=%s\n", version, j.Task.ID, j.Last.State, j.Last.Detail)
		return
	}
	syscall.Umask(0077)
	if e := os.MkdirAll(home, 0700); e != nil {
		log.Fatal(e)
	}
	f, e := os.Open(home)
	if e != nil || syscall.Flock(int(f.Fd()), syscall.LOCK_EX|syscall.LOCK_NB) != nil {
		log.Fatal("agent locked")
	}
	defer f.Close()
	a := agent{client: &http.Client{Timeout: 12 * time.Second, CheckRedirect: func(*http.Request, []*http.Request) error { return errSafe }}}
	if len(os.Args) == 3 && os.Args[1] == "bind" {
		b, e := io.ReadAll(io.LimitReader(os.Stdin, 256))
		if e != nil {
			log.Fatal("input")
		}
		if e = a.enroll(os.Args[2], strings.TrimSpace(string(b))); e != nil {
			log.Fatal("enrollment failed")
		}
		return
	}
	if readJSON(filepath.Join(home, "identity"), &a.identity) != nil || len(a.Server) != 32 || len(a.Private) != 64 {
		log.Fatal("bind first")
	}
	if readJSON("/etc/metron-agent/policy.json", &a.policy) != nil {
		log.Fatal("invalid local policy")
	}
	if len(os.Args) == 3 && os.Args[1] == "trust-panel" {
		key, err := hex.DecodeString(os.Args[2])
		if err != nil || len(key) != ed25519.PublicKeySize || a.Code != "" {
			log.Fatal("invalid public key or identity")
		}
		var pending journal
		if err = readJSON(filepath.Join(home, "journal"), &pending); (err != nil && !os.IsNotExist(err)) || pending.Task.ID != 0 {
			log.Fatal("pending job")
		}
		a.Server = key
		if err = record("identity", a.identity); err != nil {
			log.Fatal("save failed")
		}
		fmt.Println(checksum(key))
		return
	}
	for {
		if a.Code != "" {
			if a.register() != nil {
				time.Sleep(30 * time.Second)
				continue
			}
		}
		fast, e := a.cycle()
		if e != nil {
			reason := a.issue
			if reason == "" {
				reason = "local_check"
			}
			log.Printf("exchange failed: %s", reason)
		}
		n, _ := rand.Int(rand.Reader, big.NewInt(6))
		delay := 27 + n.Int64()
		if fast {
			delay = 5
		}
		time.Sleep(time.Duration(delay) * time.Second)
	}
}
func checksum(b []byte) string { return fmt.Sprintf("%x", sha256.Sum256(b)) }
