// JTS Build Worker：Web 平台（jts-build-web）的任务执行器。
//
// 作用：网站跑在虚拟主机上没法直接运行导入器，所以由 Worker（放在能运行
// jtsbuild 的 Windows 电脑上）轮询网站 API，领取两类任务：
//
//	解析任务：下载用户上传的建筑文件 -> jtsbuild count -json -> 回传方块数
//	导入任务：下载文件 -> jtsbuild -c <@大厅/#租赁服> -load 文件@x,y,z -> 回传结果
//
// 用法：
//
//	jtsworker -api https://你的站点/jts -key <管理后台拿到的 Worker Key>
//	jtsworker -api http://127.0.0.1:8080 -key xxx -once
//	jtsworker -api https://你的站点 -key xxx -drain -idle 15s   （处理完队列自动退出，供 GitHub Actions 使用）
//
// 机器人凭据（管理后台「机器人管理」里填的）支持三种：
//
//	token    -> jtsbuild -uid <uid> -token <user-token>
//	password -> jtsbuild -u <账号> -P <密码>
//	cookie   -> jtsbuild -cookie <临时文件>（官方启动器 sauth_json）
package main

import (
	"bytes"
	"context"
	"crypto/aes"
	"crypto/cipher"
	"encoding/hex"
	"encoding/json"
	"errors"
	"flag"
	"fmt"
	"io"
	"net/http"
	"net/url"
	"os"
	"os/exec"
	"path/filepath"
	"regexp"
	"runtime"
	"strconv"
	"strings"
	"sync"
	"time"
)

// Worker 版本
const workerVersion = "1.1.5"

// apiResp 轮询接口的返回
type apiResp struct {
	OK     bool         `json:"ok"`
	Error  string       `json:"error"`
	Parse  []parseTask  `json:"parse"`
	Import []importTask `json:"import"`
	Checks []checkTask  `json:"checks"`
}

// checkTask 账号可用性检查（管理后台新建机器人 / 点击「检查」后由平台派发）
type checkTask struct {
	BotID    int    `json:"bot_id"`
	Name     string `json:"name"`
	Method   string `json:"method"`
	UID      string `json:"uid"`
	Token    string `json:"token"`
	Account  string `json:"account"`
	Password string `json:"password"`
	Cookie   string `json:"cookie"`
}

type parseTask struct {
	ID       int    `json:"id"`
	URL      string `json:"url"`
	Filename string `json:"filename"`
}

type botInfo struct {
	ID       int    `json:"id"`
	Name     string `json:"name"`
	Method   string `json:"method"`
	UID      string `json:"uid"`
	Token    string `json:"token"`
	Account  string `json:"account"`
	Password string `json:"password"`
	Cookie   string `json:"cookie"`
}

type importTask struct {
	ID       int     `json:"id"`
	URL      string  `json:"url"`
	Filename string  `json:"filename"`
	Target   string  `json:"target"` // @房间号 或 #8位服号
	Password string  `json:"password"`
	X        int     `json:"x"`
	Y        int     `json:"y"`
	Z        int     `json:"z"`
	Blocks   int64   `json:"blocks"`
	UserID   int     `json:"user_id"`
	Bot      botInfo `json:"bot"`
}

// countResult 与 jtsbuild count -json 输出一致
type countResult struct {
	OK     bool   `json:"ok"`
	Blocks int64  `json:"blocks"`
	Width  int    `json:"width"`
	Height int    `json:"height"`
	Length int    `json:"length"`
	Format string `json:"format"`
	Error  string `json:"error"`
	// Preview 建筑缩略预览（jtsbuild count -preview 输出，原样回传给平台）
	Preview interface{} `json:"preview,omitempty"`
}

// worker 运行配置
type worker struct {
	apiBase string
	key     string
	jtsBin  string
	workDir string
	name    string
	timeout time.Duration
	http    *http.Client
	mu      sync.Mutex
	cookies map[string]string // host -> ByetHost 系 JS 挑战解出的 __test Cookie
}

