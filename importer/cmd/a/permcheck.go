package main

// 进服后的管理员权限检测。
//
// 流程（对应启动引导里的「进入游戏后」）：
//  1. 进服后先发一次欢迎语（同一进程只发一次，重试/重连不会重复刷屏）
//  2. 执行 give @s apple 探测管理员权限：
//     - 收到 executeResult=true 回执                         -> 已获得权限
//     - executeResult=false / 回执提示无权限 / 超时无回执     -> 未获得权限
//     - 没有回执但服务端权限表给出了 op=true（兜底）          -> 已获得权限
//  3. 未获得权限：发未授权提示语，等 60 秒后重新探测（循环）
//  4. 已获得权限：发已授权提示语，返回 nil；调用方接着跑原有的初始化与导入流程
//
// 连接断开、静默掉线或进程退出时立刻结束循环并返回错误，不会对着已断的会话空转。

import (
	"fmt"
	"os"
	"strconv"
	"strings"
	"time"

	"nc/internal/dial"
)

// 权限检测用到的固定文案与探测命令。
//
// 文案里的 § 是 Minecraft 的颜色/样式代码（§e 黄、§l 加粗、§a 绿、§o 斜体、§r 重置），
// 必须原样保留，不能转义或改写。
const (
	permWelcomeText = "§e§l欢迎使用 §a§oJTS Build§r§e§l 导入器 官网:§a§obuild.bilibil.eu.cc"
	permDeniedText  = "§c§l未查询到有效权限，请为机器人授权管理员权限！"
	permGrantedText = "§a§l已获取管理员权限 正在导入中..."
)

// permProbeCmd 权限探测命令（下发时不带前导斜杠，项目内命令统一这样写）。
const permProbeCmd = "give @s apple"

// permSayViaCommand 是否把提示语改走 `/say <文本>` 指令通道。
//
// 默认 false：走聊天包（dial.Conn.Say，与 REPL 的 say 相同），机器人还没拿到
// 管理员权限时也能把「未查询到有效权限…」发出来，游戏里同样按 § 代码上色。
// 如果服务器上 /say 对未授权玩家也开放，改成 true 即按字面执行 `say <文本>` 指令。
var permSayViaCommand = false

// permRetryInterval 权限检测失败后的重试间隔，默认 1 分钟；NC_PERM_RETRY_MS 可覆盖（测试/排障用）。
func permRetryInterval() time.Duration {
	if v := os.Getenv("NC_PERM_RETRY_MS"); v != "" {
		if n, err := strconv.Atoi(v); err == nil && n >= 0 {
			return time.Duration(n) * time.Millisecond
		}
	}
	return 60 * time.Second
}

// permProbeOutcome 一次 give 探测拿到的全部信号
type permProbeOutcome struct {
	Sent      bool   // 探测命令是否成功写到连接上
	Msg       string // 服务端回执文本（feedback 关闭时可能为空）
	OK        bool   // 服务端 executeResult
	HasResult bool   // 是否收到服务端回执
	OPKnown   bool   // 服务端权限表是否已知
	OP        bool   // 服务端权限表里的 op
	Dead      bool   // 探测时/探测后连接是否已断
}

// permDeniedHints 回执文本里出现这些片段时，视为没有权限。
var permDeniedHints = []string{
	"没有权限", "权限不足", "无权限", "未授权", "无操作权限", "不是管理员", "需要管理员",
	"未知命令", "未知的命令", "命令不存在", "无法执行", "不允许",
	"permission", "not allowed", "not permitted", "unknown command", "access denied",
	"don't have", "do not have", "cannot be executed", "not op", "requires op",
}

// permGrantedHints 回执文本里出现这些片段时，视为命令执行成功。
var permGrantedHints = []string{
	"已给予", "给予了", "gave ", "given ", "已给", "苹果", "apple",
}

