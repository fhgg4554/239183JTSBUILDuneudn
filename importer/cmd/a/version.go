package main

import "runtime"

// Version 客户端版本号。
//
// 规则：所有发布产物统一带这个版本号，
// 界面上显示为「nc <Version>」，`-v` / `-version` 也输出同一串。
// 测试线用 1.0.x beta<n>，正式线用 1.0.x。
//
// 1.0.4 —— 2026-12-20
// 新增 check 子命令：用账号密码 / cookie / user-token 实际登录一次检查账号可用性；
// 新增 -noninteractive（或 NC_NONINTERACTIVE=1）：遇到「网易要求先完成安全验证」等
// 需要人工处理的提示时不再阻塞等回车，而是打印 @@JTS_ACTION@@ 信号并以退出码 42（验证）/43（其它）退出，
// 供 Worker 上报平台，管理后台可视化提醒管理员验证后点击「检查」。
// 1.0.2 —— 2026-12-19
// 进服流程：欢迎语 + give @s apple 管理员权限检测（未授权每 60 秒重试，
// 授权后提示「已获取管理员权限 正在导入中...」再接原有初始化与导入）。
// 1.0.1 —— 2026-12-14
// 适配 nemc 3.10.35。方块表补到 1.21.130（54.6% -> 99.3%），
// BDX 的状态名转换补齐，导入过程的四个交互修复。
const Version = "1.0.4"

// BuildTime 构建时间，由编译参数注入：
//
//	go build -ldflags "-X main.BuildTime=$(date -Iseconds)"
//
// 不注入时显示 dev —— 提醒这是本地随手编的，不是正式产物。
var BuildTime = "dev"

// BuildInfo 供 -v 输出的完整版本串：版本号 + 构建时间 + 平台
func BuildInfo() string {
	return Version + "\n构建时间：" + BuildTime + "\n目标平台：" + buildPlatform()
}

// buildPlatform 当前二进制编译时的目标平台
func buildPlatform() string {
	return runtime.GOOS + "/" + runtime.GOARCH
}
