package naccount

import (
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"net/http/httptest"
	"strings"
	"sync"
	"testing"
)

const lobbyTestRoomID = "4619956744566574402"

// withLobbyServer 启动本地假网关，并在测试结束后还原全局变量。
func withLobbyServer(t *testing.T, h http.HandlerFunc) *httptest.Server {
	t.Helper()
	srv := httptest.NewServer(h)
	oldGW, oldAuth, oldLink := lobbyGatewayBase, authBaseURL, ensureLinkSessionFn
	lobbyGatewayBase = srv.URL
	authBaseURL = srv.URL
	ensureLinkSessionFn = func(uid, token string) error { return nil }
	t.Cleanup(func() {
		lobbyGatewayBase, authBaseURL, ensureLinkSessionFn = oldGW, oldAuth, oldLink
		srv.Close()
	})
	return srv
}

// TestLobbyEnterNineteenDigit 19 位房间号直接使用（不搜索），并验证 501 重购重试
func TestLobbyEnterNineteenDigit(t *testing.T) {
	var mu sync.Mutex
	calls := map[string]int{}
	enterAttempt := 0
	withLobbyServer(t, func(w http.ResponseWriter, r *http.Request) {
		raw, _ := io.ReadAll(r.Body)
		body := string(raw)
		mu.Lock()
		calls[r.URL.Path]++
		mu.Unlock()
		switch r.URL.Path {
		case "/online-lobby-room/get":
			if !strings.Contains(body, lobbyTestRoomID) {
				t.Errorf("room/get 请求体没带房间号: %s", body)
			}
			fmt.Fprint(w, `{"code":0,"entity":{"res_id":"res-123","room_name":"建筑测试房"}}`)
		case "/pe-purchase-item/":
			if ua := r.Header.Get("User-Agent"); ua != lobbyPurchaseUA {
				t.Errorf("购买接口 UA = %q，期望 %q", ua, lobbyPurchaseUA)
			}
			if !strings.Contains(body, `"buy_path":"商城:res-123"`) || !strings.Contains(body, `"item_id":"res-123"`) {
				t.Errorf("购买请求体不对: %s", body)
			}
			fmt.Fprint(w, `{"code":0}`)
		case "/online-lobby-room-enter/":
			enterAttempt++
			if !strings.Contains(body, `"password":"pwd123"`) {
				t.Errorf("enter 请求体没带密码: %s", body)
			}
			if !strings.Contains(body, lobbyTestRoomID) {
				t.Errorf("enter 请求体没带房间号: %s", body)
			}
			if enterAttempt == 1 {
				fmt.Fprint(w, `{"code":501,"message":"need purchase"}`)
				return
			}
			fmt.Fprint(w, `{"code":0,"message":"ok"}`)
		case "/online-lobby-game-enter":
			fmt.Fprint(w, `{"code":0,"entity":{"server_host":"1.2.3.4","server_port":19132,"cmcc_server_host":"5.6.7.8","cmcc_server_port":19133}}`)
		default:
			t.Errorf("意外的接口调用: %s", r.URL.Path)
			http.NotFound(w, r)
		}
	})

	res, err := LobbyEnter(lobbyTestRoomID, "10001", "tok", "pwd123")
	if err != nil {
		t.Fatalf("LobbyEnter 失败: %v", err)
	}
	if res.RoomID != lobbyTestRoomID {
		t.Errorf("RoomID = %q，期望 %q", res.RoomID, lobbyTestRoomID)
	}
	if res.ResID != "res-123" || res.RoomName != "建筑测试房" {
		t.Errorf("房间信息不对: %+v", res)
	}
	if res.Host != "1.2.3.4" || res.Port != 19132 {
		t.Errorf("地址不对: %s:%d", res.Host, res.Port)
	}
	if calls["/online-lobby-room/query/search-by-name-v2"] != 0 {
		t.Errorf("19 位房间号不应搜索，实际调用 %d 次", calls["/online-lobby-room/query/search-by-name-v2"])
	}
	if enterAttempt != 2 {
		t.Errorf("501 后应重试进房，实际尝试 %d 次", enterAttempt)
	}
	if calls["/pe-purchase-item/"] != 2 {
		t.Errorf("应购买 2 次（初次 + 501 后重购），实际 %d 次", calls["/pe-purchase-item/"])
	}
}

