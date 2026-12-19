package main

import (
	"fmt"
	"strings"
)

// targetMode 服务器类型：租赁服（#）还是联机大厅（@）。
type targetMode int

const (
	targetRental targetMode = iota // 租赁服：#10000000（8 位数字）
	targetLobby                    // 联机大厅：@房间号
)

// parseTarget 解析用户输入的服务器标识：
//
//	#10000000        租赁服（# 后必须是 8 位数字）
//	10000000         租赁服（兼容旧用法：不带前缀的 8 位数字）
//	@123456          联机大厅（@ 后必须是 3～10 位数字房间号，进房时由大厅检索接口解析出真实 room_id）
func parseTarget(s string) (targetMode, string, error) {
	raw := strings.TrimSpace(s)
	if raw == "" {
		return targetRental, "", fmt.Errorf("服务器标识为空")
	}
	switch raw[0] {
	case '@':
		code := strings.TrimSpace(raw[1:])
		if code == "" {
			return targetLobby, "", fmt.Errorf("联机大厅房间号为空（写法：@123456）")
		}
		if strings.ContainsAny(code, " \t\r\n") {
			return targetLobby, "", fmt.Errorf("联机大厅房间号不能包含空格：%q", code)
		}
		if !isLobbyCode(code) {
			return targetLobby, "", fmt.Errorf("联机大厅房间号 %q 不是 3～10 位数字（写法：@123456）", code)
		}
		return targetLobby, code, nil
	case '#':
		code := strings.TrimSpace(raw[1:])
		if code == "" {
			return targetRental, "", fmt.Errorf("租赁服号为空（写法：#8位服号）")
		}
		if !isServerCode(code) {
			return targetRental, "", fmt.Errorf("租赁服号 %q 不是 8 位数字（写法：#10000000）", code)
		}
		return targetRental, code, nil
	}
	if isServerCode(raw) {
		return targetRental, raw, nil
	}
	return targetRental, "", fmt.Errorf("无法识别的服务器 %q：租赁服写 #8位服号，联机大厅写 @3～10位房间号", raw)
}

// isLobbyCode 联机大厅房间号：3～10 位十进制数字（网易大厅房间号长度不固定，
// 实测常见 5～6 位，且每次新建房间可能变化；不短于 3 位、不长于 10 位）。
func isLobbyCode(s string) bool {
	if len(s) < 3 || len(s) > 10 {
		return false
	}
	for i := 0; i < len(s); i++ {
		if s[i] < '0' || s[i] > '9' {
			return false
		}
	}
	return true
}

// String 给人看的名字
func (m targetMode) String() string {
	if m == targetLobby {
		return "联机大厅"
	}
	return "租赁服"
}

// label 规范写法：#服号 / @房间号
func (m targetMode) label(code string) string {
	if m == targetLobby {
		return "@" + code
	}
	return "#" + code
}

// sameTarget 判断两个服务器标识是否指同一个目标。
// 前缀可省：老版本凭据里存的是裸 8 位服号，新版本存 #服号 / @房间号。
func sameTarget(a, b string) bool {
	xa, xb := strings.TrimSpace(a), strings.TrimSpace(b)
	if xa == xb {
		return true
	}
	ma, ca, ea := parseTarget(xa)
	mb, cb, eb := parseTarget(xb)
	if ea != nil || eb != nil {
		return false
	}
	return ma == mb && ca == cb
}

// targetLabel 当前目标的规范写法（打印/凭据用）
func (a *App) targetLabel() string {
	return a.serverMode.label(a.serverCode)
}

// cacheKey 密码缓存的键：租赁服沿用 8 位纯数字（兼容旧缓存），大厅用 @房间号
func (a *App) cacheKey() string {
	if a.serverMode == targetLobby {
		return "@" + a.serverCode
	}
	return a.serverCode
}