func main() {
	apiBase := flag.String("api", "", "平台地址，例如 https://example.com/jts 或 http://127.0.0.1:8080")
	key := flag.String("key", "", "Worker Key（管理后台 -> 系统设置 里查看/重置）")
	jtsBin := flag.String("jts", "", "jtsbuild 可执行文件路径（默认：与 jtsworker 同目录的 jtsbuild.exe）")
	workDir := flag.String("work", "", "工作目录（默认：系统临时目录/jtsworker）")
	name := flag.String("name", "", "Worker 名称（默认主机名）")
	interval := flag.Duration("interval", 5*time.Second, "轮询间隔")
	once := flag.Bool("once", false, "只轮询执行一轮就退出（调试用）")
	drain := flag.Bool("drain", false, "一次性模式：连续空闲达到 -idle 时长后自动退出（GitHub Actions 等场景使用）")
	idle := flag.Duration("idle", 15*time.Second, "配合 -drain：连续空闲这么久没有任务就退出")
	timeout := flag.Duration("timeout", 3*time.Hour, "单个导入任务的最长运行时间")
	flag.Usage = usage
	flag.Parse()

	if *apiBase == "" || *key == "" {
		usage()
		os.Exit(2)
	}
	bin := resolveJTSBin(*jtsBin)
	wd := *workDir
	if wd == "" {
		wd = filepath.Join(os.TempDir(), "jtsworker")
	}
	_ = os.MkdirAll(wd, 0o755)
	wname := *name
	if wname == "" {
		wname, _ = os.Hostname()
	}
	w := &worker{
		apiBase: normalizeAPI(*apiBase),
		key:     *key,
		jtsBin:  bin,
		workDir: wd,
		name:    wname,
		timeout: *timeout,
		http:    &http.Client{Timeout: 30 * time.Second},
	}
	logf("JTS Build Worker %s 启动", workerVersion)
	logf("平台：%s", w.apiBase)
	logf("导入器：%s", w.jtsBin)
	logf("工作目录：%s", w.workDir)
	if *drain {
		logf("一次性模式（-drain）：连续空闲 %v 后自动退出", *idle)
	}
	if _, err := os.Stat(w.jtsBin); err != nil {
		logf("警告：找不到 jtsbuild 可执行文件（%s），解析/导入任务会失败；请用 -jts 指定路径", w.jtsBin)
	}

	lastWork := time.Now()
	for {
		n, err := w.tick()
		if err != nil {
			logf("轮询失败：%v", err)
		}
		if *once {
			return
		}
		if n == 0 {
			if *drain && time.Since(lastWork) >= *idle {
				logf("已连续空闲 %v 没有新任务，退出", time.Since(lastWork).Round(time.Second))
				return
			}
			time.Sleep(*interval)
		} else {
			// 刚干完活，马上再看看有没有新任务
			lastWork = time.Now()
			time.Sleep(500 * time.Millisecond)
		}
	}
}

func usage() {
	fmt.Fprintf(os.Stderr, `JTS Build Worker %s -- 平台任务执行器

用法：
  jtsworker -api <平台地址> -key <Worker Key> [选项]

选项：
  -api      平台地址（https://站点/jts 或 http://127.0.0.1:8080）
  -key      管理后台 -> 系统设置 里的 Worker Key
  -jts      jtsbuild 可执行文件路径（默认同目录）
  -work     工作目录（默认 %%TEMP%%\jtsworker）
  -name     Worker 名称（默认主机名）
  -interval 轮询间隔（默认 5s）
  -once     只跑一轮就退出（调试）
  -drain    一次性模式：连续空闲达到 -idle 后自动退出（GitHub Actions 用）
  -idle     配合 -drain：连续空闲多久退出（默认 15s）
  -timeout  单个导入任务超时（默认 3h）
`, workerVersion)
}

// normalizeAPI 把用户给的地址收敛成「不含 api.php 的站点根」
func normalizeAPI(s string) string {
	s = strings.TrimRight(strings.TrimSpace(s), "/")
	s = strings.TrimSuffix(s, "/api.php")
	return s
}

