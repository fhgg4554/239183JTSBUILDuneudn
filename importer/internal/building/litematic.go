package building

// Litematica .litematic 解析（gzip 包着的 Java 大端 NBT）。
//
// 文件结构（Version 5/6，Litematica 0.12+ / Litemapy 写出）：
//
//	Version / SubVersion / MinecraftDataVersion
//	Metadata: { Name, Author, EnclosingSize, TotalBlocks, TotalVolume, ... }   （跳过）
//	Regions: compound   区域名 -> {
//	    Position:  {x, y, z}   区域在原理图坐标系里的一个角
//	    Size:      {x, y, z}   三个轴的长度，可为负：size<0 时区域从 Position 向负方向延伸
//	    BlockStatePalette: list<compound { Name, Properties? }>   调色板（下标 0 固定是空气）
//	    BlockStates: long[]    调色板下标位数组（跨 long 的 LitematicaBitArray 布局）
//	    TileEntities / Entities / PendingBlockTicks / PendingFluidTicks   （跳过）
//	}
//
// 坐标（与 Litematica / Litemapy 一致）：
//
//	区域最小角 = Position + min(0, Size+1)（三个轴各自计算）
//	区域体积   = |Size.x| * |Size.y| * |Size.z|
//	位数组下标 = (y * |Size.z| + z) * |Size.x| + x   （YZX，X 最快）
//	每个值占 nbits = max(ceil(log2(len(palette))), 2) 位，允许跨 64 位边界
//
// 多个区域时按各自 Position 放进同一个包围盒，合并成一份 Volume。

import (
	"bufio"
	"compress/gzip"
	"encoding/binary"
	"fmt"
	"io"
	"math/bits"
	"os"
	"sort"
	"strings"
)

// liteRegion 一个 litematic 区域
type liteRegion struct {
	pos     [3]int   // Position（原始值）
	size    [3]int   // Size（可为负）
	palette []string // 已转成 Bedrock 写法的方块名；空串 = 空气/忽略
	states  []int64  // BlockStates 原始 long 数组
	nbits   int      // 每个调色板下标占多少位
}

// openLitematicNBT 打开可能是 gzip 压缩的大端 NBT 流
func openLitematicNBT(path string) (*nbtReader, func(), error) {
	f, err := os.Open(path)
	if err != nil {
		return nil, nil, fmt.Errorf("读文件失败: %w", err)
	}
	br := bufio.NewReaderSize(f, 1<<20)
	head, perr := br.Peek(2)
	if perr == nil && head[0] == 0x1f && head[1] == 0x8b {
		zr, zerr := gzip.NewReader(br)
		if zerr != nil {
			_ = f.Close()
			return nil, nil, fmt.Errorf("gzip 解压失败: %w", zerr)
		}
		return newNBTReaderFromReader(zr), func() { _ = zr.Close(); _ = f.Close() }, nil
	}
	return newNBTReaderFromReader(br), func() { _ = f.Close() }, nil
}

// readLitematicRegions 读出 .litematic 里的全部区域
func readLitematicRegions(path string) ([]liteRegion, error) {
	n, cleanup, err := openLitematicNBT(path)
	if err != nil {
		return nil, err
	}
	defer cleanup()

	rootType, err := n.readByte()
	if err != nil {
		return nil, fmt.Errorf("NBT 头读取失败: %w", err)
	}
	if rootType != tagCompound {
		return nil, fmt.Errorf("不是 NBT 复合根（tag=%d）", rootType)
	}
	if _, err := n.readString(); err != nil {
		return nil, err
	}

	var regions []liteRegion
	for {
		t, err := n.readByte()
		if err != nil {
			return nil, fmt.Errorf("NBT 读取中断: %w", err)
		}
		if t == tagEnd {
			break
		}
		name, err := n.readString()
		if err != nil {
			return nil, err
		}
		if name == "Regions" && t == tagCompound {
			regs, err := readLiteRegionsCompound(n)
			if err != nil {
				return nil, err
			}
			regions = append(regions, regs...)
			continue
		}
		if err := n.skipPayload(t); err != nil {
			return nil, err
		}
	}
	if len(regions) == 0 {
		return nil, fmt.Errorf("不是有效的 .litematic：没有找到 Regions")
	}
	return regions, nil
}