// TestLobbyEnterSearchAndCMCC 3～10 位房间号先搜索（19 位真实 room_id 用 JSON 数字返回，验证精度不丢），
// 且只有移动线路时降级到 cmcc_server_*
func TestLobbyEnterSearchAndCMCC(t *testing.T) {
	const searchedRoomID = "4619956744566574403"
	withLobbyServer(t, func(w http.ResponseWriter, r *http.Request) {
		raw, _ := io.ReadAll(r.Body)
		body := string(raw)
		switch r.URL.Path {
		case "/online-lobby-room/query/search-by-name-v2":
			if !strings.Contains(body, `"keyword":"123456"`) {
				t.Errorf("搜索关键词不对（应为输入的房间号）: %s", body)
			}
			// room_id 故意写成 JSON 数字（19 位），经过 float64 会被四舍五入
			fmt.Fprintf(w, `{"code":0,"entities":[{"room_id":%s,"name":"我的建筑房"}]}`, searchedRoomID)
		case "/online-lobby-room/get":
			if !strings.Contains(body, searchedRoomID) {
				t.Errorf("get 没拿到精确房间号，可能是 float64 精度丢失: %s", body)
			}
			fmt.Fprint(w, `{"code":0,"entity":{"res_id":"res-999","room_name":"我的建筑房"}}`)
		case "/pe-purchase-item/":
			fmt.Fprint(w, `{"code":44}`) // 已拥有也算成功
		case "/online-lobby-room-enter/":
			fmt.Fprint(w, `{"code":0}`)
		case "/online-lobby-game-enter":
			fmt.Fprint(w, `{"code":0,"entity":{"cmcc_server_host":"10.0.0.1","cmcc_server_port":19134}}`)
		default:
			t.Errorf("意外的接口调用: %s", r.URL.Path)
			http.NotFound(w, r)
		}
	})

	res, err := LobbyEnter("123456", "10001", "tok", "")
	if err != nil {
		t.Fatalf("LobbyEnter 失败: %v", err)
	}
	if res.RoomID != searchedRoomID {
		t.Errorf("RoomID = %q，期望 %q（float64 精度丢失？）", res.RoomID, searchedRoomID)
	}
	if res.Host != "10.0.0.1" || res.Port != 19134 {
		t.Errorf("应降级到 cmcc 线路，实际 %s:%d", res.Host, res.Port)
	}
}

// TestLobbyEnterRoomCodeRule 房间号必须是 3～10 位数字（19 位真实 room_id 仅内部/兼容直通）
func TestLobbyEnterRoomCodeRule(t *testing.T) {
	withLobbyServer(t, func(w http.ResponseWriter, r *http.Request) {
		t.Errorf("非法房间号不应发出任何网关请求: %s", r.URL.Path)
		http.NotFound(w, r)
	})
	for _, bad := range []string{"", "1", "12", "12345678901", "12345a", "我的建筑房", "12 345"} {
		if _, err := LobbyEnter(bad, "10001", "tok", ""); err == nil {
			t.Errorf("LobbyEnter(%q) 应返回错误", bad)
		}
	}
}

// TestLobbyEnterFiveDigitCode 5 位房间号（实测常见）应走搜索解析流程
func TestLobbyEnterFiveDigitCode(t *testing.T) {
	const searchedRoomID = "4619956744566574404"
	withLobbyServer(t, func(w http.ResponseWriter, r *http.Request) {
		raw, _ := io.ReadAll(r.Body)
		body := string(raw)
		switch r.URL.Path {
		case "/online-lobby-room/query/search-by-name-v2":
			if !strings.Contains(body, `"keyword":"12345"`) {
				t.Errorf("搜索关键词应为 5 位房间号 12345: %s", body)
			}
			fmt.Fprintf(w, `{"code":0,"entities":[{"room_id":%s,"name":"五位数房"}]}`, searchedRoomID)
		case "/online-lobby-room/get":
			if !strings.Contains(body, searchedRoomID) {
				t.Errorf("get 没拿到精确房间号: %s", body)
			}
			fmt.Fprint(w, `{"code":0,"entity":{"res_id":"","room_name":"五位数房"}}`)
		case "/online-lobby-room-enter/":
			fmt.Fprint(w, `{"code":0}`)
		case "/online-lobby-game-enter":
			fmt.Fprint(w, `{"code":0,"entity":{"server_host":"10.0.0.2","server_port":19135}}`)
		default:
			t.Errorf("意外的接口调用: %s", r.URL.Path)
			http.NotFound(w, r)
		}
	})
	res, err := LobbyEnter("12345", "10001", "tok", "")
	if err != nil {
		t.Fatalf("LobbyEnter 5 位房间号失败: %v", err)
	}
	if res.RoomID != searchedRoomID {
		t.Errorf("RoomID = %q，期望 %q", res.RoomID, searchedRoomID)
	}
}

// TestLobbyEnterRejected 房间密码错误等业务码要带出 message 与 code
func TestLobbyEnterRejected(t *testing.T) {
	withLobbyServer(t, func(w http.ResponseWriter, r *http.Request) {
		switch r.URL.Path {
		case "/online-lobby-room/get":
			fmt.Fprint(w, `{"code":0,"entity":{"res_id":"","room_name":"免地图房"}}`)
		case "/online-lobby-room-enter/":
			fmt.Fprint(w, `{"code":404,"message":"房间密码错误"}`)
		default:
			t.Errorf("意外的接口调用: %s", r.URL.Path)
			http.NotFound(w, r)
		}
	})

	_, err := LobbyEnter(lobbyTestRoomID, "10001", "tok", "bad")
	if err == nil {
		t.Fatal("密码错误应该报错")
	}
	if !strings.Contains(err.Error(), "房间密码错误") || !strings.Contains(err.Error(), "404") {
		t.Errorf("错误信息应包含业务码与消息: %v", err)
	}
}

