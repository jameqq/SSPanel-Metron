package main

import (
	"archive/zip"
	"bytes"
	"crypto/sha256"
	"fmt"
	"io"
	"os"
	"path/filepath"
	"runtime"
	"testing"
)

func TestStreamValidation(t *testing.T) {
	dir := t.TempDir()
	bin := filepath.Join(dir, "XrayR")
	if err := os.WriteFile(bin, []byte("old"), 0755); err != nil {
		t.Fatal(err)
	}
	for _, tc := range []struct {
		name, data string
		copies     int
	}{
		{"ok", "\x7fELFvalid", 1}, {"bad digest", "\x7fELFvalid", 1},
		{"duplicate", "\x7fELFvalid", 2}, {"not ELF", "invalid", 1}, {"absent", "", 0},
		{"bad crc", "\x7fELFvalid", 1},
	} {
		t.Run(tc.name, func(t *testing.T) {
			var buf bytes.Buffer
			w := zip.NewWriter(&buf)
			for n := 0; n < tc.copies; n++ {
				f, err := w.CreateHeader(&zip.FileHeader{Name: "XrayR", Method: zip.Store})
				if err != nil {
					t.Fatal(err)
				}
				if _, err = f.Write([]byte(tc.data)); err != nil {
					t.Fatal(err)
				}
			}
			if err := w.Close(); err != nil {
				t.Fatal(err)
			}
			if tc.name == "bad crc" {
				buf.Bytes()[bytes.Index(buf.Bytes(), []byte("valid"))] = 'x'
			}
			hash := fmt.Sprintf("%x", sha256.Sum256(buf.Bytes()))
			if tc.name == "bad digest" {
				hash = "wrong"
			}
			path, err := unpack(&buf, hash, dir, bin)
			if tc.name == "ok" {
				if err != nil {
					t.Fatal(err)
				}
				data, err := os.ReadFile(path)
				if err != nil || string(data) != tc.data {
					t.Fatal("bad staging")
				}
				os.Remove(path)
			} else if err == nil || path != "" {
				t.Fatal("unsafe acceptance")
			}
			files, _ := os.ReadDir(dir)
			old, _ := os.ReadFile(bin)
			if len(files) != 1 || string(old) != "old" {
				t.Fatal("target changed or temp leaked")
			}
		})
	}
	if _, _, err := stage(dir, bytes.NewBufferString("oversize"), 7, 0600); err == nil {
		t.Fatal("limit")
	}
}

func TestLargeUpgrade(t *testing.T) {
	if testing.Short() {
		t.Skip()
	}
	dir := t.TempDir()
	f, err := os.CreateTemp(dir, "release")
	if err != nil {
		t.Fatal(err)
	}
	defer f.Close()
	h := sha256.New()
	w := zip.NewWriter(io.MultiWriter(f, h))
	out, err := w.Create("XrayR-linux-64")
	if err != nil {
		t.Fatal(err)
	}
	chunk := make([]byte, 1<<20)
	copy(chunk, "\x7fELF")
	for n := 0; n < 112; n++ {
		if _, err = out.Write(chunk); err != nil {
			t.Fatal(err)
		}
	}
	if err = w.Close(); err != nil {
		t.Fatal(err)
	}
	if _, err = f.Seek(0, 0); err != nil {
		t.Fatal(err)
	}
	var before, after runtime.MemStats
	runtime.ReadMemStats(&before)
	name, err := unpack(f, fmt.Sprintf("%x", h.Sum(nil)), dir, filepath.Join(dir, "XrayR"))
	runtime.ReadMemStats(&after)
	if err != nil {
		t.Fatal(err)
	}
	info, err := os.Stat(name)
	if err != nil || info.Size() != 112<<20 {
		t.Fatal("wrong size")
	}
	t.Logf("112 MiB, allocated %d bytes", after.TotalAlloc-before.TotalAlloc)
	if after.TotalAlloc-before.TotalAlloc > 16<<20 {
		t.Fatal("buffered binary")
	}
}
