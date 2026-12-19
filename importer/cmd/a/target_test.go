package main

import "testing"

// TestParseTarget 服务器标识解析：# 租赁服、@ 联机大厅、裸 8 位兼容
func TestParseTarget(t *testing.T) {
	cases := []struct {
		in       string
		wantMode targetMode
		wantCode string
		wantErr  bool
	}{
		{"#10000000", targetRental, "10000000", false},
		{"  #10000000 ", targetRental, "10000000", false},
		{"10000000", targetRental, "10000000", false},
		{"@123456", targetLobby, "123456", false},
		{"  @000042 ", targetLobby, "000042", false},
		// 房间号规则：3～10 位数字（网易房间号长度不固定，常见 5～6 位）
		{"@123", targetLobby, "123", false},
		{"@12345", targetLobby, "12345", false},
		{"@1234567", targetLobby, "1234567", false},
		{"@1234567890", targetLobby, "1234567890", false},
		// 少于 3 位 / 超过 10 位 / 非数字 / 19 位真实 room_id 一律拒绝
		{"@1", targetLobby, "", true},
		{"@12", targetLobby, "", true},
		{"@12345678901", targetLobby, "", true},
		{"@4619956744566574402", targetLobby, "", true},
		{"@我的建筑房", targetLobby, "", true},
		{"@12345a", targetLobby, "", true},
		{"", targetRental, "", true},
		{"   ", targetRental, "", true},
		{"@", targetLobby, "", true},
		{"@   ", targetLobby, "", true},
		{"@ 123 456", targetLobby, "", true},
		{"#", targetRental, "", true},
		{"#1234567", targetRental, "", true},
		{"#123456789", targetRental, "", true},
		{"#1234567a", targetRental, "", true},
		{"#@4619956744566574402", targetRental, "", true},
		{"abc@def", targetRental, "", true},
		{"1234567", targetRental, "", true},
		{"user@example.com", targetRental, "", true},
	}
	for _, c := range cases {
		mode, code, err := parseTarget(c.in)
		if (err != nil) != c.wantErr {
			t.Errorf("parseTarget(%q) err = %v，期望出错=%v", c.in, err, c.wantErr)
			continue
		}
		if c.wantErr {
			continue
		}
		if mode != c.wantMode || code != c.wantCode {
			t.Errorf("parseTarget(%q) = (%v, %q)，期望 (%v, %q)", c.in, mode, code, c.wantMode, c.wantCode)
		}
	}
}

// TestTargetLabelAndCacheKey 规范写法与密码缓存键
func TestTargetLabelAndCacheKey(t *testing.T) {
	rental := &App{serverMode: targetRental, serverCode: "10000000"}
	if rental.targetLabel() != "#10000000" {
		t.Errorf("租赁服 label = %q", rental.targetLabel())
	}
	// 租赁服缓存键沿用裸 8 位数字，兼容旧版密码缓存
	if rental.cacheKey() != "10000000" {
		t.Errorf("租赁服缓存键 = %q，应兼容旧的裸服号", rental.cacheKey())
	}

	lobby := &App{serverMode: targetLobby, serverCode: "123456"}
	if lobby.targetLabel() != "@123456" {
		t.Errorf("大厅 label = %q", lobby.targetLabel())
	}
	if lobby.cacheKey() != "@123456" {
		t.Errorf("大厅缓存键 = %q，应与租赁服隔离", lobby.cacheKey())
	}
	if rental.cacheKey() == lobby.cacheKey() {
		t.Error("大厅与租赁服的密码缓存键不能相同")
	}
}

// TestSameTarget 前缀可省，但大厅和租赁服即使数字相同也不能混为一谈
func TestSameTarget(t *testing.T) {
	if !sameTarget("#10000000", "10000000") {
		t.Error("裸 8 位服号应等同于 #8 位服号（兼容旧凭据）")
	}
	if !sameTarget("#10000000", "#10000000") {
		t.Error("相同标识应相等")
	}
	if sameTarget("#10000000", "#20000000") {
		t.Error("不同服号不应相等")
	}
	if sameTarget("@10000000", "#10000000") || sameTarget("@10000000", "10000000") {
		t.Error("联机大厅房间与租赁服不能视为同一目标")
	}
	if !sameTarget("@12345", "@12345") {
		t.Error("相同大厅房间应相等")
	}
	if sameTarget("@12345", "@12346") {
		t.Error("不同大厅房间不应相等")
	}
	if sameTarget("", "#10000000") {
		t.Error("空标识不应与任何目标相等")
	}
}
