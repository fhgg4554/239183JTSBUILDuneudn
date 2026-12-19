package main

// count 子命令：只解析建筑文件，数出方块数（不连服务器）。
//
// 用法：
//
//	jtsbuild count <文件>          人读输出：方块数 / 尺寸 / 格式
//	jtsbuild count -json <文件>   给 Web 平台 / Worker 解析的 JSON
//	jtsbuild count -json -preview 96 <文件>  同时生成建筑缩略预览（导入大厅预览用）
//
// 方块数口径与导入一致：建筑体积里的非空气方块数（building.Volume.Blocks）。
// 退出码：0 成功；1 解析失败（JSON 模式下也会在 stdout 给出 {"ok":false,"error":...}）。

import (
	"encoding/json"
	"flag"
	"fmt"
	"os"
	"path/filepath"
	"strings"

	"nc/internal/building"
)

// countResult count 子命令的输出（JSON 模式）
type countResult struct {
	OK     bool   `json:"ok"`
	Blocks int64  `json:"blocks"`
	Width  int    `json:"width"`
	Height int    `json:"height"`
	Length int    `json:"length"`
	Format string `json:"format"`
	File   string `json:"file,omitempty"`
	Error  string `json:"error,omitempty"`
	// Preview 建筑缩略预览（仅 -preview N 时生成；失败就不带，不影响解析结果）
	Preview *previewData `json:"preview,omitempty"`
}

// openForCount 优先用统计模式（不建索引，省内存），失败再退回完整解析
func openForCount(path string) (v *building.Volume, err error) {
	defer func() {
		if r := recover(); r != nil {
			v, err = nil, fmt.Errorf("解析异常: %v", r)
		}
	}()
	v, serr := building.OpenStat(path)
	if serr == nil && v != nil {
		// 统计模式只给了 StatBlocks/尺寸，Blocks() 会优先读 StatBlocks
		if n := v.Blocks(); n > 0 || v.Width > 0 {
			return v, nil
		}
	}
	v, oerr := building.Open(path)
	if oerr != nil {
		if serr != nil {
			return nil, serr
		}
		return nil, oerr
	}
	return v, nil
}

// runCountCmd count 子命令入口，返回进程退出码
func runCountCmd(args []string) int {
	fs := flag.NewFlagSet("count", flag.ContinueOnError)
	fs.SetOutput(os.Stderr)
	asJSON := fs.Bool("json", false, "输出 JSON（给平台/Worker 用）")
	previewSide := fs.Int("preview", 0, "生成建筑缩略预览（预览网格最大边长，建议 96；0 不生成）")
	fs.Usage = func() {
		fmt.Fprintln(os.Stderr, "用法：jtsbuild count [-json] [-preview 96] <建筑文件>")
		fmt.Fprintln(os.Stderr, "支持 .mcworld / .bdx / .schematic / .schem / .mcstructure / .litematic / .nbt")
	}
	if err := fs.Parse(args); err != nil {
		return 2
	}
	if fs.NArg() < 1 {
		fs.Usage()
		return 2
	}
	path := fs.Arg(0)

	out := countResult{File: filepath.Base(path)}
	v, err := openForCount(path)
	if err != nil {
		out.Error = strings.TrimSpace(err.Error())
		if *asJSON {
			b, _ := json.Marshal(out)
			fmt.Println(string(b))
		} else {
			fmt.Fprintf(os.Stderr, "解析失败：%s\n", out.Error)
		}
		return 1
	}
	out.OK = true
	out.Blocks = v.Blocks()
	out.Width, out.Height, out.Length = v.Width, v.Height, v.Length
	out.Format = v.Format
	if *previewSide > 0 {
		if len(v.Index) > 0 {
			out.Preview = buildPreview(v, *previewSide)
		} else {
			out.Preview = buildPreviewFromPath(path, *previewSide)
		}
	}
	if *asJSON {
		b, _ := json.Marshal(out)
		fmt.Println(string(b))
		return 0
	}
	fmt.Printf("文件：%s\n", path)
	fmt.Printf("方块数：%d\n", out.Blocks)
	fmt.Printf("尺寸：%d × %d × %d（X × Y × Z）\n", out.Width, out.Height, out.Length)
	if out.Format != "" {
		fmt.Printf("格式：%s\n", out.Format)
	}
	return 0
}
