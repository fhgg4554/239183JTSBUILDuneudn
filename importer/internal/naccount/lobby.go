package naccount

// 联机大厅（网易 OnlineLobby / LobbyGame）进服流程。
//
// 接口顺序与字段对照 Fatalder 内嵌的 g79client（online_lobby_*.go 与
// utils/auth/login.go 的 LobbyGame 分支），全流程走 g79 网关：
//
//	1. 房间号是 3～10 位数字时，先按房间号搜索（平台规则：@123456，3～10 位均可）：
//	   POST /online-lobby-room/query/search-by-name-v2
//	   请求 {"keyword": "...", "length":1, "offset":0, "res_id":"", "version":"1.21.2"}
//	   取 entities[0].room_id（没有则 entity_id）
//	2. POST /online-lobby-room/get  {"room_id": "..."} 取房间详情（res_id）
//	3. POST /pe-purchase-item/  购买房间地图（0 / 502 / 44 视为成功）
//	4. POST /online-lobby-room-enter/  {"room_id","password","lobby_manifest_version","check_visibilily":1}
//	   501 表示还没拥有房间地图：重新购买后重试
//	5. POST /online-lobby-game-enter  {}  取服务器地址（默认线路 → 移动/电信/联通）
//	6. 换链：authentication-v2，netease_sid = "<room_id>:LobbyGame"（见 api.go LobbyChain）
//
// 注意：检索返回的真实 room_id 是 19 位十进制数，超过 float64 的精确整数范围（2^53），
// 所以这里所有响应都用 json.Decoder.UseNumber() 解码，绝不经过 float64。

import (
	"encoding/json"
	"fmt"
	"os"
	"strings"
	"time"
)

// 联机大厅检索接口里带的客户端游戏版本（g79client 默认 "1.21.2"）。
// 服务端若校验版本，可用 NC_LOBBY_GAME_VERSION 覆盖。
const lobbyGameVersionDefault = "1.21.2"

// 购买接口用的 User-Agent（g79client 用 WPFLauncher）。
const lobbyPurchaseUA = "WPFLauncher/0.0.0.0"

// 网关基址（变量是为了单测能替换成 httptest 地址）。
var lobbyGatewayBase = baseGateway

// LobbyEnterResult 联机大厅进服结果
type LobbyEnterResult struct {
	RoomID   string
	RoomName string
	ResID    string
	Host     string
	Port     int
	Raw      map[string]any
}

func lobbyGameVersion() string {
	if v := strings.TrimSpace(os.Getenv("NC_LOBBY_GAME_VERSION")); v != "" {
		return v
	}
	return lobbyGameVersionDefault
}

// decodeJSONNumber 用 UseNumber 解码，保住 19 位房间号的精度。
func decodeJSONNumber(resp string, out any) error {
	dec := json.NewDecoder(strings.NewReader(resp))
	dec.UseNumber()
	return dec.Decode(out)
}

// LobbySearch 用房间号/关键词搜索联机大厅，返回 room_id。
func LobbySearch(keyword, uid, token string) (string, error) {
	ts := time.Now()
	defer func() { step("检索联机大厅房间", ts, "") }()
	first := md5Hex(token)
	body := fmt.Sprintf(`{"keyword":%q,"length":1,"offset":0,"res_id":"","version":%q}`,
		keyword, lobbyGameVersion())
	st, resp, err := post("/online-lobby-room/query/search-by-name-v2", body, uid, first, false, lobbyGatewayBase, "")
	if err != nil {
		return "", err
	}
	if st != 200 {
		return "", fmt.Errorf("检索联机大厅失败 HTTP %d: %s", st, trunc(resp))
	}
	var out struct {
		Code     int              `json:"code"`
		Message  string           `json:"message"`
		Entities []map[string]any `json:"entities"`
	}
	if err := decodeJSONNumber(resp, &out); err != nil {
		return "", fmt.Errorf("联机大厅检索响应解析失败: %w", err)
	}
	if out.Code != 0 {
		return "", fmt.Errorf("检索联机大厅被拒: %s", out.Message)
	}
	if len(out.Entities) == 0 {
		return "", fmt.Errorf("没找到联机大厅房间 %s", keyword)
	}
	e := out.Entities[0]
	id := str(e["room_id"])
	if id == "" {
		id = str(e["entity_id"])
	}
	if id == "" {
		return "", fmt.Errorf("联机大厅检索结果里没有房间 ID")
	}
	return id, nil
}

