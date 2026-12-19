package main

// check 子命令：用机器人凭据实际登录一次，检验账号是否可用。
//
// 用法：
//
//	jtsbuild check -u <账号> -P <密码>         账号密码方式
//	jtsbuild check -cookie <文件或文本>        官方启动器 sauth_json
//	jtsbuild check -uid <uid> -token <token>   user-token 方式（只做基础校验）
//	jtsbuild check -json ...                   给 Worker / 平台用的 JSON 输出
//
// 退出码：0 可用；42 需要完成安全验证（网易风控）；1 其它不可用原因。
// JSON 字段：ok / need_verify / method / uid / name / message / error

import (
	"encoding/json"
	"flag"
	"fmt"
	"os"
	"strings"

	"nc/internal/naccount"
)

// checkResult check 子命令输出
type checkResult struct {
	OK         bool   `json:"ok"`
	NeedVerify bool   `json:"need_verify,omitempty"`
	Method     string `json:"method,omitempty"`
	UID        string `json:"uid,omitempty"`
	Name       string `json:"name,omitempty"`
	Message    string `json:"message,omitempty"`
	Error      string `json:"error,omitempty"`
}

// runCheckCmd check 子命令入口，返回进程退出码
func runCheckCmd(args []string) int {
	fs := flag.NewFlagSet("check", flag.ContinueOnError)
	fs.SetOutput(os.Stderr)
	asJSON := fs.Bool("json", false, "输出 JSON（给 Worker / 平台用）")
	account := fs.String("u", "", "账号（邮箱 / 手机号）")
	password := fs.String("P", "", "账号密码")
	cookie := fs.String("cookie", "", "官方启动器 cookie（sauth_json 文件路径或 JSON / key=value 文本）")
	uid := fs.String("uid", "", "user-token 方式的 UID")
	token := fs.String("token", "", "user-token")
	fs.Usage = func() {
		fmt.Fprintln(os.Stderr, "用法：jtsbuild check [-json] -u <账号> -P <密码>")
		fmt.Fprintln(os.Stderr, "      jtsbuild check [-json] -cookie <sauth_json 文件或文本>")
		fmt.Fprintln(os.Stderr, "      jtsbuild check [-json] -uid <uid> -token <user-token>")
		fmt.Fprintln(os.Stderr, "退出码：0 可用；42 需要完成安全验证；1 其它不可用原因")
	}
	if err := fs.Parse(args); err != nil {
		return 2
	}
	res := checkAccount(strings.TrimSpace(*account), *password, strings.TrimSpace(*cookie), strings.TrimSpace(*uid), strings.TrimSpace(*token))
	if *asJSON {
		b, _ := json.Marshal(res)
		fmt.Println(string(b))
	} else {
		printCheckHuman(res)
	}
	if res.OK {
		return 0
	}
	if res.NeedVerify {
		return ExitNeedVerify
	}
	return ExitCheckFailed
}

// printCheckHuman 人读输出
func printCheckHuman(res checkResult) {
	switch {
	case res.OK:
		fmt.Println("账号可用：" + res.Message)
		if res.UID != "" {
			fmt.Printf("  uid = %s", res.UID)
			if res.Name != "" {
				fmt.Printf("，名字 = %s", res.Name)
			}
			fmt.Println()
		}
	case res.NeedVerify:
		fmt.Println("需要完成安全验证：")
		fmt.Println("  请在官方客户端或网页登录一次该账号，完成验证后再检查。")
		if res.Error != "" {
			fmt.Println("  说明：" + res.Error)
		}
	default:
		fmt.Println("检查失败：" + res.Error)
	}
}

// checkAccount 按给定凭据选择检查路径
func checkAccount(account, password, cookie, uid, token string) checkResult {
	switch {
	case cookie != "":
		return checkCookie(cookie)
	case account != "" || password != "":
		return checkPassword(account, password)
	case uid != "" || token != "":
		if uid == "" || token == "" {
			return checkResult{Method: "token", Error: "user-token 方式需要同时提供 UID 与 user-token"}
		}
		res := checkResult{Method: "token", OK: true, UID: uid, Message: "user-token 已填写（可用性以实际导入为准）"}
		if name := naccount.RealDisplayName(uid, token); name != "" {
			res.Name = name
		}
		return res
	}
	return checkResult{Error: "缺少账号凭据：请提供 -u/-P、-cookie 或 -uid/-token"}
}

// checkPassword 账号密码方式：登录 + 换取通行证
func checkPassword(account, password string) checkResult {
	res := checkResult{Method: "password"}
	if account == "" || password == "" {
		res.Error = "账号密码方式需要同时提供账号与密码"
		return res
	}
	dev := naccount.DeviceFor(naccount.MethodEmail)
	acc, err := naccount.LoginPassword(account, password, dev)
	if err != nil {
		return classifyCheckErr(res, err)
	}
	uid, token, err := naccount.Exchange(acc)
	if err != nil {
		return classifyCheckErr(res, err)
	}
	res.OK = true
	res.UID = uid
	if name := naccount.RealDisplayName(uid, token); name != "" {
		res.Name = name
	}
	res.Message = "登录检查通过，账号可用"
	return res
}

// checkCookie cookie 方式：用 sauth_json 换取 uid + user-token
func checkCookie(cookie string) checkResult {
	res := checkResult{Method: "cookie"}
	uid, token, err := naccount.LoginByCookie(cookie)
	if err != nil {
		return classifyCheckErr(res, err)
	}
	res.OK = true
	res.UID = uid
	if name := naccount.RealDisplayName(uid, token); name != "" {
		res.Name = name
	}
	res.Message = "Cookie 检查通过，账号可用"
	return res
}

// classifyCheckErr 把登录错误转成检查结果（风控/人机校验 → need_verify）
func classifyCheckErr(res checkResult, err error) checkResult {
	res.OK = false
	ae := naccount.AsAPIError(err)
	if ae != nil && (ae.Kind == naccount.ErrRiskControl || ae.Kind == naccount.ErrNeedVerify) {
		res.NeedVerify = true
		res.Message = "需要完成安全验证"
		res.Error = ae.Message
		if res.Error == "" {
			res.Error = "账号存在安全风险，请进行安全验证"
		}
		return res
	}
	msg := err.Error()
	if ae != nil && ae.FriendlyMessage() != "" {
		msg = ae.FriendlyMessage()
	}
	res.Message = "账号不可用"
	res.Error = msg
	return res
}
