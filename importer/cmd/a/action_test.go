package main

import (
	"bytes"
	"os"
	"os/exec"
	"strings"
	"testing"
	"time"

	"nc/internal/naccount"
)

func TestIsVerifyAction(t *testing.T) {
	if !isVerifyAction("网易要求先完成安全验证") {
		t.Fatal("安全验证提示应识别为 verify")
	}
	if !isVerifyAction("账号存在安全风险") {
		t.Fatal("安全风险提示应识别为 verify")
	}
	if isVerifyAction("网易要求用你的手机发送一条短信") {
		t.Fatal("上行短信不应识别为 verify")
	}
}

func TestEnvNonInteractive(t *testing.T) {
	old, had := os.LookupEnv("NC_NONINTERACTIVE")
	defer func() {
		if had {
			os.Setenv("NC_NONINTERACTIVE", old)
		} else {
			os.Unsetenv("NC_NONINTERACTIVE")
		}
	}()
	for _, v := range []string{"1", "true", "YES", " on "} {
		os.Setenv("NC_NONINTERACTIVE", v)
		if !envNonInteractive() {
			t.Fatalf("%q 应视为非交互", v)
		}
	}
	for _, v := range []string{"", "0", "false", "no"} {
		os.Setenv("NC_NONINTERACTIVE", v)
		if envNonInteractive() {
			t.Fatalf("%q 不应视为非交互", v)
		}
	}
}

func TestClassifyCheckErr(t *testing.T) {
	res := classifyCheckErr(checkResult{Method: "password"}, naccount.NewAPIError(naccount.ErrRiskControl, "账号存在安全风险，请进行安全验证", 0))
	if res.OK || !res.NeedVerify || res.Error == "" {
		t.Fatalf("风控应标记 need_verify：%+v", res)
	}
	res = classifyCheckErr(checkResult{Method: "password"}, naccount.NewAPIError(naccount.ErrNeedVerify, "需要完成人机校验", 0))
	if res.OK || !res.NeedVerify {
		t.Fatalf("人机校验应标记 need_verify：%+v", res)
	}
	res = classifyCheckErr(checkResult{Method: "password"}, naccount.NewAPIError(naccount.ErrCredential, "用户名或密码不正确", 0))
	if res.OK || res.NeedVerify || res.Error == "" {
		t.Fatalf("密码错误应为普通失败：%+v", res)
	}
	res = classifyCheckErr(checkResult{Method: "password"}, naccount.NewAPIError(naccount.ErrNetwork, "连接超时", 0))
	if res.OK || res.NeedVerify {
		t.Fatalf("网络错误不应标记 need_verify：%+v", res)
	}
}

func TestCheckAccountMissingCredential(t *testing.T) {
	res := checkAccount("", "", "", "", "")
	if res.OK || res.Error == "" {
		t.Fatalf("缺凭据应报错：%+v", res)
	}
	res = checkAccount("", "", "", "123", "")
	if res.OK || res.Error == "" {
		t.Fatalf("token 方式缺 UID 应报错：%+v", res)
	}
	res = checkAccount("a@b.com", "", "", "", "")
	if res.OK || res.Error == "" {
		t.Fatalf("缺密码应报错：%+v", res)
	}
}

// TestPromptActionNonInteractiveExit 用子进程验证：非交互模式下 promptAction
// 不等回车，直接打印 @@JTS_ACTION@@ 信号并以退出码 42（验证）/43（其他）退出。
func TestPromptActionNonInteractiveExit(t *testing.T) {
	if os.Getenv("GO_WANT_HELPER_PROCESS") == "1" {
		return
	}
	cases := []struct {
		title string
		want  int
		kind  string
	}{
		{"网易要求先完成安全验证", ExitNeedVerify, `"kind":"verify"`},
		{"网易要求用你的手机发送一条短信（免费额度已用完）", ExitNeedAction, `"kind":"action"`},
	}
	for _, c := range cases {
		// 辅助入口直接调用 promptAction，验证非交互模式不阻塞
		cmd := exec.Command(os.Args[0], "-test.run=TestPromptActionHelper", "-test.v")
		cmd.Env = append(os.Environ(),
			"GO_WANT_HELPER_PROCESS=1",
			"NC_NONINTERACTIVE=1",
			"JTS_HELPER_TITLE="+c.title,
		)
		var out bytes.Buffer
		cmd.Stdout = &out
		cmd.Stderr = &out
		// 子进程没有 stdin 输入：如果错误地等待回车，会因 EOF 立刻返回并继续，
		// 用超时兜底防止真的卡住
		if err := cmd.Start(); err != nil {
			t.Fatalf("启动子进程失败：%v", err)
		}
		done := make(chan error, 1)
		go func() { done <- cmd.Wait() }()
		var err error
		select {
		case err = <-done:
		case <-time.After(10 * time.Second):
			_ = cmd.Process.Kill()
			t.Fatal("非交互 promptAction 卡住了（超时）")
		}
		code := 0
		if ee, ok := err.(*exec.ExitError); ok {
			code = ee.ExitCode()
		} else if err != nil {
			t.Fatalf("子进程异常：%v", err)
		}
		if code != c.want {
			t.Fatalf("标题 %q 退出码 = %d，期望 %d；输出：%s", c.title, code, c.want, out.String())
		}
		if !strings.Contains(out.String(), ActionMarker) || !strings.Contains(out.String(), c.kind) {
			t.Fatalf("输出缺少信号标记或 kind：%s", out.String())
		}
	}
}

// TestPromptActionHelper 子进程辅助入口：调用 promptAction，验证非交互不阻塞
func TestPromptActionHelper(t *testing.T) {
	if os.Getenv("GO_WANT_HELPER_PROCESS") != "1" {
		return
	}
	a := &App{nonInteractive: true}
	a.promptAction(os.Getenv("JTS_HELPER_TITLE"), []string{"请在官方客户端或网页登录一次该账号，完成验证后再回来"}, "账号存在安全风险，请进行安全验证")
	// 正常情况下 promptAction 在非交互模式会直接退出，不应走到这里
	os.Exit(0)
}
