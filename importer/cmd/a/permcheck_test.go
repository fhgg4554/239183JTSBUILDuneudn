package main

import (
	"errors"
	"strings"
	"testing"
	"time"
)

// 文案里的 § 颜色/样式代码必须原样保留；探测命令不能带前导斜杠
func TestPermTextsExact(t *testing.T) {
	cases := []struct{ name, got, want string }{
		{"欢迎语", permWelcomeText, "§e§l欢迎使用 §a§oJTS Build§r§e§l 导入器 官网:§a§obuild.bilibil.eu.cc"},
		{"未授权提示", permDeniedText, "§c§l未查询到有效权限，请为机器人授权管理员权限！"},
		{"已授权提示", permGrantedText, "§a§l已获取管理员权限 正在导入中..."},
	}
	for _, c := range cases {
		if c.got != c.want {
			t.Fatalf("%s 文案被改动：\n got=%q\nwant=%q", c.name, c.got, c.want)
		}
	}
	if permProbeCmd != "give @s apple" {
		t.Fatalf("探测命令被改动：%q", permProbeCmd)
	}
	if strings.HasPrefix(permProbeCmd, "/") {
		t.Fatal("探测命令不应带前导斜杠（SendCommand 自己处理）")
	}
}

func TestJudgePermProbe(t *testing.T) {
	cases := []struct {
		name   string
		in     permProbeOutcome
		passed bool
	}{
		{"回执成功", permProbeOutcome{Sent: true, HasResult: true, OK: true}, true},
		{"回执成功带文本", permProbeOutcome{Sent: true, HasResult: true, OK: true, Msg: "已给予 机器人 1 个[苹果]"}, true},
		{"回执失败无文本", permProbeOutcome{Sent: true, HasResult: true, OK: false}, false},
		{"回执失败带中文权限提示", permProbeOutcome{Sent: true, HasResult: true, OK: false, Msg: "你没有权限使用此命令"}, false},
		{"回执失败带英文权限提示", permProbeOutcome{Sent: true, HasResult: true, OK: false, Msg: "You don't have permission to use this command"}, false},
		{"回执失败带未知命令", permProbeOutcome{Sent: true, HasResult: true, OK: false, Msg: "未知的命令"}, false},
		{"无回执但有文本成功", permProbeOutcome{Sent: true, Msg: "Gave 1 [Apple] to Bot"}, true},
		{"无回执但有文本被拒绝", permProbeOutcome{Sent: true, Msg: "You do not have permission to run this command"}, false},
		{"无回执靠权限表 op=true", permProbeOutcome{Sent: true, OPKnown: true, OP: true}, true},
		{"无回执且权限表 op=false", permProbeOutcome{Sent: true, OPKnown: true, OP: false}, false},
		{"无回执且权限表未知", permProbeOutcome{Sent: true}, false},
		{"命令没发出去", permProbeOutcome{Sent: false}, false},
		{"连接已断优先", permProbeOutcome{Sent: true, HasResult: true, OK: true, Dead: true}, false},
	}
	for _, c := range cases {
		passed, detail := judgePermProbe(c.in)
		if passed != c.passed {
			t.Fatalf("%s：期望 %v，实际 %v（%s）", c.name, c.passed, passed, detail)
		}
		if strings.TrimSpace(detail) == "" {
			t.Fatalf("%s：说明不能为空", c.name)
		}
	}
}

// 前两次探测失败、第三次成功：应发 2 次未授权提示 + 1 次已授权提示，等 2 次重试间隔后结束
func TestRunPermCheckRetriesUntilGranted(t *testing.T) {
	t.Setenv("NC_PERM_RETRY_MS", "10")
	seq := []permProbeOutcome{
		{Sent: true, HasResult: true, OK: false},
		{Sent: true, OPKnown: true, OP: false},
		{Sent: true, HasResult: true, OK: true},
	}
	idx := 0
	var says []string
	var waits []time.Duration
	var logs []string
	err := runPermCheck(permIO{
		probe: func() permProbeOutcome {
			o := seq[idx]
			if idx < len(seq)-1 {
				idx++
			}
			return o
		},
		say: func(text string) error {
			says = append(says, text)
			return nil
		},
		wait: func(d time.Duration) error {
			waits = append(waits, d)
			return nil
		},
		logf: func(format string, args ...any) { logs = append(logs, format) },
	})
	if err != nil {
		t.Fatalf("权限拿到后应返回 nil，实际 %v", err)
	}
	wantSays := []string{permDeniedText, permDeniedText, permGrantedText}
	if len(says) != len(wantSays) {
		t.Fatalf("发言次数不对：%v", says)
	}
	for i := range wantSays {
		if says[i] != wantSays[i] {
			t.Fatalf("第 %d 次发言不对：%q != %q", i+1, says[i], wantSays[i])
		}
	}
	if len(waits) != 2 || waits[0] != 10*time.Millisecond || waits[1] != 10*time.Millisecond {
		t.Fatalf("等待次数/时长不对：%v", waits)
	}
	if len(logs) < 4 { // 两次失败（检测 + 等待）各 2 行，成功再 2 行，共 6 行
		t.Fatalf("日志行数不对：%d %v", len(logs), logs)
	}
}

