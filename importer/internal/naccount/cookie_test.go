package naccount

import (
	"os"
	"path/filepath"
	"strings"
	"testing"
)

// TestParseCookieFieldsJSON 校验 sauth_json 对象与 {"sauth_json": {...}} 包装两种写法
func TestParseCookieFieldsJSON(t *testing.T) {
	cases := []string{
		`{"sdkuid":"sdk-1","sessionid":"sess-1","deviceid":"dev-1","udid":"udid-1","access_token":"x"}`,
		`{"sauth_json":{"sdkuid":"sdk-1","sessionid":"sess-1","deviceid":"dev-1","udid":"udid-1"}}`,
		`{"sauth_json":"{\"sdkuid\":\"sdk-1\",\"sessionid\":\"sess-1\",\"deviceid\":\"dev-1\",\"udid\":\"udid-1\"}"}`,
		`sdkuid=sdk-1; sessionid=sess-1; deviceid=dev-1; udid=udid-1`,
		`sdkuid=sdk-1&sessionid=sess-1&deviceid=dev-1&udid=udid-1`,
	}
	for _, c := range cases {
		cf, err := parseCookieFields(c)
		if err != nil {
			t.Errorf("parseCookieFields(%q) 失败: %v", c, err)
			continue
		}
		if cf.SDKUID != "sdk-1" || cf.SessionID != "sess-1" || cf.DeviceID != "dev-1" || cf.UDID != "udid-1" {
			t.Errorf("parseCookieFields(%q) = %+v", c, cf)
		}
	}
}

// TestParseCookieFieldsFile 支持把 cookie 写进文件后传文件路径
func TestParseCookieFieldsFile(t *testing.T) {
	dir := t.TempDir()
	p := filepath.Join(dir, "sauth.json")
	if err := os.WriteFile(p, []byte("\ufeff"+`{"sdkuid":"a","sessionid":"b","deviceid":"c","udid":"d"}`), 0o600); err != nil {
		t.Fatal(err)
	}
	cf, err := parseCookieFields(p)
	if err != nil {
		t.Fatalf("从文件解析失败: %v", err)
	}
	if cf.SDKUID != "a" || cf.SessionID != "b" || cf.DeviceID != "c" || cf.UDID != "d" {
		t.Errorf("解析结果不对: %+v", cf)
	}
}

// TestParseCookieFieldsMissing 缺字段要明确报出缺哪个
func TestParseCookieFieldsMissing(t *testing.T) {
	_, err := parseCookieFields(`{"sdkuid":"a","sessionid":"b"}`)
	if err == nil {
		t.Fatal("缺 deviceid/udid 应该报错")
	}
	if !strings.Contains(err.Error(), "deviceid") || !strings.Contains(err.Error(), "udid") {
		t.Errorf("错误信息应列出缺失字段: %v", err)
	}
	if _, err := parseCookieFields(""); err == nil {
		t.Error("空 cookie 应该报错")
	}
}

// TestConfigDirEnvOverride NC_CONFIG_DIR 应覆盖默认目录（Worker 隔离凭据用）
func TestConfigDirEnvOverride(t *testing.T) {
	dir := t.TempDir()
	t.Setenv("NC_CONFIG_DIR", dir)
	if got := ConfigDir(); got != dir {
		t.Errorf("ConfigDir() = %q，期望 %q", got, dir)
	}
	t.Setenv("NC_CONFIG_DIR", "")
	if got := ConfigDir(); got == dir {
		t.Errorf("清空 NC_CONFIG_DIR 后不应再返回覆盖目录")
	}
}
