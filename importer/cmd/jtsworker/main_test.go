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

// TestParseActionSignal 非交互信号解析：导入器遇到「需要你操作」时打印的信号行
func TestParseActionSignal(t *testing.T) {
	log := "  正在登录...\r\n  +- 需要你操作 ---\r\n  | 网易要求先完成安全验证\r\n" +
		"  [非交互模式] 检测到需要人工处理，已中止并上报平台：网易要求先完成安全验证\r\n" +
		"@@JTS_ACTION@@ {\"kind\":\"verify\",\"title\":\"网易要求先完成安全验证\",\"message\":\"账号存在安全风险，请进行安全验证\"}\r\n"
	sig, ok := parseActionSignal(log)
	if !ok {
		t.Fatal("应解析出信号")
	}
	if sig.Kind != "verify" || sig.Title != "网易要求先完成安全验证" || sig.Message != "账号存在安全风险，请进行安全验证" {
		t.Fatalf("信号字段不对：%+v", sig)
	}
	if _, ok := parseActionSignal("普通输出，没有信号"); ok {
		t.Fatal("没有标记时不应解析出信号")
	}
	if _, ok := parseActionSignal("@@JTS_ACTION@@ 不是JSON"); ok {
		t.Fatal("坏 JSON 不应解析成功")
	}
}

// TestBuildImportArgsNonInteractive 导入任务必须带 -noninteractive，避免在终端等回车
func TestBuildImportArgsNonInteractive(t *testing.T) {
	it := importTask{
		ID: 1, Target: "@123456", Password: "p", X: 1, Y: 2, Z: 3,
		Bot: botInfo{ID: 2, Name: "bot", Method: "password", Account: "a@b.com", Password: "secret"},
	}
	args := buildImportArgs(it, "/tmp/a.mcworld")
	joined := strings.Join(args, " ")
	for _, want := range []string{"-noninteractive", "-u a@b.com", "-P secret", "-c @123456", "-load /tmp/a.mcworld@1,2,3"} {
		if !strings.Contains(joined, want) {
			t.Fatalf("参数缺少 %q：%s", want, joined)
		}
	}
	masked := strings.Join(maskArgs(args), " ")
	if strings.Contains(masked, "secret") {
		t.Fatalf("日志掩码没有隐藏密码：%s", masked)
	}
}
