package main

import (
	"os"
	"path/filepath"
	"runtime"
	"strings"
	"testing"
)

// TestResolveJTSBin 回归：Worker 用相对路径 -jts ./bin/jtsbuild 启动时，
// runImport 会把子进程 cwd 切到任务下载目录，导致
// "fork/exec ./bin/jtsbuild: no such file or directory"。
// 修复方式是在启动时把 -jts 解析成绝对路径。
func TestResolveJTSBin(t *testing.T) {
	exeName := "jtsbuild"
	if runtime.GOOS == "windows" {
		exeName += ".exe"
	}

	// 1) 绝对路径原样返回
	abs := filepath.Join(t.TempDir(), exeName)
	if err := os.WriteFile(abs, []byte("x"), 0o755); err != nil {
		t.Fatal(err)
	}
	if got := resolveJTSBin(abs); got != abs {
		t.Fatalf("绝对路径：得到 %q，期望 %q", got, abs)
	}

	// 2) 相对路径 ./bin/jtsbuild 按 Worker 启动目录转绝对路径
	root := t.TempDir()
	binDir := filepath.Join(root, "bin")
	if err := os.MkdirAll(binDir, 0o755); err != nil {
		t.Fatal(err)
	}
	binPath := filepath.Join(binDir, exeName)
	if err := os.WriteFile(binPath, []byte("x"), 0o755); err != nil {
		t.Fatal(err)
	}
	wantAbs, err := filepath.Abs(binPath)
	if err != nil {
		t.Fatal(err)
	}
	t.Chdir(root)
	got := resolveJTSBin("./bin/" + exeName)
	if !filepath.IsAbs(got) {
		t.Fatalf("相对路径没有转成绝对路径：%q", got)
	}
	if got != wantAbs {
		t.Fatalf("相对路径解析 = %q，期望 %q", got, wantAbs)
	}
	// 关键断言：切到任务目录后这个路径依然有效（模拟 runImport 里的 cmd.Dir = 任务目录）
	t.Chdir(t.TempDir())
	if _, err := os.Stat(got); err != nil {
		t.Fatalf("切到任务目录后路径失效：%v", err)
	}

	// 3) 裸命令名：PATH 里能找到时返回绝对路径
	t.Setenv("PATH", binDir)
	if got := resolveJTSBin(exeName); got != wantAbs {
		t.Fatalf("PATH 查找 = %q，期望 %q", got, wantAbs)
	}

	// 4) PATH 里找不到的裸命令名保持原样（启动时会告警）
	t.Setenv("PATH", t.TempDir())
	if got := resolveJTSBin("jtsbuild-not-exist"); got != "jtsbuild-not-exist" {
		t.Fatalf("找不到的裸命令名 = %q", got)
	}

	// 5) 空串/空白走 defaultJTSBin，不应带 ./ 前缀
	if got := resolveJTSBin("  "); got == "" || strings.HasPrefix(got, "./") {
		t.Fatalf("空白参数解析 = %q", got)
	}
}
