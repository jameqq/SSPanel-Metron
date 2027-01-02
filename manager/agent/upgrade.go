package main

import (
	"bytes"
	"crypto/aes"
	"crypto/cipher"
	"crypto/rand"
	"crypto/sha256"
	"encoding/json"
	"fmt"
	"gopkg.in/yaml.v3"
	"net/http"
	"net/url"
	"os"
	"path/filepath"
	"regexp"
	"runtime"
	"strings"
	"syscall"
	"time"
)

type snapshot struct {
	Ref, Hash, Config, Image, OldID string
	Files                           map[string][]byte
	Modes                           map[string]os.FileMode
}

func folder(id int64) string { return filepath.Join(home, fmt.Sprintf("backup-%d", id)) }
func (a *agent) vault() (cipher.AEAD, error) {
	key := sha256.Sum256(append([]byte("bm-local-backup-v1"), a.Private.Seed()...))
	b, e := aes.NewCipher(key[:])
	if e != nil {
		return nil, e
	}
	return cipher.NewGCM(b)
}
func (a *agent) backup(i Instance, id int64) error {
	dir := folder(id)
	if e := os.Mkdir(dir, 0700); e != nil {
		return e
	}
	s := snapshot{Ref: i.Ref, Config: i.Config, Image: i.Image, OldID: i.ImageID, Files: map[string][]byte{}, Modes: map[string]os.FileMode{}}
	root := filepath.Dir(i.Config)
	var size int64
	if root == "/" || root == "/etc" {
		return errSafe
	}
	e := filepath.WalkDir(root, func(path string, d os.DirEntry, e error) error {
		if e != nil {
			return e
		}
		if d.IsDir() {
			if d.Name() == ".traffic" || path == i.Queue {
				return filepath.SkipDir
			}
			return nil
		}
		if d.Type()&os.ModeSymlink != 0 {
			return errSafe
		}
		info, e := d.Info()
		if e != nil || !info.Mode().IsRegular() {
			return errSafe
		}
		if strings.HasSuffix(path, ".log") || strings.HasSuffix(path, ".dat") {
			return nil
		}
		size += info.Size()
		if size > 32<<20 {
			return errSafe
		}
		b, e := os.ReadFile(path)
		if e != nil {
			return e
		}
		rel, e := filepath.Rel(root, path)
		if e != nil {
			return e
		}
		s.Files[rel] = b
		s.Modes[rel] = info.Mode().Perm()
		return nil
	})
	if e != nil || len(s.Files[filepath.Base(i.Config)]) == 0 {
		return errSafe
	}
	if i.Kind == "shell" {
		dst := filepath.Join(dir, "XrayR")
		tmp, hash, e := stageFile(i.Binary, dst, 0600)
		if e != nil {
			return e
		}
		defer os.Remove(tmp)
		s.Hash = hash
		if e = commitFile(tmp, dst); e != nil {
			return e
		}
	} else {
		if _, e = run("docker", "image", "tag", i.ImageID, oldTag(id)); e != nil {
			return e
		}
	}
	v, e := a.vault()
	if e != nil {
		return e
	}
	nonce := make([]byte, v.NonceSize())
	if _, e = rand.Read(nonce); e != nil {
		return e
	}
	b, e := json.Marshal(s)
	if e != nil {
		return e
	}
	return save(filepath.Join(dir, "snapshot"), v.Seal(nonce, nonce, b, []byte(fmt.Sprint(id))), 0600)
}
func oldTag(id int64) string { return fmt.Sprintf("metron-backup:job-%d", id) }
func (a *agent) openBackup(i Instance, id int64) (snapshot, error) {
	var s snapshot
	v, e := a.vault()
	if e != nil {
		return s, e
	}
	b, e := os.ReadFile(filepath.Join(folder(id), "snapshot"))
	if e != nil || len(b) < v.NonceSize() {
		return s, errSafe
	}
	raw, e := v.Open(nil, b[:v.NonceSize()], b[v.NonceSize():], []byte(fmt.Sprint(id)))
	if e != nil || json.Unmarshal(raw, &s) != nil || s.Ref != i.Ref || s.Config != i.Config {
		return s, errSafe
	}
	return s, nil
}
func getBinary(source, digest, binary string) (string, error) {
	client := http.Client{Timeout: 100 * time.Second, CheckRedirect: func(req *http.Request, via []*http.Request) error {
		if len(via) > 4 || req.URL.Scheme != "https" || !strings.HasSuffix(req.URL.Hostname(), ".githubusercontent.com") {
			return errSafe
		}
		return nil
	}}
	r, e := client.Get(source)
	if e != nil {
		return "", e
	}
	defer r.Body.Close()
	if r.StatusCode != 200 {
		return "", errSafe
	}
	return unpack(r.Body, digest, home, binary)
}
func allowed(s string, prefixes []string) bool {
	if strings.Contains(s, "..") || strings.ContainsAny(s, "?#@ \r\n") {
		return false
	}
	for _, p := range prefixes {
		if len(p) > 5 && strings.HasPrefix(s, p) && (strings.HasSuffix(p, "/") || strings.HasSuffix(p, ":")) {
			return true
		}
	}
	return false
}
func (a *agent) prepare(j Job, i Instance) (string, string, error) {
	r := j.Release
	if r.Kind != i.Kind || r.Arch != runtime.GOARCH || !allowed(r.Source, a.Sources) || !regexp.MustCompile("^[a-f0-9]{64}$").MatchString(r.Digest) {
		return "", "", errSafe
	}
	if i.Kind == "shell" {
		if !strings.HasPrefix(r.Source, "https://github.com/") || !strings.Contains(r.Source, "/releases/download/") {
			return "", "", errSafe
		}
		bin, e := getBinary(r.Source, r.Digest, i.Binary)
		return bin, "", e
	}
	if strings.HasPrefix(r.Source, "-") || !strings.Contains(r.Source, ":") {
		return "", "", errSafe
	}
	image := r.Source + "@sha256:" + r.Digest
	_, e := run("docker", "pull", image)
	return "", image, e
}
func compose(i Instance, args ...string) (string, error) {
	opts := []string{"--project-directory", filepath.Dir(i.Compose), "--project-name", i.Project, "-f", i.Compose}
	opts = append(opts, args...)
	if i.LegacyCompose {
		return run("docker-compose", opts...)
	}
	return run("docker", append([]string{"compose"}, opts...)...)
}
func replaceImage(raw []byte, service, expected, image string) ([]byte, error) {
	var root yaml.Node
	if yaml.Unmarshal(raw, &root) != nil || len(root.Content) != 1 {
		return nil, errSafe
	}
	n := root.Content[0]
	for _, k := range []string{"services", service, "image"} {
		if n.Kind != yaml.MappingNode || len(n.Content)%2 != 0 {
			return nil, errSafe
		}
		var child *yaml.Node
		for x := 0; x < len(n.Content); x += 2 {
			if n.Content[x].Value == k {
				if child != nil {
					return nil, errSafe
				}
				child = n.Content[x+1]
			}
		}
		if child == nil {
			return nil, errSafe
		}
		n = child
	}
	if n.Kind != yaml.ScalarNode || n.Value != expected {
		return nil, errSafe
	}
	lines := strings.Split(string(raw), "\n")
	line := lines[n.Line-1]
	match := regexp.MustCompile(`^([ \t]+image:\s*)["']?[^ "'#\t]+["']?([ \t]*(?:#.*)?\r?)$`).FindStringSubmatch(line)
	if match == nil {
		return nil, errSafe
	}
	lines[n.Line-1] = match[1] + image + match[2]
	return []byte(strings.Join(lines, "\n")), nil
}
func apply(i Instance, bin, image string) error {
	if i.Kind == "shell" {
		if bin != "" {
			if e := commitFile(bin, i.Binary); e != nil {
				return e
			}
		}
		_, e := run("systemctl", "restart", i.Unit)
		return e
	}
	if image == "" {
		_, e := run("docker", "restart", "-t", "45", i.Container)
		return e
	}
	b, e := os.ReadFile(i.Compose)
	if e != nil {
		return e
	}
	st, e := os.Lstat(i.Compose)
	if e != nil || !st.Mode().IsRegular() {
		return errSafe
	}
	if i.Image != image {
		changed, e := replaceImage(b, i.Service, i.Image, image)
		if e != nil {
			return e
		}
		if e = save(i.Compose, changed, st.Mode().Perm()); e != nil {
			return e
		}
	}
	args := []string{"up", "-d", "--force-recreate", "--no-build", "--no-deps", "--timeout", "45"}
	if !i.LegacyCompose {
		args = append(args, "--pull", "never")
	}
	_, e = compose(i, append(args, i.Service)...)
	return e
}
func (a *agent) restore(i Instance, id int64, config bool) error {
	s, e := a.openBackup(i, id)
	if e != nil {
		return e
	}
	var bin string
	image := ""
	if i.Kind == "shell" {
		var digest string
		bin, digest, e = stageFile(filepath.Join(folder(id), "XrayR"), i.Binary, 0755)
		if e != nil {
			return e
		}
		defer os.Remove(bin)
		if digest != s.Hash {
			return errSafe
		}
	} else {
		image = oldTag(id)
		check, e := run("docker", "image", "inspect", "--format", "{{.Id}}", image)
		if e != nil || check != s.OldID {
			return errSafe
		}
		var cfg struct {
			Services map[string]struct {
				Image string `yaml:"image"`
			} `yaml:"services"`
		}
		if yaml.Unmarshal([]byte(content(i.Compose)), &cfg) != nil {
			return errSafe
		}
		i.Image = cfg.Services[i.Service].Image
	}
	if config {
		root := filepath.Dir(i.Config)
		for rel, b := range s.Files {
			path := filepath.Join(root, rel)
			if !filepath.IsLocal(rel) || strings.Contains(rel, ".traffic") || (i.Queue != "" && strings.HasPrefix(path, i.Queue+"/")) {
				return errSafe
			}
			real, e := filepath.EvalSymlinks(filepath.Dir(path))
			if e != nil || real != filepath.Dir(path) {
				return errSafe
			}
			if !bytes.Equal([]byte(content(path)), b) {
				if e := save(path, b, s.Modes[rel]); e != nil {
					return e
				}
			}
		}
	}
	return apply(i, bin, image)
}

