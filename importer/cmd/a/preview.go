package main

// 建筑缩略预览生成（给 Web 平台导入大厅 / 确认页展示）。
//
// 思路：把建筑沿 Y 轴做「俯视投影」——每个预览格（按 scale 聚合若干原始列）
// 取区域内最高的非空气方块，记录它的方块名与高度；方块名映射成近似配色。
// 平台前端拿到 (cells, heights, palette) 后即可用 Canvas 画出俯视图或 2.5D 立体图。
// 数据量：网格长边最多 maxSide（默认 96），JSON 约 20~60KB，随 parse_result 一起回传。

import (
	"fmt"
	"math"
	"sort"
	"strings"

	"nc/internal/building"
)

type previewPal struct {
	Name  string `json:"n"`
	Color string `json:"c"`
}

type previewTop struct {
	Name  string `json:"n"`
	Color string `json:"c"`
	Count int    `json:"k"`
}

type previewData struct {
	W       int          `json:"w"`  // 预览网格宽（X 方向格数）
	L       int          `json:"l"`  // 预览网格长（Z 方向格数）
	H       int          `json:"h"`  // 原建筑高度（Y 格数）
	Scale   int          `json:"s"`  // 每个预览格聚合的方块边长
	YMin    int          `json:"y0"` // 顶面最低高度（原始 Y）
	YMax    int          `json:"y1"` // 顶面最高高度（原始 Y）
	Palette []previewPal `json:"p"`
	Cells   []int        `json:"c"` // w*l，0=空气，否则 palette 下标 + 1
	Heights []int        `json:"y"` // w*l，顶面 Y + 1（0=空）
	Top     []previewTop `json:"t"` // 出现最多的顶层方块（最多 6 个）
}

// buildPreview 由已解析的 Volume 生成预览；失败返回 nil（预览缺失不影响解析结果）
func buildPreview(v *building.Volume, maxSide int) *previewData {
	if v == nil || v.Width <= 0 || v.Length <= 0 {
		return nil
	}
	if len(v.Index) == 0 {
		return nil // 统计模式没有完整方块索引
	}
	if maxSide <= 0 {
		maxSide = 96
	}
	if maxSide < 16 {
		maxSide = 16
	}
	if maxSide > 160 {
		maxSide = 160
	}
	W, H, L := v.Width, v.Height, v.Length
	long := W
	if L > long {
		long = L
	}
	scale := int(math.Ceil(float64(long) / float64(maxSide)))
	if scale < 1 {
		scale = 1
	}
	gw := (W + scale - 1) / scale
	gl := (L + scale - 1) / scale
	names := make([]string, gw*gl)
	heights := make([]int, gw*gl)
	ymin, ymax := math.MaxInt32, -1

	for x := 0; x < W; x++ {
		gx := x / scale
		for z := 0; z < L; z++ {
			top := -1
			var idx int32
			for y := H - 1; y >= 0; y-- {
				idx = v.IndexAt(x, y, z)
				if idx > 0 {
					top = y
					break
				}
			}
			if top < 0 {
				continue
			}
			gi := (z/scale)*gw + gx
			if heights[gi] == 0 || top+1 > heights[gi] {
				heights[gi] = top + 1
				nm := v.NameAt(x, top, z)
				if nm == "" {
					nm = "unknown"
				}
				names[gi] = nm
				if top < ymin {
					ymin = top
				}
				if top > ymax {
					ymax = top
				}
			}
		}
	}
	if ymax < 0 {
		return nil
	}

	// 按出现次数建调色板（最多 64 色，其余并入 other）
	counts := map[string]int{}
	for _, nm := range names {
		if nm != "" {
			counts[nm]++
		}
	}
	type kv struct {
		name string
		n    int
	}
	order := make([]kv, 0, len(counts))
	for k, n := range counts {
		order = append(order, kv{k, n})
	}
	sort.Slice(order, func(i, j int) bool {
		if order[i].n != order[j].n {
			return order[i].n > order[j].n
		}
		return order[i].name < order[j].name
	})
	pd := &previewData{W: gw, L: gl, H: H, Scale: scale, YMin: ymin, YMax: ymax}
	index := map[string]int{}
	const maxPal = 62
	for _, e := range order {
		key := e.name
		if len(pd.Palette) >= maxPal {
			key = "__other__"
			if _, ok := index[key]; ok {
				continue
			}
		}
		index[key] = len(pd.Palette) + 1
		col := blockColor(e.name)
		if key == "__other__" {
			col = "#8d9aa5"
		}
		pd.Palette = append(pd.Palette, previewPal{Name: key, Color: col})
	}
	pd.Cells = make([]int, gw*gl)
	pd.Heights = heights
	for i, nm := range names {
		if nm == "" {
			continue
		}
		if p, ok := index[nm]; ok {
			pd.Cells[i] = p
		} else {
			pd.Cells[i] = index["__other__"]
		}
	}
	// 顶层方块排行（按格子数）
	topN := 6
	if len(pd.Palette) < topN {
		topN = len(pd.Palette)
	}
	palCount := make([]int, len(pd.Palette)+1)
	for _, c := range pd.Cells {
		if c > 0 && c < len(palCount) {
			palCount[c]++
		}
	}
	type pt struct {
		i int
		n int
	}
	pts := make([]pt, 0, len(pd.Palette))
	for i := range pd.Palette {
		pts = append(pts, pt{i + 1, palCount[i+1]})
	}
	sort.Slice(pts, func(a, b int) bool {
		if pts[a].n != pts[b].n {
			return pts[a].n > pts[b].n
		}
		return pts[a].i < pts[b].i
	})
	for k := 0; k < topN; k++ {
		if pts[k].n <= 0 {
			break
		}
		pe := pd.Palette[pts[k].i-1]
		pd.Top = append(pd.Top, previewTop{Name: pe.Name, Color: pe.Color, Count: pts[k].n})
	}
	return pd
}

