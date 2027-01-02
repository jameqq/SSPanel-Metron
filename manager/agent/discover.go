package main

import (
	"context"
	"encoding/json"
	"fmt"
	"gopkg.in/yaml.v3"
	"os"
	"os/exec"
	"path/filepath"
	"regexp"
	"runtime"
	"sort"
	"strconv"
	"strings"
	"syscall"
	"time"
)

type Instance struct {
	MasqueNodes, NaiveNodes                                                    int
	Settings, Queue                                                            string
	Ref, Kind, Version                                                         string
	Nodes                                                                      []int
	Running, Safe, LegacyCompose                                               bool
	Config, Binary, Unit, Compose, Project, Service, Image, ImageID, Container string
}

func inventory(list []Instance) []map[string]any {
	out := []map[string]any{}
	for _, i := range list {
		out = append(out, map[string]any{"ref": i.Ref, "kind": i.Kind, "version": i.Version, "nodes": i.Nodes, "running": i.Running, "safe": i.Safe})
	}
	return out
}
func execute(name string, args ...string) (string, error) {
	ctx, cancel := context.WithTimeout(context.Background(), 150*time.Second)
	defer cancel()
	cmd := exec.CommandContext(ctx, name, args...)
	b, e := cmd.Output()
	if e != nil {
		return "", errSafe
	}
	return strings.TrimSpace(string(b)), nil
}

var run = execute
var legal = regexp.MustCompile(`^[a-zA-Z0-9_][a-zA-Z0-9_.@-]*$`)
var ver = regexp.MustCompile(`(?i)\bV?\.?[0-9]+\.[0-9]+\.[0-9]+(?:[-+][a-z0-9.-]+)?`)