func (a *agent) probe(ids []int) bool {
	u, e := url.Parse(a.Probe)
	if e != nil || u.Scheme != "https" || u.Host == "" {
		return false
	}
	for _, id := range ids {
		p, e := url.Parse(a.Proxies[id])
		if e != nil || p.Scheme != "socks5" || p.Hostname() != "127.0.0.1" || p.Port() == "" {
			return false
		}
		t := &http.Transport{Proxy: http.ProxyURL(p), DisableKeepAlives: true}
		c := http.Client{Transport: t, Timeout: 5 * time.Second, CheckRedirect: func(*http.Request, []*http.Request) error { return errSafe }}
		r, e := c.Get(a.Probe)
		if e != nil {
			return false
		}
		r.Body.Close()
		if r.StatusCode < 200 || r.StatusCode >= 300 {
			return false
		}
	}
	return len(ids) > 0
}

func (a *agent) automatic() bool { return a.Probe == "" && len(a.Proxies) == 0 }

func (a *agent) preflight(j *journal) string {
	if !j.Old.Running {
		if j.Task.Action == "upgrade" || a.automatic() {
			return "probe_offline"
		}
		return ""
	}
	if !a.automatic() {
		if !a.probe(j.Old.Nodes) {
			return "probe_local"
		}
		return ""
	}
	ack, err := a.report(result{Job: j.Task.ID, State: "running", Detail: "preflight", Auto: true})
	if err != nil || !ack.Healthy {
		return "probe_api"
	}
	if !ack.Connected {
		return "probe_idle"
	}
	return ""
}

