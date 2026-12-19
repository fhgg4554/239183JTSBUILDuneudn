package main

// 非交互模式与「需要人工处理」信号。
//
// Worker（云端/后台执行器）启动导入器时会把 stdin 指向空设备，并设置
// NC_NONINTERACTIVE=1（或传 -noninteractive）。此时导入器绝不能停下来等回车：
// 遇到「需要你操作」（例如网易要求先完成安全验证）就打印一行机器可解析的
// 标记并立刻退出，由 Worker 上报平台，管理后台展示为可视化提示 +「检查」按钮。

import (
	"encoding/json"
	"fmt"
	"os"
	"strings"
)

const (
	// ActionMarker 非交互模式下「需要人工处理」信号行的前缀（同一行后面紧跟 JSON）
	ActionMarker = "@@JTS_ACTION@@"

	// ExitNeedVerify 退出码：账号被网易风控拦下，需要去官方客户端/网页完成安全验证
	ExitNeedVerify = 42
	// ExitNeedAction 退出码：其它需要人工处理的阻塞（上行短信、验证码等）
	ExitNeedAction = 43
	// ExitCheckFailed check 子命令：账号不可用（密码错误、网络异常等）
	ExitCheckFailed = 1
)

// actionSignal 非交互信号（打印成一行 JSON）
type actionSignal struct {
	Kind    string `json:"kind"`    // verify | action
	Title   string `json:"title"`   // 提示标题
	Message string `json:"message"` // 说明 / 原因
}

// envNonInteractive 判断环境变量是否要求非交互
func envNonInteractive() bool {
	switch strings.ToLower(strings.TrimSpace(os.Getenv("NC_NONINTERACTIVE"))) {
	case "1", "true", "yes", "on":
		return true
	}
	return false
}

// isVerifyAction 标题是否属于「需要完成安全验证」
func isVerifyAction(title string) bool {
	return strings.Contains(title, "安全验证") || strings.Contains(title, "安全风险")
}

// emitActionAndExit 打印机器可解析的信号行并以专用退出码退出（不返回）
func emitActionAndExit(sig actionSignal) {
	if sig.Kind == "" {
		sig.Kind = "action"
	}
	b, _ := json.Marshal(sig)
	fmt.Println()
	fmt.Println("  [非交互模式] 检测到需要人工处理，已中止并上报平台：" + sig.Title)
	fmt.Printf("%s %s\n", ActionMarker, string(b))
	code := ExitNeedAction
	if sig.Kind == "verify" {
		code = ExitNeedVerify
	}
	os.Exit(code)
}