// TestLobbyEnterGameEnterFail 地址接口没给可用线路时报错
func TestLobbyEnterGameEnterFail(t *testing.T) {
	withLobbyServer(t, func(w http.ResponseWriter, r *http.Request) {
		switch r.URL.Path {
		case "/online-lobby-room/get":
			fmt.Fprint(w, `{"code":0,"entity":{"res_id":"","room_name":"x"}}`)
		case "/online-lobby-room-enter/":
			fmt.Fprint(w, `{"code":0}`)
		case "/online-lobby-game-enter":
			fmt.Fprint(w, `{"code":0,"entity":{"foo":"bar"}}`)
		default:
			http.NotFound(w, r)
		}
	})
	if _, err := LobbyEnter(lobbyTestRoomID, "10001", "tok", ""); err == nil {
		t.Fatal("没有地址时应该报错")
	}
}

// TestLobbyChainPayload 校验换链请求的 netease_sid 与 PC 变体字段
func TestLobbyChainPayload(t *testing.T) {
	var payloads []map[string]any
	var linkCalls int
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/authentication-v2" {
			t.Errorf("意外的接口调用: %s", r.URL.Path)
			http.NotFound(w, r)
			return
		}
		raw, _ := io.ReadAll(r.Body)
		plain, err := dec(string(raw))
		if err != nil {
			t.Errorf("请求体解密失败: %v", err)
		}
		var m map[string]any
		if err := json.Unmarshal([]byte(plain), &m); err != nil {
			t.Errorf("请求体不是 JSON: %s", plain)
		}
		payloads = append(payloads, m)
		out, _ := enc(`{"code":0,"data":{"chain":"ok"}}`)
		_, _ = io.WriteString(w, out)
	}))
	defer srv.Close()
	oldAuth, oldLink := authBaseURL, ensureLinkSessionFn
	authBaseURL = srv.URL
	ensureLinkSessionFn = func(uid, token string) error { linkCalls++; return nil }
	defer func() { authBaseURL, ensureLinkSessionFn = oldAuth, oldLink }()

	t.Setenv("NC_LOBBY_PC", "")
	got, err := LobbyChain("10001", "tok", "KEY", "名字", lobbyTestRoomID)
	if err != nil {
		t.Fatalf("LobbyChain 失败: %v", err)
	}
	if !strings.Contains(got, `"chain":"ok"`) {
		t.Errorf("返回值应透传解密后的响应: %q", got)
	}
	if linkCalls != 1 {
		t.Errorf("应先绑定 link 会话 1 次，实际 %d 次", linkCalls)
	}

	t.Setenv("NC_LOBBY_PC", "1")
	if _, err := LobbyChain("10001", "tok", "KEY", "名字", lobbyTestRoomID); err != nil {
		t.Fatalf("LobbyChain(PC) 失败: %v", err)
	}
	if _, err := Chain("10001", "tok", "KEY", "名字", "srv-1"); err != nil {
		t.Fatalf("Chain 失败: %v", err)
	}
	if len(payloads) != 3 {
		t.Fatalf("应有 3 次 auth2 请求，实际 %d", len(payloads))
	}

	// 1) 默认手机端大厅
	p := payloads[0]
	if p["netease_sid"] != lobbyTestRoomID+":LobbyGame" {
		t.Errorf("大厅 netease_sid = %v", p["netease_sid"])
	}
	if p["os_name"] != "android" || p["patchVersion"] == "" {
		t.Errorf("默认大厅应为手机端字段: os_name=%v patchVersion=%v", p["os_name"], p["patchVersion"])
	}
	if _, ok := p["platform"]; ok {
		t.Errorf("非 PC 模式不应带 platform: %v", p)
	}
	if _, ok := p["pcCheck"]; ok {
		t.Errorf("非 PC 模式不应带 pcCheck: %v", p)
	}

	// 2) PC 大厅（NC_LOBBY_PC=1）
	p = payloads[1]
	if p["platform"] != "pc" || p["pcCheck"] != "0" || p["os_name"] != "windows" || p["patchVersion"] != "" {
		t.Errorf("PC 大厅字段不对: %v", p)
	}

	// 3) 租赁服不受 NC_LOBBY_PC 影响
	p = payloads[2]
	if p["netease_sid"] != "srv-1:RentalGame" {
		t.Errorf("租赁服 netease_sid = %v", p["netease_sid"])
	}
	if p["os_name"] != "android" || p["patchVersion"] == "" {
		t.Errorf("租赁服不应被 NC_LOBBY_PC 改写: %v", p)
	}
	if _, ok := p["platform"]; ok {
		t.Errorf("租赁服不应带 platform: %v", p)
	}
}