func (i *Instance) readNodes(path, panel string) ([]int, bool) {
	i.MasqueNodes, i.NaiveNodes = 0, 0
	b, e := os.ReadFile(path)
	if e != nil || len(b) > 4<<20 {
		return nil, false
	}
	var config struct {
		Nodes []struct {
			PanelType string `yaml:"PanelType"`
			API       struct {
				Type string `yaml:"NodeType"`
				Host string `yaml:"ApiHost"`
				ID   int    `yaml:"NodeID"`
			} `yaml:"ApiConfig"`
		} `yaml:"Nodes"`
	}
	if yaml.Unmarshal(b, &config) != nil {
		return nil, false
	}
	ids := []int{}
	safe := true
	for _, n := range config.Nodes {
		if !strings.EqualFold(n.PanelType, "SSpanel") || strings.TrimRight(n.API.Host, "/") != panel || n.API.ID <= 0 {
			safe = false
			continue
		}
		switch strings.ToLower(n.API.Type) {
		case "masque":
			i.MasqueNodes++
		case "naive", "naiveproxy":
			i.NaiveNodes++
		}
		ids = append(ids, n.API.ID)
	}
	sort.Ints(ids)
	for j := 1; j < len(ids); j++ {
		if ids[j] == ids[j-1] {
			safe = false
		}
	}
	return ids, safe && len(ids) > 0
}
func discover(panel string) []Instance {
	var list []Instance
	units, _ := run("systemctl", "list-units", "--all", "--type=service", "--no-legend", "--plain", "--no-pager")
	for _, line := range strings.Split(units, "\n") {
		words := strings.Fields(line)
		if len(words) < 3 || !legal.MatchString(words[0]) || !strings.HasSuffix(words[0], ".service") {
			continue
		}
		unit := words[0]
		if !strings.Contains(strings.ToLower(unit), "xrayr") {
			continue
		}
		cmd, _ := run("systemctl", "show", "--property=ExecStart", "--value", unit)
		match := regexp.MustCompile(`argv\[\]=(/[^\s;]+/XrayR)\s+(?:-c|--config|-config)[= ](/[^\s;]+)`).FindStringSubmatch(cmd)
		if len(match) == 0 {
			continue
		}
		i := Instance{Ref: "shell:" + unit, Kind: "shell", Unit: unit, Binary: match[1], Config: match[2], Running: words[2] == "active"}
		i.Nodes, i.Safe = i.readNodes(i.Config, panel)
		env, _ := run("systemctl", "show", "--value", "--property=Environment", unit)
		for _, v := range strings.Fields(env) {
			if strings.HasPrefix(v, "XRAYR_TRAFFIC_DIR=") {
				i.Queue = strings.TrimPrefix(v, "XRAYR_TRAFFIC_DIR=")
			}
		}
		for _, p := range []string{i.Binary, i.Config} {
			if real, e := filepath.EvalSymlinks(p); e != nil || real != p {
				i.Safe = false
			}
		}
		if i.Safe {
			v, _ := run(i.Binary, "version")
			i.Version = ver.FindString(v)
		}
		list = append(list, i)
	}
	names, _ := run("docker", "ps", "-a", "--format", "{{.Names}}")
	for _, name := range strings.Fields(names) {
		if !legal.MatchString(name) {
			continue
		}
		i, valid := inspect(name, panel)
		if valid {
			list = append(list, i)
		}
	}
	for k, i := range list {
		for l, j := range list {
			if k != l && (i.Config == j.Config || i.Kind == "shell" && i.Binary == j.Binary || i.Compose != "" && i.Compose == j.Compose && i.Service == j.Service) {
				list[k].Safe = false
			}
		}
	}
	return list
}
func inspect(name, panel string) (Instance, bool) {
	i := Instance{Ref: "docker:" + name, Kind: "docker", Container: name}
	s, e := run("docker", "inspect", "--type", "container", name)
	if e != nil {
		return i, false
	}
	var rows []struct {
		Image      string
		HostConfig struct {
			NetworkMode   string
			RestartPolicy json.RawMessage
			PortBindings  json.RawMessage
		}
		Config struct {
			Image           string
			Labels          map[string]string
			Env             []string
			Cmd, Entrypoint []string
		}
		State  struct{ Running bool }
		Mounts []struct {
			Type, Source, Destination string
			RW                        bool
		}
	}
	if json.Unmarshal([]byte(s), &rows) != nil || len(rows) != 1 {
		return i, false
	}
	r := rows[0]
	i.Image = r.Config.Image
	i.ImageID = r.Image
	sort.Strings(r.Config.Env)
	sort.Slice(r.Mounts, func(a, b int) bool { return r.Mounts[a].Destination < r.Mounts[b].Destination })
	settings, _ := json.Marshal([]any{r.Config.Env, r.HostConfig, r.Mounts})
	i.Settings = checksum(settings)
	i.Running = r.State.Running
	l := r.Config.Labels
	i.Project = l["com.docker.compose.project"]
	i.Service = l["com.docker.compose.service"]
	i.Compose = l["com.docker.compose.project.config_files"]
	queue := "/etc/XrayR/.traffic"
	for _, v := range r.Config.Env {
		if strings.HasPrefix(v, "XRAYR_TRAFFIC_DIR=") {
			queue = strings.TrimPrefix(v, "XRAYR_TRAFFIC_DIR=")
		}
	}
	durable := false
	best := -1
	for _, m := range r.Mounts {
		if m.Destination == "/etc/XrayR" && m.Type == "bind" {
			i.Config = filepath.Join(m.Source, "config.yml")
		}
		if len(m.Destination) > best && (queue == m.Destination || strings.HasPrefix(queue, m.Destination+"/")) {
			best = len(m.Destination)
			durable = (m.Type == "bind" || m.Type == "volume") && m.RW && filepath.IsAbs(m.Source)
			if durable {
				i.Queue = filepath.Join(m.Source, strings.TrimPrefix(queue, m.Destination))
			}
		}
	}
	if i.Config == "" && !strings.Contains(strings.ToLower(i.Image+" "+name), "xrayr") {
		return i, false
	}
	dir := l["com.docker.compose.project.working_dir"]
	if i.Compose == "docker-compose.yml" && filepath.IsAbs(dir) {
		i.Compose = filepath.Join(dir, i.Compose)
	}
	i.Nodes, i.Safe = i.readNodes(i.Config, panel)
	i.Safe = i.Safe && durable && legal.MatchString(i.Project) && legal.MatchString(i.Service) && filepath.IsAbs(i.Compose) && !strings.Contains(i.Compose, ",") && filepath.Dir(i.Compose) == dir
	if i.Safe {
		if _, err := run("docker", "compose", "version"); err != nil {
			_, err = run("docker-compose", "version")
			i.Safe = err == nil
			i.LegacyCompose = true
		}
	}
	args := append(r.Config.Entrypoint, r.Config.Cmd...)
	for k, v := range args {
		if (v == "--config" || v == "-c" || v == "-config") && (k+1 >= len(args) || args[k+1] != "/etc/XrayR/config.yml") {
			i.Safe = false
		}
	}
	if i.Running && len(i.Nodes) > 0 {
		v, _ := run("docker", "exec", name, "XrayR", "version")
		i.Version = ver.FindString(v)
	}
	if i.Version == "" {
		i.Version = ver.FindString(i.Image)
		if i.Version == "" && len(i.ImageID) > 19 {
			i.Version = i.ImageID[7:19]
		}
	}
	return i, true
}

var prev struct {
	total, idle, rx, tx int64
	t                   time.Time
}

func numeric(s string) int64     { v, _ := strconv.ParseInt(s, 10, 64); return v }
func content(path string) string { b, _ := os.ReadFile(path); return string(b) }
func sampleRate(current, previous int64, seconds float64) int64 {
	if seconds <= 0 || current <= previous {
		return 0
	}
	return int64(float64(current-previous) / seconds)
}