// LobbyRoomInfo 取房间详情，返回 res_id（房间地图资源 ID）与房间名。
func LobbyRoomInfo(roomID, uid, token string) (resID, roomName string, err error) {
	ts := time.Now()
	defer func() { step("读取联机大厅房间", ts, "") }()
	first := md5Hex(token)
	body := fmt.Sprintf(`{"room_id":%q}`, roomID)
	st, resp, err := post("/online-lobby-room/get", body, uid, first, false, lobbyGatewayBase, "")
	if err != nil {
		return "", "", err
	}
	if st != 200 {
		return "", "", fmt.Errorf("读取房间信息失败 HTTP %d: %s", st, trunc(resp))
	}
	var out struct {
		Code    int            `json:"code"`
		Message string         `json:"message"`
		Entity  map[string]any `json:"entity"`
	}
	if err := decodeJSONNumber(resp, &out); err != nil {
		return "", "", fmt.Errorf("房间信息响应解析失败: %w", err)
	}
	if out.Code != 0 {
		return "", "", fmt.Errorf("读取房间信息被拒: %s", out.Message)
	}
	if out.Entity == nil {
		return "", "", fmt.Errorf("房间 %s 没有返回详情", roomID)
	}
	return str(out.Entity["res_id"]), str(out.Entity["room_name"]), nil
}

// LobbyPurchaseItem 购买房间地图。返回码 0 / 502 / 44 都算成功（502/44 表示
// 已拥有或无需重复购买，g79client 同样放行）。
func LobbyPurchaseItem(resID, uid, token string) error {
	ts := time.Now()
	defer func() { step("购买房间地图", ts, "") }()
	first := md5Hex(token)
	body := fmt.Sprintf(
		`{"buy_path":%q,"cdk_code":"","coupon_ids":[],"expertcomment_info":{"expertcomment_id":"0","expert_id":"0","video_url":"0"},"item_id":%q}`,
		"商城:"+resID, resID)
	st, resp, err := postUA("/pe-purchase-item/", body, uid, first, false, lobbyGatewayBase, "", lobbyPurchaseUA)
	if err != nil {
		return err
	}
	if st != 200 {
		return fmt.Errorf("购买房间地图失败 HTTP %d: %s", st, trunc(resp))
	}
	var out struct {
		Code    int    `json:"code"`
		Message string `json:"message"`
	}
	if err := decodeJSONNumber(resp, &out); err != nil {
		return fmt.Errorf("购买响应解析失败: %w", err)
	}
	switch out.Code {
	case 0, 502, 44:
		return nil
	}
	return fmt.Errorf("购买房间地图被拒: %s(%d)", out.Message, out.Code)
}

// lobbyEnterRoomOnce 发起一次进房间请求，返回业务码（501 需要重购重试）。
func lobbyEnterRoomOnce(roomID, pwd, uid, token string) (code int, msg string, err error) {
	first := md5Hex(token)
	body := fmt.Sprintf(`{"check_visibilily":1,"lobby_manifest_version":"","password":%q,"room_id":%q}`, pwd, roomID)
	st, resp, err := post("/online-lobby-room-enter/", body, uid, first, false, lobbyGatewayBase, "")
	if err != nil {
		return 0, "", err
	}
	if st != 200 {
		return 0, "", fmt.Errorf("进入联机大厅失败 HTTP %d: %s", st, trunc(resp))
	}
	var out struct {
		Code    int    `json:"code"`
		Message string `json:"message"`
	}
	if err := decodeJSONNumber(resp, &out); err != nil {
		return 0, "", fmt.Errorf("进入房间响应解析失败: %w", err)
	}
	return out.Code, out.Message, nil
}