// judgePermProbe 根据一次探测结果判定是否已获得管理员权限，返回 (是否通过, 说明)。
//
// 判定顺序（先看明确信号，再看文本，最后才是兜底）：
//  1. 连接已断 -> 不通过
//  2. 收到回执且 executeResult=true -> 通过
//  3. 收到回执且 executeResult=false -> 不通过（服务端明确拒绝）
//  4. 回执文本命中「无权限 / 未知命令」 -> 不通过
//  5. 回执文本命中「已给予」 -> 通过（个别服务器只回文本不带 executeResult）
//  6. 没有回执（超时 / 命令没送到）-> 若服务端权限表明确 op=true 则通过，否则不通过
func judgePermProbe(o permProbeOutcome) (bool, string) {
	if o.Dead {
		return false, "连接已断开"
	}
	msg := strings.TrimSpace(o.Msg)
	one := firstLine(msg)
	if o.HasResult {
		if o.OK {
			if one != "" {
				return true, "give 执行成功：" + one
			}
			return true, "give 执行成功（executeResult=true）"
		}
		if one != "" {
			return false, "give 被拒绝：" + one
		}
		return false, "give 执行失败（executeResult=false，通常是未授予管理员权限）"
	}
	if one != "" {
		if permTextMatches(msg, permDeniedHints) {
			return false, "服务端拒绝：" + one
		}
		if permTextMatches(msg, permGrantedHints) {
			return true, "服务端回执：" + one
		}
	}
	if o.OPKnown && o.OP {
		return true, "服务端权限表 op=true"
	}
	if !o.Sent {
		return false, "探测命令没发出去"
	}
	return false, fmt.Sprintf("%s 内没收到 give 回执（命令可能没被执行或被限流）",
		dial.CmdTimeout().Round(time.Second))
}

// firstLine 取文本的第一行非空内容（回执可能带多行）
func firstLine(s string) string {
	s = strings.TrimSpace(s)
	if i := strings.IndexAny(s, "\r\n"); i >= 0 {
		s = s[:i]
	}
	return strings.TrimSpace(s)
}

// permTextMatches 文本是否包含 hints 里的任一片段（忽略大小写）
func permTextMatches(msg string, hints []string) bool {
	low := strings.ToLower(msg)
	for _, h := range hints {
		if strings.Contains(low, strings.ToLower(h)) {
			return true
		}
	}
	return false
}

// permIO 权限检测循环用到的外部动作，抽出来便于单元测试注入假实现。
type permIO struct {
	probe func() permProbeOutcome
	say   func(text string) error
	wait  func(d time.Duration) error
	logf  func(format string, args ...any)
}

// runPermCheck 权限检测主循环：探测 -> 失败则提示并等待 -> 再探测，直到通过或出错。
func runPermCheck(io permIO) error {
	for attempt := 1; ; attempt++ {
		o := io.probe()
		passed, detail := judgePermProbe(o)
		if o.Dead {
			return fmt.Errorf("权限检测期间连接已断开")
		}
		if passed {
			io.logf("  [权限检测 #%d] 已获取管理员权限（%s）\n", attempt, detail)
			if err := io.say(permGrantedText); err != nil {
				return fmt.Errorf("发送已授权提示失败：%w", err)
			}
			io.logf("  已在游戏内提示已授权，开始导入流程\n")
			return nil
		}
		io.logf("  [权限检测 #%d] 未获取管理员权限（%s）\n", attempt, detail)
		if err := io.say(permDeniedText); err != nil {
			return fmt.Errorf("发送未授权提示失败：%w", err)
		}
		delay := permRetryInterval()
		io.logf("  已在游戏内提示未授权，%s 后重新检测（请为机器人授予管理员权限）...\n", delay)
		if err := io.wait(delay); err != nil {
			return err
		}
	}
}

