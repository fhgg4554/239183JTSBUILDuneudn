package main

import "runtime"

// Version 客户端版本号。
//
// 规则：所有发布产物统一带这个版本号，
// 界面上显示为「nc <Version>」，`-v` / `-version` 也输出同一串。
// 测试线用 1.0.x beta<n>，正式线用 1.0.x。
//
// 1.0.2 —— 2026-12-19
// 进服流程：欢迎语 + give @s apple 管理员权限检测（未授权每 60 秒重试，
// 授权后提示「已获取管理员权限 正在导入中...」再接原有初始化与导入）。
// 1.0.1 —— 2026-12-14
// 适配 nemc 3.10.35。方块表补到 1.21.130（54.6% -> 99.3%），
// BDX 的状态名转换补齐，导入过程的四个交互修复。
const Version = "1.0.2"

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