// LobbyGameEnter 进房间成功后取游戏服务器地址。
func LobbyGameEnter(uid, token string) (*AddrResult, error) {
	ts := time.Now()
	defer func() { step("获取大厅服务器地址", ts, "") }()
	first := md5Hex(token)
	st, resp, err := post("/online-lobby-game-enter", "{}", uid, first, false, lobbyGatewayBase, "")
	if err != nil {
		return nil, err
	}
	if st != 200 {
		return nil, fmt.Errorf("获取联机大厅地址失败 HTTP %d: %s", st, trunc(resp))
	}
	var out struct {
		Code    int            `json:"code"`
		Message string         `json:"message"`
		Entity  map[string]any `json:"entity"`
	}
	if err := decodeJSONNumber(resp, &out); err != nil {
		return nil, fmt.Errorf("大厅地址响应解析失败: %w", err)
	}
	if out.Code != 0 {
		return nil, fmt.Errorf("获取联机大厅地址被拒: %s", out.Message)
	}
	if out.Entity == nil {
		return nil, fmt.Errorf("联机大厅没有返回服务器地址")
	}
	e := out.Entity
	res := &AddrResult{Raw: e}
	pick := func(prefix string) (string, int) {
		return str(e[prefix+"_host"]), intFromAny(e[prefix+"_port"])
	}
	// 默认线路优先，再按移动 / 电信 / 联通兜底
	for _, prefix := range []string{"server", "cmcc_server", "ctcc_server", "cucc_server"} {
		if h, pt := pick(prefix); h != "" && pt != 0 {
			res.Host, res.Port = h, pt
			break
		}
	}
	// 兼容旧字段
	if res.Host == "" {
		res.Host = str(e["ip"])
		if res.Host == "" {
			res.Host = str(e["host"])
		}
		res.Port = intFromAny(e["port"])
	}
	if res.Host == "" || res.Port == 0 {
		return nil, fmt.Errorf("联机大厅返回里没有可用地址: %v", e)
	}
	return res, nil
}

// LobbyEnter 执行联机大厅完整进房流程（不含换链），返回房间与服务器地址。
//
// roomCode 可以是 19 位房间号（直接使用），也可以是其它关键词（先搜索解析）。
// pwd 为房间密码，无密码传空串。
func LobbyEnter(roomCode, uid, token, pwd string) (*LobbyEnterResult, error) {
	roomID := strings.TrimSpace(roomCode)
	if roomID == "" {
		return nil, fmt.Errorf("联机大厅房间号为空")
	}
	// 联机大厅房间号规则：3～10 位数字（平台输入 @123456，网易分配的房间号长度不固定，
	// 常见 5～6 位）。房间号通过大厅检索接口解析成真实 room_id（19 位）；直接传入
	// 19 位真实 room_id 仍然兼容（断点续传 / 命令行高级用法）。其它格式直接拒绝，
	// 避免拿任意字符串当关键词去刷检索接口。
	if len(roomID) == 19 && allDigits(roomID) {
		// 已是真实 room_id，直接进房
	} else if isLobbyRoomCode(roomID) {
		id, err := LobbySearch(roomID, uid, token)
		if err != nil {
			return nil, err
		}
		roomID = id
	} else {
		return nil, fmt.Errorf("联机大厅房间号必须是 3～10 位数字（例如 @123456），收到 %q", roomID)
	}

	res := &LobbyEnterResult{RoomID: roomID}
	resID, name, err := LobbyRoomInfo(roomID, uid, token)
	if err != nil {
		return nil, err
	}
	res.ResID, res.RoomName = resID, name

	// 有 res_id 就先买房间地图；没有（少数免地图房间）跳过购买
	if resID != "" {
		if err := LobbyPurchaseItem(resID, uid, token); err != nil {
			return nil, err
		}
	}

	// 进入房间；501 = 还没拥有房间地图，重新购买后重试（最多 3 次）
	ts := time.Now()
	var code int
	var msg string
	for attempt := 1; attempt <= 3; attempt++ {
		code, msg, err = lobbyEnterRoomOnce(roomID, pwd, uid, token)
		if err != nil {
			return nil, err
		}
		if code != 501 {
			break
		}
		if attempt < 3 {
			if resID != "" {
				_ = LobbyPurchaseItem(resID, uid, token)
			}
			time.Sleep(500 * time.Millisecond)
		}
	}
	step("进入联机大厅房间", ts, fmt.Sprintf("code=%d", code))
	if code != 0 {
		if code == 501 {
			return nil, fmt.Errorf("进入联机大厅被拒: %s(501，已重试购买房间地图仍失败)", msg)
		}
		return nil, fmt.Errorf("进入联机大厅被拒: %s(%d)", msg, code)
	}

	addr, err := LobbyGameEnter(uid, token)
	if err != nil {
		return nil, err
	}
	res.Host, res.Port, res.Raw = addr.Host, addr.Port, addr.Raw
	return res, nil
}

// isLobbyRoomCode 联机大厅房间号：3～10 位十进制数字
func isLobbyRoomCode(s string) bool {
	return len(s) >= 3 && len(s) <= 10 && allDigits(s)
}

// allDigits 是否全是十进制数字
func allDigits(s string) bool {
	if s == "" {
		return false
	}
	for _, r := range s {
		if r < '0' || r > '9' {
			return false
		}
	}
	return true
}