// readLiteRegionsCompound 读 Regions 复合标签（区域名 -> 区域）
func readLiteRegionsCompound(n *nbtReader) ([]liteRegion, error) {
	var out []liteRegion
	for {
		t, err := n.readByte()
		if err != nil {
			return nil, err
		}
		if t == tagEnd {
			return out, nil
		}
		if _, err := n.readString(); err != nil { // 区域名
			return nil, err
		}
		if t != tagCompound {
			if err := n.skipPayload(t); err != nil {
				return nil, err
			}
			continue
		}
		reg, err := readLiteRegion(n)
		if err != nil {
			return nil, err
		}
		out = append(out, reg)
	}
}

// readLiteRegion 读单个区域 compound 内容（调用时已读过类型与名字）
func readLiteRegion(n *nbtReader) (liteRegion, error) {
	var reg liteRegion
	var havePos, haveSize bool
	for {
		t, err := n.readByte()
		if err != nil {
			return reg, err
		}
		if t == tagEnd {
			break
		}
		name, err := n.readString()
		if err != nil {
			return reg, err
		}
		switch {
		case name == "Position" && t == tagCompound:
			v, err := readLiteVec3(n)
			if err != nil {
				return reg, err
			}
			reg.pos = v
			havePos = true
		case name == "Size" && t == tagCompound:
			v, err := readLiteVec3(n)
			if err != nil {
				return reg, err
			}
			reg.size = v
			haveSize = true
		case name == "BlockStatePalette" && t == tagList:
			pal, err := readLitePalette(n)
			if err != nil {
				return reg, err
			}
			reg.palette = pal
		case name == "BlockStates" && t == tagLongArray:
			arr, err := n.readLongArray()
			if err != nil {
				return reg, err
			}
			reg.states = arr
		default:
			if err := n.skipPayload(t); err != nil {
				return reg, err
			}
		}
	}
	if !havePos || !haveSize {
		return reg, fmt.Errorf("litematic 区域缺少 Position/Size")
	}
	if len(reg.palette) == 0 {
		return reg, fmt.Errorf("litematic 区域缺少 BlockStatePalette")
	}
	aw, ah, al := absInt(reg.size[0]), absInt(reg.size[1]), absInt(reg.size[2])
	if aw == 0 || ah == 0 || al == 0 {
		return reg, fmt.Errorf("litematic 区域尺寸为 0（%v）", reg.size)
	}
	reg.nbits = liteBits(len(reg.palette))
	need := liteLongCount(aw*ah*al, reg.nbits)
	if len(reg.states) < need {
		return reg, fmt.Errorf("litematic BlockStates 长度不足：%d < %d", len(reg.states), need)
	}
	return reg, nil
}

// readLiteVec3 读 Position / Size 复合标签里的 x/y/z（兼容大小写键名）
func readLiteVec3(n *nbtReader) ([3]int, error) {
	var v [3]int
	for {
		t, err := n.readByte()
		if err != nil {
			return v, err
		}
		if t == tagEnd {
			return v, nil
		}
		name, err := n.readString()
		if err != nil {
			return v, err
		}
		if t == tagInt {
			x, err := n.readI32()
			if err != nil {
				return v, err
			}
			switch strings.ToLower(name) {
			case "x":
				v[0] = int(x)
			case "y":
				v[1] = int(x)
			case "z":
				v[2] = int(x)
			}
			continue
		}
		if err := n.skipPayload(t); err != nil {
			return v, err
		}
	}
}

// readLitePalette 读 BlockStatePalette（List<Compound { Name, Properties? }>）
func readLitePalette(n *nbtReader) ([]string, error) {
	et, err := n.readByte()
	if err != nil {
		return nil, err
	}
	cnt, err := n.readI32()
	if err != nil {
		return nil, err
	}
	if cnt < 0 {
		return nil, fmt.Errorf("BlockStatePalette 长度非法: %d", cnt)
	}
	out := make([]string, 0, cnt)
	for i := int32(0); i < cnt; i++ {
		if et != tagCompound {
			if err := n.skipPayload(et); err != nil {
				return nil, err
			}
			out = append(out, "")
			continue
		}
		state, err := readLiteState(n)
		if err != nil {
			return nil, err
		}
		out = append(out, litePaletteName(state))
	}
	return out, nil
}