// buildPreviewFromPath 打开完整建筑并生成预览（失败返回 nil）
func buildPreviewFromPath(path string, maxSide int) (pd *previewData) {
	defer func() {
		if r := recover(); r != nil {
			pd = nil
		}
	}()
	v, err := building.Open(path)
	if err != nil || v == nil {
		return nil
	}
	return buildPreview(v, maxSide)
}

var previewColorRules = []struct{ key, col string }{
	// 颜色词（混凝土 / 羊毛 / 地毯 / 陶瓦 / 玻璃等带颜色的方块）
	{"light_blue", "#3aa6d8"}, {"light_gray", "#9b9d9e"},
	{"white", "#eef0f0"}, {"orange", "#e07a2f"}, {"magenta", "#c64fc6"}, {"yellow", "#f0c63a"},
	{"lime", "#7fd13c"}, {"pink", "#e58aa8"}, {"gray", "#474b50"}, {"cyan", "#24939a"},
	{"purple", "#7a3fb0"}, {"blue", "#3b52b5"}, {"brown", "#7a5532"}, {"green", "#4a7a2a"},
	{"red", "#b8382f"}, {"black", "#22252a"},
	// 液体 / 冰雪
	{"water", "#3b82f6"}, {"lava", "#f97316"}, {"ice", "#a9d8f5"}, {"snow", "#f2f7fb"},
	// 地表
	{"grass_path", "#b08a52"}, {"dirt_path", "#b08a52"}, {"farmland", "#7a5a3a"},
	{"grass", "#6fbf4a"}, {"moss", "#6a9e3e"}, {"podzol", "#6b4a2c"}, {"mycelium", "#7a6b7a"},
	{"dirt", "#8b5e3c"}, {"mud", "#4a3c33"}, {"clay", "#9aa3b2"}, {"gravel", "#8a8a8f"},
	{"red_sandstone", "#c26b3e"}, {"sandstone", "#d9c98f"}, {"sand", "#e6d7a3"},
	// 石材
	{"cobblestone", "#7d8287"}, {"cobbled", "#7d8287"}, {"deepslate", "#4b4d52"}, {"blackstone", "#34303a"},
	{"basalt", "#55565c"}, {"andesite", "#8a8d8f"}, {"diorite", "#cfd2d4"}, {"granite", "#9a6a5a"},
	{"tuff", "#6c6f63"}, {"calcite", "#dfe0d9"}, {"dripstone", "#8a6f5c"}, {"stone", "#8f9499"},
	{"obsidian", "#1f1b29"}, {"bedrock", "#33353a"}, {"netherite", "#45404a"},
	// 木 / 植物
	{"planks", "#b98b55"}, {"log", "#6b5334"}, {"wood", "#7a5c3e"}, {"leaves", "#4f9a3d"},
	{"bamboo", "#7aa832"}, {"cactus", "#4c9141"}, {"vine", "#3f7a35"}, {"pumpkin", "#d97c27"},
	{"melon", "#7bb14b"}, {"hay", "#d9b34a"}, {"flower", "#e5686d"}, {"wheat", "#c9a24a"},
	{"crop", "#c9a24a"}, {"sapling", "#5fa544"}, {"mushroom", "#b55d4c"},
	// 功能方块 / 装饰
	{"glass", "#bfe6ea"}, {"brick", "#a4553f"}, {"terracotta", "#b06a4b"}, {"quartz", "#ece7df"},
	{"prismarine", "#5fa99c"}, {"sea_lantern", "#cfe9e0"}, {"glowstone", "#f0c465"}, {"shroomlight", "#f09b3e"},
	{"lantern", "#f5a623"}, {"torch", "#ffb84d"}, {"campfire", "#c46a2c"}, {"fire", "#ff8c33"},
	{"copper", "#c06f4f"}, {"oxidized", "#6fb5a2"}, {"amethyst", "#9b6fd0"}, {"purpur", "#a77bb5"},
	{"netherrack", "#6d3434"}, {"nether_brick", "#3c1e22"}, {"soul_sand", "#54402f"}, {"soul_soil", "#4b3a2d"},
	{"end_stone", "#dfe2a7"}, {"bookshelf", "#8f6b42"}, {"crafting", "#9a7346"}, {"furnace", "#7c7c7c"},
	{"chest", "#b57a3c"}, {"barrel", "#96703f"}, {"sponge", "#d8d15a"}, {"rail", "#9aa0a6"},
	{"ladder", "#a98457"}, {"door", "#9b6b3c"}, {"sign", "#b98b55"}, {"wool", "#e8e4de"},
	{"iron", "#d4d6d8"}, {"gold", "#f2c94c"}, {"diamond", "#6fe0e6"}, {"emerald", "#3fd17a"},
	{"lapis", "#2f5fb5"}, {"redstone", "#c72f2f"}, {"command_block", "#c98a3a"}, {"barrier", "#8d9aa5"},
}