// 探测时连接已断：立刻返回错误，不发任何提示、不等待
func TestRunPermCheckStopsOnDeadConn(t *testing.T) {
	calls := 0
	sayN := 0
	err := runPermCheck(permIO{
		probe: func() permProbeOutcome {
			calls++
			return permProbeOutcome{Sent: true, Dead: true}
		},
		say:  func(string) error { sayN++; return nil },
		wait: func(time.Duration) error { return nil },
		logf: func(string, ...any) {},
	})
	if err == nil {
		t.Fatal("连接已断应返回错误")
	}
	if calls != 1 || sayN != 0 {
		t.Fatalf("连接断后应立即停止：probe=%d say=%d", calls, sayN)
	}
}

// 等待期间被中断（连接断开/进程退出）：错误向上传递，不再继续探测
func TestRunPermCheckStopsWhenWaitInterrupted(t *testing.T) {
	cut := errors.New("等待授权期间连接已断开")
	probes, says := 0, 0
	err := runPermCheck(permIO{
		probe: func() permProbeOutcome {
			probes++
			return permProbeOutcome{Sent: true, HasResult: true, OK: false}
		},
		say:  func(string) error { says++; return nil },
		wait: func(time.Duration) error { return cut },
		logf: func(string, ...any) {},
	})
	if !errors.Is(err, cut) {
		t.Fatalf("应返回等待中断的错误，实际 %v", err)
	}
	if probes != 1 || says != 1 {
		t.Fatalf("中断后不应再探测：probe=%d say=%d", probes, says)
	}
}

// 提示语发不出去（连接刚断）：返回错误，不进入等待
func TestRunPermCheckStopsWhenSayFails(t *testing.T) {
	cut := errors.New("连接已断开")
	waitN := 0
	err := runPermCheck(permIO{
		probe: func() permProbeOutcome { return permProbeOutcome{Sent: true, HasResult: true, OK: false} },
		say: func(string) error {
			return cut
		},
		wait: func(time.Duration) error { waitN++; return nil },
		logf: func(string, ...any) {},
	})
	if !errors.Is(err, cut) {
		t.Fatalf("应把发言错误带出来，实际 %v", err)
	}
	if waitN != 0 {
		t.Fatalf("发言失败后不该再等：wait=%d", waitN)
	}
}

// 成功探测后发不出已授权提示也要报错（不能悄悄继续）
func TestRunPermCheckGrantedSayFails(t *testing.T) {
	cut := errors.New("连接已断开")
	err := runPermCheck(permIO{
		probe: func() permProbeOutcome { return permProbeOutcome{Sent: true, HasResult: true, OK: true} },
		say:   func(string) error { return cut },
		wait:  func(time.Duration) error { return nil },
		logf:  func(string, ...any) {},
	})
	if !errors.Is(err, cut) {
		t.Fatalf("已授权提示发送失败应返回错误，实际 %v", err)
	}
}

// 欢迎语：同一 App 只发一次，第二次调用不再发言（join 重试/重连不重复刷屏）
func TestSendWelcomeOnceOnlyOnce(t *testing.T) {
	a := &App{}
	n := 0
	say := func(text string) error {
		n++
		if text != permWelcomeText {
			t.Fatalf("欢迎语内容不对：%q", text)
		}
		return nil
	}
	if err := a.sendWelcomeOnceWith(say); err != nil {
		t.Fatalf("第一次发欢迎语失败：%v", err)
	}
	if err := a.sendWelcomeOnceWith(say); err != nil {
		t.Fatalf("第二次调用不该报错：%v", err)
	}
	if n != 1 {
		t.Fatalf("欢迎语应只发一次，实际 %d 次", n)
	}

	// 发送失败时不应标记已发，下一次还能补发
	b := &App{}
	fail := true
	say2 := func(string) error {
		if fail {
			return errors.New("连接已断开")
		}
		n++
		return nil
	}
	if err := b.sendWelcomeOnceWith(say2); err == nil {
		t.Fatal("发言失败应返回错误")
	}
	if b.welcomeSent {
		t.Fatal("发送失败不该标记欢迎语已发")
	}
	fail = false
	if err := b.sendWelcomeOnceWith(say2); err != nil {
		t.Fatalf("重试发送欢迎语失败：%v", err)
	}
	if !b.welcomeSent {
		t.Fatal("补发成功后应标记已发")
	}
}

// 默认重试间隔 60 秒；NC_PERM_RETRY_MS 可覆盖
func TestPermRetryInterval(t *testing.T) {
	t.Setenv("NC_PERM_RETRY_MS", "")
	if got := permRetryInterval(); got != 60*time.Second {
		t.Fatalf("默认重试间隔应为 60 秒，实际 %v", got)
	}
	t.Setenv("NC_PERM_RETRY_MS", "1500")
	if got := permRetryInterval(); got != 1500*time.Millisecond {
		t.Fatalf("环境变量覆盖失败，实际 %v", got)
	}
	t.Setenv("NC_PERM_RETRY_MS", "abc")
	if got := permRetryInterval(); got != 60*time.Second {
		t.Fatalf("非法环境变量应退回 60 秒，实际 %v", got)
	}
}