// readLiteState 读调色板里的一个方块状态 compound，返回 Java 写法 `minecraft:oak_log[axis=y]`
func readLiteState(n *nbtReader) (string, error) {
	var name string
	var props map[string]string
	for {
		t, err := n.readByte()
		if err != nil {
			return "", err
		}
		if t == tagEnd {
			break
		}
		fn, err := n.readString()
		if err != nil {
			return "", err
		}
		switch {
		case fn == "Name" && t == tagString:
			s, err := n.readString()
			if err != nil {
				return "", err
			}
			name = s
		case fn == "Properties" && t == tagCompound:
			m := map[string]string{}
			for {
				pt, err := n.readByte()
				if err != nil {
					return "", err
				}
				if pt == tagEnd {
					break
				}
				k, err := n.readString()
				if err != nil {
					return "", err
				}
				if pt == tagString {
					val, err := n.readString()
					if err != nil {
						return "", err
					}
					m[k] = val
				} else if err := n.skipPayload(pt); err != nil {
					return "", err
				}
			}
			props = m
		default:
			if err := n.skipPayload(t); err != nil {
				return "", err
			}
		}
	}
	if name == "" {
		return "", nil
	}
	if len(props) == 0 {
		return name, nil
	}
	keys := make([]string, 0, len(props))
	for k := range props {
		keys = append(keys, k)
	}
	sort.Strings(keys)
	var b strings.Builder
	b.WriteString(name)
	b.WriteString("[")
	for i, k := range keys {
		if i > 0 {
			b.WriteString(",")
		}
		b.WriteString(k)
		b.WriteString("=")
		b.WriteString(props[k])
	}
	b.WriteString("]")
	return b.String(), nil
}

// litePaletteName Java 写法方块状态 -> Bedrock 写法；空气/不认识的方块返回空串
func litePaletteName(state string) string {
	if state == "" {
		return ""
	}
	base, _ := splitNameStates(state)
	if isAirName(base) {
		return ""
	}
	return modernizeBlock(state, "")
}

// liteBits 每个调色板下标占用的位数：max(ceil(log2(n)), 2)
func liteBits(n int) int {
	if n <= 1 {
		return 2
	}
	b := bits.Len(uint(n - 1)) // ceil(log2(n))
	if b < 2 {
		b = 2
	}
	return b
}

// liteLongCount 位数组需要多少个 int64
func liteLongCount(cells, nbits int) int {
	if cells <= 0 || nbits <= 0 {
		return 0
	}
	return int((int64(cells)*int64(nbits) + 63) / 64)
}

// readLongArray 读 TAG_LongArray（大端 int64）
func (n *nbtReader) readLongArray() ([]int64, error) {
	cnt, err := n.readI32()
	if err != nil {
		return nil, err
	}
	if cnt < 0 {
		return nil, fmt.Errorf("LongArray 长度非法: %d", cnt)
	}
	// 防呆：单个数组超过 64M 个 long（512MB）直接拒绝，避免坏文件把内存吃光
	if int64(cnt) > 64<<20 {
		return nil, fmt.Errorf("LongArray 过大: %d", cnt)
	}
	buf := make([]byte, int(cnt)*8)
	if _, err := io.ReadFull(n.r, buf); err != nil {
		return nil, err
	}
	out := make([]int64, cnt)
	for i := range out {
		out[i] = int64(binary.BigEndian.Uint64(buf[i*8 : i*8+8]))
	}
	return out, nil
}

// liteRegionMin 区域最小角（原理图坐标系）：Position + min(0, Size+1)
func liteRegionMin(r liteRegion) [3]int {
	var lo [3]int
	for a := 0; a < 3; a++ {
		lo[a] = r.pos[a]
		if r.size[a] < 0 {
			lo[a] = r.pos[a] + r.size[a] + 1
		}
	}
	return lo
}

// liteBounds 所有区域的包围盒（原理图坐标系）
func liteBounds(regs []liteRegion) (minV, maxV [3]int, err error) {
	if len(regs) == 0 {
		return minV, maxV, fmt.Errorf("litematic 里没有区域")
	}
	first := true
	for _, r := range regs {
		lo := liteRegionMin(r)
		for a := 0; a < 3; a++ {
			hi := lo[a] + absInt(r.size[a]) - 1
			if first || lo[a] < minV[a] {
				minV[a] = lo[a]
			}
			if first || hi > maxV[a] {
				maxV[a] = hi
			}
		}
		first = false
	}
	return minV, maxV, nil
}