// blockColor 方块名 → 近似十六进制颜色（#rrggbb）
func blockColor(raw string) string {
	n := strings.ToLower(strings.TrimSpace(raw))
	n = strings.TrimPrefix(n, "minecraft:")
	n = strings.TrimPrefix(n, "nemc:")
	if n == "" {
		return "#8d9aa5"
	}
	for _, r := range previewColorRules {
		if strings.Contains(n, r.key) {
			return r.col
		}
	}
	// 未知方块：按名称哈希生成柔和的确定性颜色
	var h uint32 = 2166136261
	for i := 0; i < len(n); i++ {
		h ^= uint32(n[i])
		h *= 16777619
	}
	hue := float64(h%360) / 360.0
	return hslHex(hue, 0.42, 0.62)
}

func hslHex(h, s, l float64) string {
	var r, g, b float64
	if s == 0 {
		r, g, b = l, l, l
	} else {
		var q float64
		if l < 0.5 {
			q = l * (1 + s)
		} else {
			q = l + s - l*s
		}
		p := 2*l - q
		hue2rgb := func(t float64) float64 {
			if t < 0 {
				t += 1
			}
			if t > 1 {
				t -= 1
			}
			switch {
			case t < 1.0/6.0:
				return p + (q-p)*6*t
			case t < 0.5:
				return q
			case t < 2.0/3.0:
				return p + (q-p)*(2.0/3.0-t)*6
			}
			return p
		}
		r = hue2rgb(h + 1.0/3.0)
		g = hue2rgb(h)
		b = hue2rgb(h - 1.0/3.0)
	}
	return fmt.Sprintf("#%02x%02x%02x", int(r*255+0.5), int(g*255+0.5), int(b*255+0.5))
}
