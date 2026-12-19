package main

import (
	"encoding/json"
	"strings"
	"testing"
)

// TestBuildPreviewFromFixture 用仓库自带 bdx 样例验证预览数据结构完整
func TestBuildPreviewFromFixture(t *testing.T) {
	pd := buildPreviewFromPath("testdata/色盲派对精美版.bdx", 48)
	if pd == nil {
		t.Skip("样例文件不存在或无法解析")
	}
	if pd.W <= 0 || pd.L <= 0 || pd.W > 48 || pd.L > 48 {
		t.Fatalf("预览网格尺寸异常: %dx%d", pd.W, pd.L)
	}
	if len(pd.Cells) != pd.W*pd.L || len(pd.Heights) != pd.W*pd.L {
		t.Fatalf("cells/heights 长度与网格不符: %d %d (%dx%d)", len(pd.Cells), len(pd.Heights), pd.W, pd.L)
	}
	if len(pd.Palette) == 0 || len(pd.Top) == 0 {
		t.Fatalf("调色板/排行不应为空")
	}
	filled := 0
	for i, c := range pd.Cells {
		if c < 0 || c > len(pd.Palette) {
			t.Fatalf("cells[%d]=%d 越界", i, c)
		}
		if c > 0 {
			filled++
			if pd.Heights[i] <= 0 {
				t.Fatalf("有方块但高度为 0: %d", i)
			}
		}
	}
	if filled == 0 {
		t.Fatal("预览里没有任何方块")
	}
	for _, p := range pd.Palette {
		if !strings.HasPrefix(p.Color, "#") || len(p.Color) != 7 {
			t.Fatalf("颜色格式不对: %+v", p)
		}
	}
	b, err := json.Marshal(pd)
	if err != nil {
		t.Fatalf("JSON 序列化失败: %v", err)
	}
	if len(b) > 300*1024 {
		t.Fatalf("预览 JSON 过大: %d 字节", len(b))
	}
	t.Logf("预览 %dx%d scale=%d palette=%d top=%v json=%dB", pd.W, pd.L, pd.Scale, len(pd.Palette), pd.Top[0], len(b))
}

// TestBlockColor 颜色映射的确定性
func TestBlockColor(t *testing.T) {
	if blockColor("minecraft:grass_block") != "#6fbf4a" {
		t.Errorf("草方块颜色不对: %s", blockColor("minecraft:grass_block"))
	}
	if blockColor("minecraft:red_concrete") != "#b8382f" {
		t.Errorf("红色混凝土颜色不对: %s", blockColor("minecraft:red_concrete"))
	}
	if c := blockColor("minecraft:some_unknown_block"); !strings.HasPrefix(c, "#") || len(c) != 7 {
		t.Errorf("未知方块颜色格式不对: %s", c)
	}
}
