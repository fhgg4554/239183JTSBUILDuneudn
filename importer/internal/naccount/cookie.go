package naccount

// 官方启动器 cookie（sauth_json）登录。
//
// 官方启动器 / 抓包工具导出的 cookie 通常是 sauth_json 对象，关键字段：
//
//	sdkuid      账号的 sdk uid
//	sessionid   mpay 层的会话 token（即 Accounts.MpayToken）
//	deviceid    设备 ID
//	udid        设备 UDID
//
// 有了这四项就能走与账号密码登录相同的后半段：
// uni_sauth（用 sdkuid + sessionid 换 oauth2 access_token）→ pe-authentication
// （换数字 uid + user-token）。不接触账号密码，也不触发短信验证码。

import (
	"encoding/json"
	"fmt"
	"net/url"
	"os"
	"strings"
)

// cookieFields 从 sauth_json / cookie 串里抽出来的四项
type cookieFields struct {
	SDKUID    string
	SessionID string
	DeviceID  string
	UDID      string
}

// parseCookieFields 解析 -cookie 的取值，支持三种写法：
//
//  1. JSON 文件路径（文件内容为 sauth_json 对象，或 {"sauth_json": {...}}）
//  2. 直接给 JSON 字符串（同上）
//  3. key=value; key=value（分号或 & 分隔）的 cookie 串
func parseCookieFields(raw string) (*cookieFields, error) {
	s := strings.TrimSpace(raw)
	if s == "" {
		return nil, fmt.Errorf("cookie 为空")
	}
	var m map[string]any

	looksJSON := strings.HasPrefix(s, "{")
	if !looksJSON {
		// 当文件路径试
		if b, err := os.ReadFile(s); err == nil {
			txt := strings.TrimSpace(string(b))
			txt = strings.TrimPrefix(txt, "\ufeff")
			if strings.HasPrefix(txt, "{") {
				s = txt
				looksJSON = true
			} else {
				// 文件里就是 key=value 串
				return parseCookieKV(txt)
			}
		} else {
			return parseCookieKV(s)
		}
	}
	if looksJSON {
		if err := json.Unmarshal([]byte(s), &m); err != nil {
			return nil, fmt.Errorf("cookie 不是合法 JSON: %w", err)
		}
		// 兼容 {"sauth_json": {...}} 包了一层，或 sauth_json 是字符串
		if inner, ok := m["sauth_json"]; ok {
			switch v := inner.(type) {
			case map[string]any:
				m = v
			case string:
				var m2 map[string]any
				if json.Unmarshal([]byte(v), &m2) == nil {
					m = m2
				}
			}
		}
	} else {
		m = map[string]any{}
	}

	cf := &cookieFields{
		SDKUID:    firstNonEmpty(str(m["sdkuid"]), str(m["sdk_uid"]), str(m["uid"])),
		SessionID: firstNonEmpty(str(m["sessionid"]), str(m["session_id"]), str(m["mpay_token"])),
		DeviceID:  firstNonEmpty(str(m["deviceid"]), str(m["device_id"])),
		UDID:      firstNonEmpty(str(m["udid"]), str(m["device_udid"])),
	}
	if err := cf.check(); err != nil {
		return nil, err
	}
	return cf, nil
}

// parseCookieKV 解析 key=value; key=value 形式的 cookie 串
func parseCookieKV(s string) (*cookieFields, error) {
	m := map[string]string{}
	for _, part := range strings.FieldsFunc(s, func(r rune) bool { return r == ';' || r == '&' || r == '\n' }) {
		part = strings.TrimSpace(part)
		if part == "" {
			continue
		}
		eq := strings.Index(part, "=")
		if eq <= 0 {
			continue
		}
		k := strings.TrimSpace(part[:eq])
		v := strings.TrimSpace(part[eq+1:])
		if dv, err := url.QueryUnescape(v); err == nil {
			v = dv
		}
		m[k] = v
	}
	cf := &cookieFields{
		SDKUID:    firstNonEmpty(m["sdkuid"], m["sdk_uid"], m["uid"]),
		SessionID: firstNonEmpty(m["sessionid"], m["session_id"], m["mpay_token"]),
		DeviceID:  firstNonEmpty(m["deviceid"], m["device_id"]),
		UDID:      firstNonEmpty(m["udid"], m["device_udid"]),
	}
	if err := cf.check(); err != nil {
		return nil, err
	}
	return cf, nil
}

func (cf *cookieFields) check() error {
	var miss []string
	if cf.SDKUID == "" {
		miss = append(miss, "sdkuid")
	}
	if cf.SessionID == "" {
		miss = append(miss, "sessionid")
	}
	if cf.DeviceID == "" {
		miss = append(miss, "deviceid")
	}
	if cf.UDID == "" {
		miss = append(miss, "udid")
	}
	if len(miss) > 0 {
		return fmt.Errorf("cookie 缺少字段：%s（需要官方启动器 sauth_json，含 sdkuid/sessionid/deviceid/udid）", strings.Join(miss, ", "))
	}
	return nil
}

func firstNonEmpty(vals ...string) string {
	for _, v := range vals {
		if strings.TrimSpace(v) != "" {
			return strings.TrimSpace(v)
		}
	}
	return ""
}

// LoginByCookie 用官方启动器 cookie 换取数字 uid + user-token。
//
// raw 可以是文件路径、sauth_json 字符串，或 key=value 形式的 cookie 串。
func LoginByCookie(raw string) (uid, token string, err error) {
	cf, err := parseCookieFields(raw)
	if err != nil {
		return "", "", err
	}
	acc := &Accounts{
		SDKUID:    cf.SDKUID,
		MpayToken: cf.SessionID,
		DeviceID:  cf.DeviceID,
		UDID:      cf.UDID,
	}
	uid, token, err = Exchange(acc)
	if err != nil {
		return "", "", err
	}
	return uid, token, nil
}