// liteForEach 按存储顺序（YZX，X 最快）遍历区域里的每个调色板下标
func liteForEach(r *liteRegion, fn func(x, y, z, palIdx int)) {
	aw, ah, al := absInt(r.size[0]), absInt(r.size[1]), absInt(r.size[2])
	nbits := uint(r.nbits)
	mask := uint64(1)<<nbits - 1
	arr := r.states
	var bitPos uint64
	for y := 0; y < ah; y++ {
		for z := 0; z < al; z++ {
			for x := 0; x < aw; x++ {
				li := bitPos >> 6
				off := uint(bitPos & 63)
				pi := 0
				if int(li) < len(arr) {
					val := uint64(arr[li]) >> off
					if int(off)+int(nbits) > 64 && int(li)+1 < len(arr) {
						val |= uint64(arr[li+1]) << (64 - off)
					}
					pi = int(val & mask)
				}
				fn(x, y, z, pi)
				bitPos += uint64(nbits)
			}
		}
	}
}

// openLitematic 完整解析 .litematic 为 Volume
func openLitematic(path string) (*Volume, error) {
	regs, err := readLitematicRegions(path)
	if err != nil {
		return nil, err
	}
	minV, maxV, err := liteBounds(regs)
	if err != nil {
		return nil, err
	}
	w, h, l := maxV[0]-minV[0]+1, maxV[1]-minV[1]+1, maxV[2]-minV[2]+1
	if int64(w)*int64(h)*int64(l) > 400_000_000 {
		return nil, fmt.Errorf("体积过大：%dx%dx%d（%d 格）。分段导入写法：load <文件> <x> <y> <z> <宽> <高> <长>",
			w, h, l, int64(w)*int64(h)*int64(l))
	}

	v := &Volume{
		Width: w, Height: h, Length: l,
		Format:  "Litematica .litematic",
		Palette: []string{""},
		Index:   make([]int32, w*h*l),
	}
	global := map[string]int32{}
	for i := range regs {
		r := &regs[i]
		lo := liteRegionMin(*r)
		baseX, baseY, baseZ := lo[0]-minV[0], lo[1]-minV[1], lo[2]-minV[2]
		// 区域调色板 -> 全局调色板下标（0 = 空气/忽略）
		local := make([]int32, len(r.palette))
		for pi, name := range r.palette {
			if name == "" {
				continue
			}
			gi, ok := global[name]
			if !ok {
				gi = int32(len(v.Palette))
				v.Palette = append(v.Palette, name)
				global[name] = gi
			}
			local[pi] = gi
		}
		liteForEach(r, func(x, y, z, palIdx int) {
			if palIdx < 0 || palIdx >= len(local) {
				return
			}
			gi := local[palIdx]
			if gi == 0 {
				return
			}
			v.Index[((baseY+y)*l+(baseZ+z))*w+(baseX+x)] = gi
		})
	}
	return v, nil
}

// openLitematicStat 只统计尺寸与非空气方块数（不建索引，给 count 用）
func openLitematicStat(path string) (*Volume, error) {
	regs, err := readLitematicRegions(path)
	if err != nil {
		return nil, err
	}
	minV, maxV, err := liteBounds(regs)
	if err != nil {
		return nil, err
	}
	w, h, l := maxV[0]-minV[0]+1, maxV[1]-minV[1]+1, maxV[2]-minV[2]+1
	nonAir := 0
	for i := range regs {
		r := &regs[i]
		pal := r.palette
		liteForEach(r, func(_, _, _, palIdx int) {
			if palIdx > 0 && palIdx < len(pal) && pal[palIdx] != "" {
				nonAir++
			}
		})
	}
	return &Volume{
		Width: w, Height: h, Length: l,
		Format:     "Litematica .litematic",
		Palette:    []string{""},
		StatBlocks: nonAir,
		StatTotal:  w * h * l,
	}, nil
}

// absInt 整数绝对值
func absInt(x int) int {
	if x < 0 {
		return -x
	}
	return x
}