// defaultJTSBin 与 worker 同目录的 jtsbuild（返回绝对路径）
func defaultJTSBin() string {
	name := "jtsbuild"
	if runtime.GOOS == "windows" {
		name += ".exe"
	}
	exe, err := os.Executable()
	if err == nil {
		if abs, aerr := filepath.Abs(exe); aerr == nil {
			exe = abs
		}
		if real, rerr := filepath.EvalSymlinks(exe); rerr == nil {
			exe = real
		}
		p := filepath.Join(filepath.Dir(exe), name)
		if _, serr := os.Stat(p); serr == nil {
			return p
		}
	}
	// 开发环境 / 单独放在 PATH 里：退回 PATH 查找
	if p, lerr := exec.LookPath(name); lerr == nil {
		if abs, aerr := filepath.Abs(p); aerr == nil {
			return abs
		}
		return p
	}
	return name
}

// resolveJTSBin 把 -jts 的值收敛成绝对路径（或 PATH 里能找到的裸命令名）。
//
// 为什么必须转绝对路径：runImport 会把子进程的工作目录切到任务下载目录
// （cmd.Dir = 任务目录）。如果这里留着相对路径 —— 例如 GitHub Actions 里传的
// -jts ./bin/jtsbuild —— 子进程就会按任务目录去找 ./bin/jtsbuild，于是报：
//
//	fork/exec ./bin/jtsbuild: no such file or directory
//
// 所以要在 Worker 启动时、当前目录还是启动目录时就把相对路径转成绝对路径。
func resolveJTSBin(bin string) string {
	bin = strings.TrimSpace(bin)
	if bin == "" {
		return defaultJTSBin()
	}
	if filepath.IsAbs(bin) {
		return bin
	}
	// 带路径分隔符的相对路径（./bin/jtsbuild、..\bin\jtsbuild.exe 等）：
	// 按 Worker 启动时的当前目录转绝对路径
	if strings.ContainsAny(bin, `/\`) {
		if abs, err := filepath.Abs(bin); err == nil {
			return abs
		}
		return bin
	}
	// 裸命令名（jtsbuild）：按 PATH 查找
	if p, err := exec.LookPath(bin); err == nil {
		if abs, aerr := filepath.Abs(p); aerr == nil {
			return abs
		}
		return p
	}
	return bin
}

func logf(format string, args ...interface{}) {
	fmt.Printf("%s %s\n", time.Now().Format("15:04:05"), fmt.Sprintf(format, args...))
}

func (w *worker) endpoint(action string) string {
	return w.apiBase + "/api.php?action=" + url.QueryEscape(action)
}

// ByetHost / iFastNet 免费主机（gt.tc、byethost、InfinityFree 等）会对没有 Cookie 的请求返回
// 一个 JS 挑战页：页面用 slowAES.decrypt(c, 2, a, b) 解出 Cookie "__test" 后刷新页面。
// 浏览器会自动执行；Worker 没有 JS 引擎，这里直接用 AES-128-CBC 解出来并带上 Cookie 重发，
// 否则 API 调用拿到的是 HTML 挑战页而不是 JSON。
var byetChallengeRe = regexp.MustCompile(`a=toNumbers\("([0-9a-fA-F]+)"\),b=toNumbers\("([0-9a-fA-F]+)"\),c=toNumbers\("([0-9a-fA-F]+)"\)`)

// solveByetChallenge 从挑战页里解出 __test Cookie 的十六进制值
func solveByetChallenge(html string) (string, bool) {
	m := byetChallengeRe.FindStringSubmatch(html)
	if m == nil {
		return "", false
	}
	key, e1 := hex.DecodeString(m[1])
	iv, e2 := hex.DecodeString(m[2])
	ct, e3 := hex.DecodeString(m[3])
	if e1 != nil || e2 != nil || e3 != nil || len(key) != 16 || len(iv) != 16 || len(ct) == 0 || len(ct)%16 != 0 {
		return "", false
	}
	block, err := aes.NewCipher(key)
	if err != nil {
		return "", false
	}
	out := make([]byte, len(ct))
	cipher.NewCBCDecrypter(block, iv).CryptBlocks(out, ct)
	return hex.EncodeToString(out), true
}

func (w *worker) cookieFor(host string) string {
	w.mu.Lock()
	defer w.mu.Unlock()
	if w.cookies == nil {
		return ""
	}
	return w.cookies[host]
}

func (w *worker) setCookie(host, val string) {
	w.mu.Lock()
	defer w.mu.Unlock()
	if w.cookies == nil {
		w.cookies = map[string]string{}
	}
	w.cookies[host] = val
}

// doHTTP 发送请求；若命中 ByetHost 系 JS 挑战页，解出 __test Cookie 后自动重试（最多 3 次）。
// body 为请求体（可为 nil）；每次重试会用同一份 body 重新构造请求体。
// 注意：ByetHost 的前台 openresty 会直接 403 掉 Go 默认的 User-Agent（Go-http-client/...），
// 所以这里统一带一个普通客户端 UA。
func (w *worker) doHTTP(c *http.Client, req *http.Request, body []byte) (*http.Response, error) {
	host := req.URL.Host
	if req.Header.Get("User-Agent") == "" {
		req.Header.Set("User-Agent", "JTSBuild-Worker/"+workerVersion)
	}
	for attempt := 0; attempt < 3; attempt++ {
		if body != nil {
			req.Body = io.NopCloser(bytes.NewReader(body))
			req.ContentLength = int64(len(body))
		}
		if req.Header.Get("Cookie") == "" {
			if ck := w.cookieFor(host); ck != "" {
				req.Header.Set("Cookie", "__test="+ck)
			}
		}
		resp, err := c.Do(req)
		if err != nil {
			return nil, err
		}
		ct := strings.ToLower(resp.Header.Get("Content-Type"))
		if resp.StatusCode != 200 || !strings.Contains(ct, "text/html") {
			return resp, nil
		}
		peek, _ := io.ReadAll(io.LimitReader(resp.Body, 64<<10))
		tok, ok := solveByetChallenge(string(peek))
		if !ok {
			// 不是挑战页：把已读部分接回 body，交给调用方
			resp.Body = io.NopCloser(io.MultiReader(bytes.NewReader(peek), resp.Body))
			return resp, nil
		}
		resp.Body.Close()
		w.setCookie(host, tok)
		req.Header.Set("Cookie", "__test="+tok)
		logf("主机 JS 挑战已通过（%s，__test Cookie 已更新）", host)
	}
	return nil, errors.New("主机的 JS 挑战页未能通过")
}

// postJSON 调平台 API（带 Worker Key）
func (w *worker) postJSON(action string, payload interface{}, out interface{}) error {
	body, _ := json.Marshal(payload)
	req, err := http.NewRequest(http.MethodPost, w.endpoint(action), bytes.NewReader(body))
	if err != nil {
		return err
	}
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("X-Worker-Key", w.key)
	resp, err := w.doHTTP(w.http, req, body)
	if err != nil {
		return err
	}
	defer resp.Body.Close()
	raw, _ := io.ReadAll(io.LimitReader(resp.Body, 4<<20))
	if resp.StatusCode != 200 {
		return fmt.Errorf("HTTP %d: %s", resp.StatusCode, strings.TrimSpace(string(raw)))
	}
	if err := json.Unmarshal(raw, out); err != nil {
		return fmt.Errorf("响应不是 JSON: %s", trimStr(string(raw), 200))
	}
	return nil
}

// tick 轮询一轮，返回处理的任务数
func (w *worker) tick() (int, error) {
	var resp apiResp
	if err := w.postJSON("poll", map[string]interface{}{"worker": w.name, "version": workerVersion}, &resp); err != nil {
		return 0, err
	}
	if !resp.OK {
		return 0, errors.New(resp.Error)
	}
	n := 0
	for _, pt := range resp.Parse {
		n++
		w.handleParse(pt)
	}
	for _, it := range resp.Import {
		n++
		w.handleImport(it)
	}
	for _, ck := range resp.Checks {
		n++
		w.handleCheck(ck)
	}
	return n, nil
}

// download 把任务文件下载到 workDir，保留原始文件名（mcworld 的区域信息在文件名里）
func (w *worker) download(taskID int, fileURL, filename string) (string, func(), error) {
	dir := filepath.Join(w.workDir, "task_"+strconv.Itoa(taskID)+"_"+strconv.FormatInt(time.Now().UnixNano(), 36))
	if err := os.MkdirAll(dir, 0o755); err != nil {
		return "", func() {}, err
	}
	cleanup := func() { _ = os.RemoveAll(dir) }
	name := safeFilename(filename)
	if name == "" {
		name = "upload.bin"
	}
	dst := filepath.Join(dir, name)

	client := &http.Client{Timeout: 0} // 大文件下载不设总超时
	req, err := http.NewRequest(http.MethodGet, fileURL, nil)
	if err != nil {
		cleanup()
		return "", func() {}, err
	}
	req.Header.Set("X-Worker-Key", w.key)
	resp, err := w.doHTTP(client, req, nil)
	if err != nil {
		cleanup()
		return "", func() {}, err
	}
	defer resp.Body.Close()
	if resp.StatusCode != 200 {
		raw, _ := io.ReadAll(io.LimitReader(resp.Body, 512))
		cleanup()
		return "", func() {}, fmt.Errorf("下载失败 HTTP %d: %s", resp.StatusCode, strings.TrimSpace(string(raw)))
	}
	f, err := os.Create(dst)
	if err != nil {
		cleanup()
		return "", func() {}, err
	}
	if _, err := io.Copy(f, resp.Body); err != nil {
		f.Close()
		cleanup()
		return "", func() {}, err
	}
	f.Close()
	return dst, cleanup, nil
}

// safeFilename 文件名只保留基础名，去掉路径分隔符与控制字符
func safeFilename(s string) string {
	s = strings.ReplaceAll(s, "\\", "/")
	if i := strings.LastIndex(s, "/"); i >= 0 {
		s = s[i+1:]
	}
	s = strings.Map(func(r rune) rune {
		if r < 32 || r == 127 {
			return -1
		}
		return r
	}, s)
	s = strings.TrimSpace(s)
	if s == "." || s == ".." {
		return ""
	}
	return s
}

func trimStr(s string, n int) string {
	s = strings.TrimSpace(s)
	if len(s) > n {
		return s[:n] + "..."
	}
	return s
}

// handleParse 解析任务：jtsbuild count -json
func (w *worker) handleParse(pt parseTask) {
	logf("收到解析任务 #%d：%s", pt.ID, pt.Filename)
	res := countResult{Error: "未知错误"}
	file, cleanup, err := w.download(pt.ID, pt.URL, pt.Filename)
	if err != nil {
		res.Error = err.Error()
	} else {
		defer cleanup()
		res = w.runCount(file)
	}
	payload := map[string]interface{}{
		"id": pt.ID, "ok": res.OK, "blocks": res.Blocks,
		"width": res.Width, "height": res.Height, "length": res.Length,
		"format": res.Format, "error": res.Error,
	}
	if res.OK && res.Preview != nil {
		payload["preview"] = res.Preview
	}
	var out map[string]interface{}
	if err := w.postJSON("parse_result", payload, &out); err != nil {
		logf("回传解析结果失败 #%d：%v", pt.ID, err)
		return
	}
	if res.OK {
		logf("解析任务 #%d 完成：%d 方块（%dx%dx%d）", pt.ID, res.Blocks, res.Width, res.Height, res.Length)
	} else {
		logf("解析任务 #%d 失败：%s", pt.ID, res.Error)
	}
}

// runCount 调 jtsbuild count -json 并解析输出
func (w *worker) runCount(file string) countResult {
	ctx, cancel := context.WithTimeout(context.Background(), 10*time.Minute)
	defer cancel()
	cmd := exec.CommandContext(ctx, w.jtsBin, "count", "-json", "-preview", "96", file)
	var stdout, stderr bytes.Buffer
	cmd.Stdout = &stdout
	cmd.Stderr = &stderr
	err := cmd.Run()
	out := strings.TrimSpace(stdout.String())
	// 取最后一行 JSON（前面可能有横幅/杂项输出）
	line := out
	if i := strings.LastIndex(out, "\n"); i >= 0 {
		line = strings.TrimSpace(out[i+1:])
	}
	var res countResult
	if jerr := json.Unmarshal([]byte(line), &res); jerr == nil {
		if err != nil && res.OK {
			res.OK = false
			res.Error = fmt.Sprintf("jtsbuild 退出异常: %v", err)
		}
		if !res.OK && res.Error == "" {
			res.Error = strings.TrimSpace(stderr.String())
			if res.Error == "" {
				res.Error = fmt.Sprintf("解析失败（退出码 %v）", err)
			}
		}
		return res
	}
	return countResult{Error: fmt.Sprintf("调用 jtsbuild count 失败: %v %s", err, trimStr(stderr.String(), 300))}
}

// 日志里出现这些表示导入成功
var successMarkers = []string{"导入完成", "load1 完成", "整份导入完成"}

// 非交互信号（与 jtsbuild 的 ActionMarker 一致）：导入器遇到「需要你操作」时
// 不阻塞等回车，而是打印一行 @@JTS_ACTION@@ {JSON} 并以专用退出码退出
const actionMarker = "@@JTS_ACTION@@"

type actionSignal struct {
	Kind    string `json:"kind"`    // verify | action
	Title   string `json:"title"`   // 提示标题
	Message string `json:"message"` // 说明 / 原因
}

// parseActionSignal 从导入器输出里找非交互信号
func parseActionSignal(logText string) (*actionSignal, bool) {
	i := strings.LastIndex(logText, actionMarker)
	if i < 0 {
		return nil, false
	}
	rest := strings.TrimSpace(logText[i+len(actionMarker):])
	if j := strings.IndexByte(rest, '\n'); j >= 0 {
		rest = rest[:j]
	}
	var sig actionSignal
	if json.Unmarshal([]byte(strings.TrimSpace(rest)), &sig) != nil || sig.Kind == "" {
		return nil, false
	}
	return &sig, true
}

// 进度条里形如「 45.3%」的百分比
var progressRe = regexp.MustCompile(`(\d{1,3}(?:\.\d+)?)\s*%`)

// handleImport 导入任务：jtsbuild -c <目标> -load 文件@x,y,z
func (w *worker) handleImport(it importTask) {
	logf("收到导入任务 #%d：%s -> %s（机器人 %s）", it.ID, it.Filename, it.Target, it.Bot.Name)
	ok, message, logText, needVerify := w.runImport(it)
	payload := map[string]interface{}{
		"id": it.ID, "ok": ok, "message": message, "log": logText, "need_verify": needVerify,
	}
	var out map[string]interface{}
	if err := w.postJSON("result", payload, &out); err != nil {
		logf("回传导入结果失败 #%d：%v", it.ID, err)
		return
	}
	if ok {
		logf("导入任务 #%d 成功", it.ID)
	} else {
		logf("导入任务 #%d 失败：%s", it.ID, message)
	}
}

func (w *worker) runImport(it importTask) (bool, string, string, bool) {
	file, cleanup, err := w.download(it.ID, it.URL, it.Filename)
	if err != nil {
		return false, "下载文件失败：" + err.Error(), "", false
	}
	defer cleanup()

	dir := filepath.Dir(file)
	args := buildImportArgs(it, file)
	// 每个任务独立的凭据/断点目录，避免多个机器人互相覆盖
	cfgDir := filepath.Join(dir, "config")
	_ = os.MkdirAll(cfgDir, 0o755)

	ctx, cancel := context.WithTimeout(context.Background(), w.timeout)
	defer cancel()
	cmd := exec.CommandContext(ctx, w.jtsBin, args...)
	cmd.Dir = dir
	cmd.Env = append(os.Environ(),
		"NC_CONFIG_DIR="+cfgDir,
		"NC_BANNER=short",
		"NC_NONINTERACTIVE=1",
	)
	var buf lockedBuffer
	cmd.Stdout = &buf
	cmd.Stderr = &buf
	logf("执行：%s %s", filepath.Base(w.jtsBin), strings.Join(maskArgs(args), " "))
	err = cmd.Run()
	logText := buf.String()
	tail := logText
	if len(tail) > 6000 {
		tail = tail[len(tail)-6000:]
	}
	if sig, ok := parseActionSignal(logText); ok {
		if sig.Kind == "verify" {
			return false, "账号需要完成安全验证：请在官方客户端或网页登录一次该账号完成验证，然后在管理后台点击「检查」", tail, true
		}
		msg := "需要人工处理：" + sig.Title
		if sig.Message != "" {
			msg += "（" + sig.Message + "）"
		}
		return false, msg, tail, false
	}
	if ctx.Err() == context.DeadlineExceeded {
		return false, fmt.Sprintf("导入超时（超过 %v）", w.timeout), tail, false
	}
	if err != nil {
		return false, fmt.Sprintf("导入器退出异常：%v", err), tail, false
	}
	if !containsAny(logText, successMarkers) {
		// 导入器 -load 遇到错误只打印一行然后正常退出（退出码仍是 0），必须看输出判定
		msg := "导入未完成"
		if line := firstErrorLine(logText); line != "" {
			msg = line
		}
		return false, msg, tail, false
	}
	return true, "导入完成", tail, false
}

// buildImportArgs 组装 jtsbuild 参数
func buildImportArgs(it importTask, file string) []string {
	args := []string{
		"-noninteractive",
		"-c", it.Target,
		"-p", it.Password,
		"-load", fmt.Sprintf("%s@%d,%d,%d", file, it.X, it.Y, it.Z),
	}
	switch strings.ToLower(strings.TrimSpace(it.Bot.Method)) {
	case "cookie":
		// cookie 写成文件传给 -cookie；写在工作目录里，任务结束随目录清理
		cf := filepath.Join(filepath.Dir(file), "cookie.json")
		_ = os.WriteFile(cf, []byte(it.Bot.Cookie), 0o600)
		args = append(args, "-cookie", cf)
	case "password":
		args = append(args, "-u", it.Bot.Account, "-P", it.Bot.Password)
	default: // token
		args = append(args, "-uid", it.Bot.UID, "-token", it.Bot.Token)
	}
	return args
}

// botCheckResult 与 jtsbuild check -json 输出一致
type botCheckResult struct {
	OK         bool   `json:"ok"`
	NeedVerify bool   `json:"need_verify"`
	Method     string `json:"method"`
	UID        string `json:"uid"`
	Name       string `json:"name"`
	Message    string `json:"message"`
	Error      string `json:"error"`
}

// handleCheck 账号可用性检查：jtsbuild check -json ...
func (w *worker) handleCheck(ck checkTask) {
	logf("收到账号检查 #%d：%s（%s）", ck.BotID, ck.Name, ck.Method)
	res := w.runCheck(ck)
	msg := res.Message
	if !res.OK {
		if res.Error != "" {
			msg = res.Error
		} else if msg == "" {
			msg = "检查失败"
		}
	}
	payload := map[string]interface{}{
		"bot_id": ck.BotID, "ok": res.OK, "need_verify": res.NeedVerify, "message": msg,
	}
	var out map[string]interface{}
	if err := w.postJSON("bot_check_result", payload, &out); err != nil {
		logf("回传检查结果失败 #%d：%v", ck.BotID, err)
		return
	}
	if res.OK {
		logf("账号检查 #%d 通过：%s", ck.BotID, msg)
	} else if res.NeedVerify {
		logf("账号检查 #%d：需要完成安全验证（%s）", ck.BotID, msg)
	} else {
		logf("账号检查 #%d 未通过：%s", ck.BotID, msg)
	}
}

func (w *worker) runCheck(ck checkTask) botCheckResult {
	dir := filepath.Join(w.workDir, "check_"+strconv.Itoa(ck.BotID)+"_"+strconv.FormatInt(time.Now().UnixNano(), 36))
	if err := os.MkdirAll(dir, 0o755); err != nil {
		return botCheckResult{Error: "创建检查目录失败：" + err.Error()}
	}
	defer os.RemoveAll(dir)
	args := []string{"check", "-json"}
	switch strings.ToLower(strings.TrimSpace(ck.Method)) {
	case "cookie":
		cf := filepath.Join(dir, "cookie.json")
		if wperr := os.WriteFile(cf, []byte(ck.Cookie), 0o600); wperr != nil {
			return botCheckResult{Error: "写入 cookie 临时文件失败：" + wperr.Error()}
		}
		args = append(args, "-cookie", cf)
	case "password":
		args = append(args, "-u", ck.Account, "-P", ck.Password)
	default: // token
		args = append(args, "-uid", ck.UID, "-token", ck.Token)
	}
	ctx, cancel := context.WithTimeout(context.Background(), 2*time.Minute)
	defer cancel()
	cmd := exec.CommandContext(ctx, w.jtsBin, args...)
	cmd.Dir = dir
	cmd.Env = append(os.Environ(), "NC_NONINTERACTIVE=1", "NC_BANNER=short")
	var stdout, stderr bytes.Buffer
	cmd.Stdout = &stdout
	cmd.Stderr = &stderr
	logf("执行检查：%s %s", filepath.Base(w.jtsBin), strings.Join(maskArgs(args), " "))
	err := cmd.Run()
	if ctx.Err() == context.DeadlineExceeded {
		return botCheckResult{Error: "检查超时（超过 2 分钟）"}
	}
	out := strings.TrimSpace(stdout.String())
	line := out
	if i := strings.LastIndex(out, "\n"); i >= 0 {
		line = strings.TrimSpace(out[i+1:])
	}
	var res botCheckResult
	if json.Unmarshal([]byte(line), &res) == nil && (res.OK || res.NeedVerify || res.Error != "" || res.Message != "") {
		if !res.OK && res.Error == "" {
			res.Error = strings.TrimSpace(stderr.String())
			if res.Error == "" {
				res.Error = fmt.Sprintf("检查失败（退出码 %v）", err)
			}
		}
		return res
	}
	msg := strings.TrimSpace(stderr.String())
	if msg == "" {
		msg = fmt.Sprintf("调用 jtsbuild check 失败: %v %s", err, trimStr(out, 300))
	}
	return botCheckResult{Error: msg}
}

// maskArgs 日志里不打印密码/token/cookie
func maskArgs(args []string) []string {
	out := make([]string, len(args))
	copy(out, args)
	for i := 0; i < len(out)-1; i++ {
		switch out[i] {
		case "-P", "-token", "-cookie", "-p":
			out[i+1] = "***"
		}
	}
	return out
}

func containsAny(s string, subs []string) bool {
	for _, sub := range subs {
		if strings.Contains(s, sub) {
			return true
		}
	}
	return false
}

// firstErrorLine 从输出里找第一条像错误的行（解析失败/连接失败/...）
func firstErrorLine(logText string) string {
	for _, line := range strings.Split(logText, "\n") {
		line = strings.TrimSpace(line)
		if line == "" {
			continue
		}
		if strings.Contains(line, "失败") || strings.Contains(line, "错误") || strings.Contains(line, "error") {
			return trimStr(line, 200)
		}
	}
	return ""
}

// lockedBuffer 并发安全输出缓冲
type lockedBuffer struct {
	mu  sync.Mutex
	buf bytes.Buffer
}

func (b *lockedBuffer) Write(p []byte) (int, error) {
	b.mu.Lock()
	defer b.mu.Unlock()
	return b.buf.Write(p)
}

func (b *lockedBuffer) String() string {
	b.mu.Lock()
	defer b.mu.Unlock()
	return b.buf.String()
}
