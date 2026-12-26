package main

import (
	"crypto/ed25519"
	"errors"
	"io"
	"net/http"
	"os"
	"os/exec"
	"path/filepath"
	"runtime"
	"strconv"
	"strings"
)

const agentBin = "/usr/local/bin/metron-agent"

func ownDigest() string {
	b, e := os.ReadFile("/proc/self/exe")
	if e != nil {
		return ""
	}
	return checksum(b)
}
func (a *agent) artifact(ext string, limit int64) ([]byte, error) {
	if !strings.HasPrefix(a.Panel, "https://") {
		return nil, errSafe
	}
	r, e := a.client.Get(a.Panel + "/manager/linux-" + runtime.GOARCH + ext)
	if e != nil {
		return nil, e
	}
	defer r.Body.Close()
	if r.StatusCode != http.StatusOK {
		return nil, errSafe
	}
	data, e := io.ReadAll(io.LimitReader(r.Body, limit+1))
	if e != nil || int64(len(data)) > limit {
		return nil, errSafe
	}
	return data, nil
}
func (a *agent) updateAgent(j *journal) (bool, error) {
	fail := func(why string) (bool, error) {
		j.Last.State = "failed"
		j.Last.Detail = why
		return true, record("journal", j)
	}
	rel := j.Task.Release
	if !a.Writable || rel.Kind != "agent" || rel.Arch != runtime.GOARCH || rel.Version == version || len(rel.Digest) != 64 {
		return fail("agent_target")
	}
	raw, e := a.artifact("", 32<<20)
	if e != nil {
		return fail("download")
	}
	sig, e := a.artifact(".sig", 64)
	if e != nil || checksum(raw) != rel.Digest || !ed25519.Verify(a.Server, raw, sig) {
		return fail("agent_signature")
	}
	old, e := os.ReadFile(agentBin)
	if e != nil || checksum(old) != ownDigest() {
		return fail("agent_source")
	}
	id := strconv.FormatInt(j.Task.ID, 10)
	prev := filepath.Join(home, "previous-"+id)
	if save(prev, old, 0700) != nil {
		return fail("backup")
	}
	tmp := agentBin + ".candidate"
	if save(tmp, raw, 0755) != nil {
		return fail("agent_write")
	}
	defer os.Remove(tmp)
	got, e := exec.Command(tmp, "version").Output()
	if e != nil || strings.TrimSpace(string(got)) != rel.Version {
		return fail("agent_target")
	}
	j.Last.Detail = "agent_switch"
	j.Last.State = "running"
	if record("journal", j) != nil {
		return false, errSafe
	}
	if _, e = a.report(j.Last); e != nil {
		return fail("agent_report")
	}
	// A separate transient timer can still restore the old binary if startup fails.
	if exec.Command("systemd-run", "--quiet", "--on-active=120s", "--unit=metron-fallback-"+id, prev, "restore-agent", id).Run() != nil {
		return fail("agent_timer")
	}
	if os.Rename(tmp, agentBin) != nil {
		return fail("agent_write")
	}
	os.Exit(75) // systemd Restart=on-failure
	return false, nil
}

func restoreAgent(id string) error {
	n, e := strconv.ParseInt(id, 10, 64)
	if e != nil || n <= 0 || strconv.FormatInt(n, 10) != id {
		return errSafe
	}
	var ok int64
	if readJSON(filepath.Join(home, "agent-confirmed"), &ok) == nil && ok >= n {
		return nil
	}
	var j journal
	if readJSON(filepath.Join(home, "journal"), &j) != nil || j.Task.ID != n || j.Task.Action != "agent_update" || j.Last.Detail != "agent_switch" {
		return nil
	}
	prev, e := os.ReadFile(filepath.Join(home, "previous-"+id))
	if e != nil || checksum(prev) != ownDigest() {
		return errors.New("backup mismatch")
	}
	if e = exec.Command("systemctl", "stop", "metron-agent.service").Run(); e != nil {
		return e
	}
	defer exec.Command("systemctl", "start", "metron-agent.service").Run()
	if readJSON(filepath.Join(home, "agent-confirmed"), &ok) == nil && ok >= n {
		return nil
	}
	if readJSON(filepath.Join(home, "journal"), &j) != nil || j.Task.ID != n {
		return nil
	}
	return save(agentBin, prev, 0755)
}