// probeAdminPermission 执行一次 give @s apple 探测，收集连接 / 回执 / 权限表三个信号。
func (a *App) probeAdminPermission() permProbeOutcome {
	c := a.conn
	if c == nil || c.Dead() {
		return permProbeOutcome{Dead: true}
	}
	msg, ok, hasResult, elapsed := c.SendCommandResult(permProbeCmd, dial.CmdTimeout())
	o := permProbeOutcome{
		Sent:      elapsed > 0, // 编码失败时耗时是 0，说明命令根本没发出去
		Msg:       msg,
		OK:        ok,
		HasResult: hasResult,
	}
	if op, known := c.HasOP(); known {
		o.OPKnown, o.OP = true, op
	}
	if c.Dead() {
		o.Dead = true
	}
	return o
}

// permSay 在游戏内发一条提示（默认走聊天包，不依赖管理员权限）
func (a *App) permSay(text string) error {
	c := a.conn
	if c == nil || c.Dead() {
		return fmt.Errorf("连接已断开")
	}
	if permSayViaCommand {
		return c.SendCommand("say " + text)
	}
	return c.Say(text)
}

// sendWelcomeOnce 进入游戏后先发一次欢迎语；同一进程只发一次，避免 join 重试或重连后重复刷屏。
func (a *App) sendWelcomeOnce() error {
	return a.sendWelcomeOnceWith(a.permSay)
}

// sendWelcomeOnceWith 可注入发言实现的版本（单元测试用）
func (a *App) sendWelcomeOnceWith(say func(string) error) error {
	if a.welcomeSent {
		return nil
	}
	if err := say(permWelcomeText); err != nil {
		return fmt.Errorf("发送欢迎语失败：%w", err)
	}
	a.welcomeSent = true
	fmt.Printf("  已在游戏内发送欢迎语：%s\n", permWelcomeText)
	return nil
}

// waitAdminPermission 管理员权限检测（欢迎语已在更早的步骤发出，这里只做探测循环）。
// 返回 nil 表示权限已确认，可以继续初始化与导入；返回错误表示连接/退出导致中止。
func (a *App) waitAdminPermission() error {
	if a.conn == nil || a.conn.Dead() {
		return fmt.Errorf("进服后连接已断（服务端拒绝或网络中断），请重试")
	}
	fmt.Println("  检测管理员权限（give @s apple）...")
	return runPermCheck(permIO{
		probe: a.probeAdminPermission,
		say:   a.permSay,
		wait:  a.waitPermRetry,
		logf:  func(format string, args ...any) { fmt.Printf(format, args...) },
	})
}

// waitPermRetry 等下一次权限检测。期间每 15 秒报一次剩余时间；
// 进程退出或连接断开（含静默掉线）立刻返回错误，循环随之结束。
func (a *App) waitPermRetry(d time.Duration) error {
	if d < 0 {
		d = 0
	}
	deadline := time.Now().Add(d)
	nextNotice := time.Now().Add(15 * time.Second)
	for {
		if a.quitting.Load() {
			return fmt.Errorf("正在退出，停止权限检测")
		}
		c := a.conn
		if c == nil || c.Dead() {
			return fmt.Errorf("等待授权期间连接已断开")
		}
		left := time.Until(deadline)
		if left <= 0 {
			// 睡醒后再核对一次：服务端静默踢人时 Dead() 不会变 true，只有 IdleFor() 能看出来
			if d >= 30*time.Second {
				if idle := c.IdleFor(); idle > d+45*time.Second {
					return fmt.Errorf("等待授权期间连接已静默 %v，判定已掉线", idle.Round(time.Second))
				}
			}
			return nil
		}
		if now := time.Now(); !now.Before(nextNotice) && left > time.Second {
			fmt.Printf("  等待管理员授权中，约 %d 秒后重新检测...\n", int(left.Seconds()+0.5))
			nextNotice = now.Add(15 * time.Second)
		}
		step := 250 * time.Millisecond
		if left < step {
			step = left
		}
		time.Sleep(step)
	}
}