func socketCounts(data map[string]any, raw string) {
	for _, line := range strings.Split(raw, "\n") {
		f := strings.Fields(line)
		if len(f) < 3 || f[1] != "inuse" {
			continue
		}
		switch f[0] {
		case "TCP:", "TCP6:", "UDP:", "UDP6:":
			n, err := strconv.ParseInt(f[2], 10, 32)
			if err == nil && n >= 0 {
				k := strings.ToLower(f[0][:3]) + "_sockets"
				old, _ := data[k].(int64)
				data[k] = old + n
			}
		}
	}
}

func udpCounters(data map[string]any, snmp string) {
	var keys []string
	for _, line := range strings.Split(snmp, "\n") {
		fields := strings.Fields(line)
		if len(fields) < 2 || fields[0] != "Udp:" {
			continue
		}
		if keys == nil {
			keys = fields
			continue
		}
		if len(keys) != len(fields) {
			return
		}
		for i, k := range keys {
			if k == "InErrors" {
				data["udp_in_errors"] = numeric(fields[i])
			}
			if k == "RcvbufErrors" {
				data["udp_rcvbuf_errors"] = numeric(fields[i])
			}
		}
		return
	}
}

func metrics() map[string]any {
	data := map[string]any{"os": runtime.GOOS, "arch": runtime.GOARCH, "agent": version}
	udpCounters(data, content("/proc/net/snmp"))
	data["nft_available"] = 0
	if _, err := exec.LookPath("nft"); err == nil {
		data["nft_available"] = 1
	}
	stat := strings.Fields(strings.Split(content("/proc/stat"), "\n")[0])
	var total, idle, rx, tx, mem, available int64
	for k, s := range stat {
		if k > 0 && k <= 8 {
			total += numeric(s)
		}
		if k == 4 || k == 5 {
			idle += numeric(s)
		}
	}
	if total > prev.total {
		data["cpu"] = 100 - (idle-prev.idle)*100/(total-prev.total)
	}
	for _, s := range strings.Split(content("/proc/meminfo"), "\n") {
		f := strings.Fields(s)
		if len(f) < 2 {
			continue
		}
		if f[0] == "MemTotal:" {
			mem = numeric(f[1])
		}
		if f[0] == "SwapTotal:" {
			data["swap_mb"] = numeric(f[1]) / 1024
		}
		if f[0] == "MemAvailable:" {
			data["available_mb"] = numeric(f[1]) / 1024
			available = numeric(f[1])
		}
	}
	if mem > 0 {
		data["total_mb"] = mem / 1024
		data["mem"] = 100 - available*100/mem
	}
	var fs syscall.Statfs_t
	if syscall.Statfs("/", &fs) == nil && fs.Blocks > 0 {
		data["free_mb"] = fs.Bavail * uint64(fs.Bsize) >> 20
		data["disk"] = 100 - fs.Bavail*100/fs.Blocks
		if fs.Files > 0 && fs.Ffree <= fs.Files {
			data["inode_pct"] = (fs.Files - fs.Ffree) * 100 / fs.Files
		}
	}
	for _, s := range strings.Split(content("/proc/net/dev"), "\n") {
		f := strings.Fields(s)
		if len(f) < 17 || f[0] == "lo:" || strings.HasPrefix(f[0], "veth") || strings.HasPrefix(f[0], "br-") || strings.HasPrefix(f[0], "docker") {
			continue
		}
		rx += numeric(f[1])
		tx += numeric(f[9])
	}
	if !prev.t.IsZero() {
		d := time.Since(prev.t).Seconds()
		data["rx"] = sampleRate(rx, prev.rx, d)
		data["tx"] = sampleRate(tx, prev.tx, d)
	}
	data["rx_total"], data["tx_total"] = rx, tx
	prev.rx, prev.tx, prev.total, prev.idle, prev.t = rx, tx, total, idle, time.Now()
	var up float64
	fmt.Sscan(content("/proc/uptime"), &up)
	data["uptime"] = int64(up)
	var one, five, fifteen float64
	if _, err := fmt.Sscan(content("/proc/loadavg"), &one, &five, &fifteen); err == nil && one >= 0 && five >= 0 && fifteen >= 0 {
		data["load1_x100"] = int64(one*100 + 0.5)
		data["load5_x100"] = int64(five*100 + 0.5)
		data["load15_x100"] = int64(fifteen*100 + 0.5)
	}
	socketCounts(data, content("/proc/net/sockstat"))
	socketCounts(data, content("/proc/net/sockstat6"))
	data["cores"] = runtime.NumCPU()
	return data
}