var verifyWindow = 210 * time.Second

func (a *agent) verify(j *journal) bool {
	deadline := time.Now().Add(verifyWindow)
	r := j.Last
	r.State = "running"
	r.Detail = "probe_start"
	r.Auto = a.automatic()
	r.Since = 0
	for time.Now().Before(deadline) {
		time.Sleep(5 * time.Second)
		ack, e := a.report(r)
		if e != nil {
			continue
		}
		if r.Detail == "probe_start" {
			if ack.Checked > 0 {
				r.Since = ack.Checked
				r.Detail = "verify"
			}
			continue
		}
		if !ack.Healthy || (r.Auto && !ack.Connected) {
			continue
		}
		for _, i := range discover(a.Panel) {
			if i.Ref != j.Old.Ref || !i.Running || !same(i.Nodes, j.Task.Nodes) {
				continue
			}
			if i.Kind == "docker" && j.Old.Settings != i.Settings {
				continue
			}
			if i.Kind == "docker" {
				if j.Changed && i.ImageID != j.Old.ImageID {
					continue
				}
				if !j.Changed && j.Task.Action == "upgrade" {
					ref := j.Task.Release.Source + "@sha256:" + j.Task.Release.Digest
					id, err := run("docker", "image", "inspect", "--format", "{{.Id}}", ref)
					if err != nil || id == "" || id != i.ImageID {
						continue
					}
				}
			}
			if j.Task.Action == "upgrade" && !j.Changed && i.Kind == "shell" && strings.TrimLeft(i.Version, "vV.") != strings.TrimLeft(j.Task.Release.Version, "vV.") {
				continue
			}
			if r.Auto || a.probe(i.Nodes) {
				return true
			}
		}
	}
	return false
}
func (a *agent) undo(j *journal) {
	j.Last.State = "rollback_failed"
	j.Last.Detail = "rollback"
	if a.restore(j.Old, j.Task.ID, j.Task.Action == "rollback") == nil {
		j.Changed = true
		if a.verify(j) {
			j.Last.State = "rolled_back"
			j.Last.Detail = "restored"
		}
	}
}

