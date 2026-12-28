package main

import (
	"archive/zip"
	"bytes"
	"crypto/sha256"
	"errors"
	"fmt"
	"io"
	"os"
	"path/filepath"
	"strings"
)

const maxBinary = 256 << 20

var errArchive = errors.New("invalid upgrade file")

// Stage beside the destination so the verified file can be renamed atomically.
func stage(dir string, src io.Reader, limit int64, mode os.FileMode) (string, string, error) {
	f, err := os.CreateTemp(dir, ".bm-*")
	if err != nil {
		return "", "", err
	}
	h := sha256.New()
	n, err := io.Copy(io.MultiWriter(f, h), io.LimitReader(src, limit+1))
	if err == nil && (n == 0 || n > limit) {
		err = errArchive
	}
	if err == nil {
		err = f.Chmod(mode)
	}
	if err == nil {
		err = f.Sync()
	}
	if e := f.Close(); err == nil {
		err = e
	}
	if err != nil {
		os.Remove(f.Name())
		return "", "", err
	}
	return f.Name(), fmt.Sprintf("%x", h.Sum(nil)), nil
}

func stageFile(src, dst string, mode os.FileMode) (string, string, error) {
	f, err := os.Open(src)
	if err != nil {
		return "", "", err
	}
	defer f.Close()
	return stage(filepath.Dir(dst), f, maxBinary, mode)
}

func unpack(body io.Reader, digest, dir, binary string) (string, error) {
	raw, got, err := stage(dir, body, 128<<20, 0600)
	if err != nil {
		return "", err
	}
	defer os.Remove(raw)
	if got != digest {
		return "", errArchive
	}
	z, err := zip.OpenReader(raw)
	if err != nil {
		return "", err
	}
	defer z.Close()
	var match *zip.File
	for _, f := range z.File {
		n := filepath.Base(f.Name)
		if n != "XrayR" && !strings.HasPrefix(n, "XrayR-linux-") {
			continue
		}
		if match != nil || f.UncompressedSize64 > maxBinary || !f.Mode().IsRegular() {
			return "", errArchive
		}
		match = f
	}
	if match == nil {
		return "", errArchive
	}
	r, err := match.Open()
	if err != nil {
		return "", err
	}
	defer r.Close()
	var magic [4]byte
	if _, err = io.ReadFull(r, magic[:]); err != nil || string(magic[:]) != "\x7fELF" {
		return "", errArchive
	}
	// Read to EOF for the ZIP size and CRC checks before publishing the candidate.
	name, _, err := stage(filepath.Dir(binary), io.MultiReader(bytes.NewReader(magic[:]), r), maxBinary, 0755)
	return name, err
}