// Only gate upgrades. Recovery and manual backups must stay available.
func queueRisk(i Instance, now time.Time) string {
	root := i.Queue
	if root == "" && i.Kind == "shell" {
		root = "/etc/XrayR/.traffic"
	}
	if !filepath.IsAbs(root) {
		return "queue_unreadable"
	}
	dirs, err := os.ReadDir(root)
	if os.IsNotExist(err) {
		return ""
	}
	if err != nil {
		return "queue_unreadable"
	}
	for _, dir := range dirs {
		if !dir.IsDir() || len(dir.Name()) < 66 {
			continue
		}
		for _, id := range i.Nodes {
			if dir.Name()[64:] != fmt.Sprintf("-%d", id) {
				continue
			}
			files, err := os.ReadDir(filepath.Join(root, dir.Name()))
			if err != nil {
				return "queue_unreadable"
			}
			for _, f := range files {
				if strings.HasSuffix(f.Name(), ".json.bad") {
					return "queue_isolated"
				}
				if !strings.HasSuffix(f.Name(), ".json") {
					continue
				}
				info, err := f.Info()
				if os.IsNotExist(err) {
					continue
				}
				if err != nil {
					return "queue_unreadable"
				}
				if now.Sub(info.ModTime()) >= 2*time.Minute {
					return "queue_stale"
				}
			}
		}
	}
	return ""
}

func (a *agent) perform(j *journal) {
	i, job := j.Old, j.Task
	if job.Action != "upgrade" && job.Action != "restart" && job.Action != "backup" && job.Action != "rollback" {
		return
	}
	j.Last.Detail = "disk"
	paths := []string{home, filepath.Dir(i.Config)}
	if i.Kind == "shell" && job.Action == "upgrade" {
		paths = append(paths, filepath.Dir(i.Binary))
		for _, line := range strings.Split(content("/proc/meminfo"), "\n") {
			fields := strings.Fields(line)
			if len(fields) >= 2 && fields[0] == "MemAvailable:" && numeric(fields[1]) < 64*1024 {
				j.Last.Detail = "memory_low"
				return
			}
		}
	}
	for _, path := range paths {
		var space syscall.Statfs_t
		if syscall.Statfs(path, &space) != nil || space.Bavail*uint64(space.Bsize) < 512<<20 {
			return
		}
		if space.Files > 0 && space.Ffree < 32 {
			j.Last.Detail = "inode_low"
			return
		}
	}
	if job.Action != "backup" {
		reason := a.preflight(j)
		if reason == "probe_api" || reason == "probe_idle" {
			time.Sleep(5 * time.Second)
			reason = a.preflight(j)
		}
		if reason != "" {
			j.Last.Detail = reason
			return
		}
	}
	j.Last.Detail = "backup"
	if _, e := a.report(result{Job: job.ID, State: "running", Detail: "backup"}); e != nil {
		j.Last.Detail = "probe_api"
		return
	}
	if a.backup(i, job.ID) != nil {
		return
	}
	j.Last.Backup = true
	if job.Action == "backup" {
		j.Last.State = "ok"
		j.Last.Detail = "saved"
		return
	}
	var bin string
	var image string
	var e error
	if job.Action == "upgrade" {
		j.Last.Detail = "download"
		a.report(result{Job: job.ID, State: "running", Detail: "download", Backup: true})
		bin, image, e = a.prepare(job, i)
		if e != nil {
			return
		}
		if bin != "" {
			defer os.Remove(bin)
		}
	}
	if job.Action == "rollback" {
		j.Last.Detail = "bad_backup"
		if _, e := a.openBackup(i, job.Restore); e != nil {
			return
		}
	}
	if job.Action == "upgrade" {
		if reason := queueRisk(i, time.Now()); reason != "" {
			j.Last.Detail = reason
			return
		}
	}
	j.Last.Detail = "applying"
	if _, e := a.report(result{Job: job.ID, State: "running", Detail: "applying", Backup: true}); e != nil {
		return
	}
	j.Changed = true
	j.Last.State = "running"
	if record("journal", j) != nil {
		j.Last.State = "failed"
		return
	}
	if job.Action == "rollback" {
		e = a.restore(i, job.Restore, true)
	} else {
		e = apply(i, bin, image)
	}
	j.Changed = false
	if e != nil || !a.verify(j) {
		a.undo(j)
		return
	}
	j.Last.State = "ok"
	j.Last.Detail = "healthy"
}
