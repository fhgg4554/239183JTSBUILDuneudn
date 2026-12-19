package building

// 合成样本回归测试：
//
//	TestSpongeV3Schem             Sponge v3 .schem（Schematic.Blocks.Palette/Data 嵌套布局）
//	TestSpongeV3DataBeforePalette Palette 排在 Data 之后的统计兜底路径
//	TestLitematicSynthetic        .litematic（负 Size、多区域、位数组跨 64 位边界、调色板里非 0 的空气）
//	TestOpenRegionLitematic       .litematic 按区域切片
//
// 样本都在测试里现拼字节，不依赖本机文件，CI 可直接跑。

import (
	"bytes"
	"compress/gzip"
	"encoding/binary"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

// ---- 最小 NBT 写入器（大端，仅测试用） ----

type nbtWriter struct{ buf bytes.Buffer }

func (w *nbtWriter) u8(v byte) { w.buf.WriteByte(v) }
func (w *nbtWriter) i16(v int16) {
	var b [2]byte
	binary.BigEndian.PutUint16(b[:], uint16(v))
	w.buf.Write(b[:])
}
func (w *nbtWriter) i32(v int32) {
	var b [4]byte
	binary.BigEndian.PutUint32(b[:], uint32(v))
	w.buf.Write(b[:])
}
func (w *nbtWriter) i64(v int64) {
	var b [8]byte
	binary.BigEndian.PutUint64(b[:], uint64(v))
	w.buf.Write(b[:])
}
func (w *nbtWriter) str(s string) {
	w.i16(int16(len(s)))
	w.buf.WriteString(s)
}
func (w *nbtWriter) root(name string) {
	w.u8(tagCompound)
	w.str(name)
}
func (w *nbtWriter) end() { w.u8(tagEnd) }

func (w *nbtWriter) compound(name string, fn func()) {
	w.u8(tagCompound)
	w.str(name)
	if fn != nil {
		fn()
	}
	w.end()
}

// compoundElem 写 List<Compound> 里的一个元素：NBT 列表元素没有 tag 字节和名字，
// 只有字段 + TAG_End。
func (w *nbtWriter) compoundElem(fn func()) {
	if fn != nil {
		fn()
	}
	w.end()
}

func (w *nbtWriter) list(name string, et byte, n int, fn func()) {
	w.u8(tagList)
	w.str(name)
	w.u8(et)
	w.i32(int32(n))
	if fn != nil {
		fn()
	}
}
func (w *nbtWriter) shortField(name string, v int16) {
	w.u8(tagShort)
	w.str(name)
	w.i16(v)
}
func (w *nbtWriter) intField(name string, v int32) {
	w.u8(tagInt)
	w.str(name)
	w.i32(v)
}
func (w *nbtWriter) longField(name string, v int64) {
	w.u8(tagLong)
	w.str(name)
	w.i64(v)
}
func (w *nbtWriter) stringField(name, v string) {
	w.u8(tagString)
	w.str(name)
	w.str(v)
}
func (w *nbtWriter) byteArrayField(name string, data []byte) {
	w.u8(tagByteArray)
	w.str(name)
	w.i32(int32(len(data)))
	w.buf.Write(data)
}
func (w *nbtWriter) intArrayField(name string, vals []int32) {
	w.u8(tagIntArray)
	w.str(name)
	w.i32(int32(len(vals)))
	for _, v := range vals {
		w.i32(v)
	}
}
func (w *nbtWriter) longArrayField(name string, vals []int64) {
	w.u8(tagLongArray)
	w.str(name)
	w.i32(int32(len(vals)))
	for _, v := range vals {
		w.i64(v)
	}
}

func writeGzipTestFile(t *testing.T, dir, name string, raw []byte) string {
	t.Helper()
	var gz bytes.Buffer
	zw := gzip.NewWriter(&gz)
	if _, err := zw.Write(raw); err != nil {
		t.Fatalf("gzip write: %v", err)
	}
	if err := zw.Close(); err != nil {
		t.Fatalf("gzip close: %v", err)
	}
	p := filepath.Join(dir, name)
	if err := os.WriteFile(p, gz.Bytes(), 0o644); err != nil {
		t.Fatalf("write %s: %v", p, err)
	}
	return p
}

func appendVarint(dst []byte, v uint32) []byte {
	for {
		b := byte(v & 0x7f)
		v >>= 7
		if v != 0 {
			b |= 0x80
		}
		dst = append(dst, b)
		if v == 0 {
			return dst
		}
	}
}

// ---- Sponge v3 .schem ----

type spongeV3Spec struct {
	w, h, l     int
	palette     []string
	idx         []uint32
	offset      [3]int32
	dataFirst   bool // Blocks 里 Data 排在 Palette 前面（个别导出器的顺序）
	blockEntity bool // 是否带 BlockEntities（验证能被正确跳过）
}

func buildSpongeV3Bytes(s spongeV3Spec) []byte {
	var b nbtWriter
	b.root("")
	b.compound("Schematic", func() {
		b.intField("Version", 3)
		b.intField("DataVersion", 4671)
		b.compound("Metadata", func() {
			b.longField("Date", 1700000000)
			b.compound("EnclosingSize", func() {
				b.intField("x", int32(s.w))
				b.intField("y", int32(s.h))
				b.intField("z", int32(s.l))
			})
		})
		b.shortField("Width", int16(s.w))
		b.shortField("Height", int16(s.h))
		b.shortField("Length", int16(s.l))
		b.intArrayField("Offset", s.offset[:])

		var data []byte
		for _, v := range s.idx {
			data = appendVarint(data, v)
		}
		writePalette := func() {
			b.compound("Palette", func() {
				for i, name := range s.palette {
					b.intField(name, int32(i))
				}
			})
		}
		b.compound("Blocks", func() {
			if s.dataFirst {
				b.byteArrayField("Data", data)
				writePalette()
			} else {
				writePalette()
				b.byteArrayField("Data", data)
			}
			if s.blockEntity {
				b.list("BlockEntities", tagCompound, 2, func() {
					b.compoundElem(func() {
						b.stringField("Id", "minecraft:sign")
						b.intArrayField("Pos", []int32{0, 0, 0})
					})
					b.compoundElem(func() {
						b.stringField("Id", "minecraft:banner")
						b.intArrayField("Pos", []int32{1, 0, 0})
					})
				})
			}
		})
	})
	b.end()
	return b.buf.Bytes()
}

func spongeV3TestSpec() spongeV3Spec {
	spec := spongeV3Spec{
		w: 5, h: 4, l: 3,
		palette: []string{
			"minecraft:air",
			"minecraft:stone",
			"minecraft:oak_stairs[facing=north,half=bottom,shape=straight,waterlogged=false]",
			"minecraft:cave_air",
			"minecraft:grass_block[snowy=false]",
		},
		offset:      [3]int32{1, -2, 3},
		blockEntity: true,
	}
	total := spec.w * spec.h * spec.l
	for i := 0; i < total; i++ {
		spec.idx = append(spec.idx, uint32((i*7+1)%len(spec.palette)))
	}
	return spec
}

func spongeV3NonAir(spec spongeV3Spec) int {
	n := 0
	for _, v := range spec.idx {
		if v != 0 && v != 3 { // 0 = minecraft:air, 3 = minecraft:cave_air
			n++
		}
	}
	return n
}

func TestSpongeV3Schem(t *testing.T) {
	spec := spongeV3TestSpec()
	want := spongeV3NonAir(spec)
	total := spec.w * spec.h * spec.l
	dir := t.TempDir()
	path := writeGzipTestFile(t, dir, "synth.schem", buildSpongeV3Bytes(spec))

	// 1) OpenStat：统计模式（流式 countVarintNonAir 路径）
	st, err := OpenStat(path)
	if err != nil {
		t.Fatalf("OpenStat: %v", err)
	}
	if st.Width != spec.w || st.Height != spec.h || st.Length != spec.l {
		t.Fatalf("OpenStat 尺寸不对：%dx%dx%d", st.Width, st.Height, st.Length)
	}
	if st.StatBlocks != want {
		t.Fatalf("OpenStat 非空气 %d，期望 %d", st.StatBlocks, want)
	}
	if st.StatTotal != total {
		t.Fatalf("OpenStat 总格数 %d，期望 %d", st.StatTotal, total)
	}
	if st.Offset != [3]int{1, -2, 3} {
		t.Fatalf("OpenStat Offset 不对：%v", st.Offset)
	}

	// 2) OpenSchemSource
	src, err := OpenSchemSource(path)
	if err != nil {
		t.Fatalf("OpenSchemSource: %v", err)
	}
	if w, h, l := src.Size(); w != spec.w || h != spec.h || l != spec.l {
		t.Fatalf("SchemSource 尺寸不对：%dx%dx%d", w, h, l)
	}
	if n, tot := src.Stat(); n != want || tot != total {
		t.Fatalf("SchemSource.Stat = %d/%d，期望 %d/%d", n, tot, want, total)
	}
	if info := src.Info(); info.Format != "Sponge .schem" {
		t.Fatalf("SchemSource.Info 格式 = %q", info.Format)
	}

	// 3) OpenTileSource：Sponge v3 必须先被 scanMCEditHeader 判成 ErrNotStreamable，
	//    再退回 OpenSchemSource，不能报错也不能走错源
	ts, err := OpenTileSource(path)
	if err != nil {
		t.Fatalf("OpenTileSource: %v", err)
	}
	ss, ok := ts.(*SchemSource)
	if !ok {
		t.Fatalf("Sponge v3 应走 SchemSource，实际 %T", ts)
	}
	if _, err := OpenStreamSchem(path); err == nil || err != ErrNotStreamable {
		t.Fatalf("OpenStreamSchem 应返回 ErrNotStreamable，实际 %v", err)
	}

	// 4) 切片：只取 x∈[1,3), y∈[1,3), z∈[0,2)
	reg := Region{X0: 1, Y0: 1, Z0: 0, W: 2, H: 2, L: 2}
	wantSlice := 0
	for y := reg.Y0; y < reg.Y0+reg.H; y++ {
		for z := reg.Z0; z < reg.Z0+reg.L; z++ {
			for x := reg.X0; x < reg.X0+reg.W; x++ {
				cell := (y*spec.l+z)*spec.w + x
				if v := spec.idx[cell]; v != 0 && v != 3 {
					wantSlice++
				}
			}
		}
	}
	rv, err := ss.Region(reg)
	if err != nil {
		t.Fatalf("SchemSource.Region: %v", err)
	}
	if rv.Width != 2 || rv.Height != 2 || rv.Length != 2 {
		t.Fatalf("切片尺寸不对：%dx%dx%d", rv.Width, rv.Height, rv.Length)
	}
	if got := rv.Blocks(); got != int64(wantSlice) {
		t.Fatalf("切片非空气 %d，期望 %d", got, wantSlice)
	}

	// 5) Open 完整解析：逐格核对索引 + 调色板转成 Bedrock 写法
	v, err := Open(path)
	if err != nil {
		t.Fatalf("Open: %v", err)
	}
	if v.Format != "Sponge .schem" {
		t.Fatalf("Open 格式 = %q", v.Format)
	}
	if v.Width != spec.w || v.Height != spec.h || v.Length != spec.l {
		t.Fatalf("Open 尺寸不对：%dx%dx%d", v.Width, v.Height, v.Length)
	}
	if v.Offset != [3]int{1, -2, 3} {
		t.Fatalf("Open Offset 不对：%v", v.Offset)
	}
	if got := v.Blocks(); got != int64(want) {
		t.Fatalf("Open 非空气 %d，期望 %d", got, want)
	}
	for i, pi := range spec.idx {
		x, y, z := i%spec.w, (i/spec.w)/spec.l, (i/spec.w)%spec.l
		idx := v.IndexAt(x, y, z)
		if pi == 0 || pi == 3 {
			if idx != 0 {
				t.Fatalf("格 (%d,%d,%d) 下标 %d 是空气，但 Index=%d", x, y, z, pi, idx)
			}
			continue
		}
		if idx <= 0 || int(idx) >= len(v.Palette) {
			t.Fatalf("格 (%d,%d,%d) 下标 %d 不是空气，但 Index=%d", x, y, z, pi, idx)
		}
	}
	// 楼梯那格（i=2 → (2,0,0)，(2*7+1)%5 = 0? 重新找：idx==2 的格子）
	foundStairs := false
	for i, pi := range spec.idx {
		if pi != 2 {
			continue
		}
		x, y, z := i%spec.w, (i/spec.w)/spec.l, (i/spec.w)%spec.l
		name := v.NameAt(x, y, z)
		if !strings.HasPrefix(name, "minecraft:oak_stairs") {
			t.Fatalf("楼梯格名字 = %q，期望 minecraft:oak_stairs...", name)
		}
		if strings.Contains(name, "waterlogged") || strings.Contains(name, "facing=north") {
			t.Fatalf("楼梯格仍是 Java 状态写法：%q", name)
		}
		foundStairs = true
		break
	}
	if !foundStairs {
		t.Fatalf("测试数据里没有下标 2 的格子，样本构造有误")
	}
	grassFound := false
	for _, n := range v.Palette {
		if strings.HasPrefix(n, "minecraft:grass") {
			grassFound = true
		}
	}
	if !grassFound {
		t.Fatalf("调色板里没有转换后的 grass 方块：%v", v.Palette)
	}
}

// Palette 排在 Data 后面时，统计模式不能边读边数（还不知道谁是空气），
// 要先把 Data 留下来，读完 Palette 再补数。
func TestSpongeV3DataBeforePalette(t *testing.T) {
	spec := spongeV3TestSpec()
	spec.dataFirst = true
	want := spongeV3NonAir(spec)
	path := writeGzipTestFile(t, t.TempDir(), "data_first.schem", buildSpongeV3Bytes(spec))

	st, err := OpenStat(path)
	if err != nil {
		t.Fatalf("OpenStat: %v", err)
	}
	if st.Width != spec.w || st.Height != spec.h || st.Length != spec.l {
		t.Fatalf("OpenStat 尺寸不对：%dx%dx%d", st.Width, st.Height, st.Length)
	}
	if st.StatBlocks != want {
		t.Fatalf("OpenStat 非空气 %d，期望 %d", st.StatBlocks, want)
	}

	v, err := Open(path)
	if err != nil {
		t.Fatalf("Open: %v", err)
	}
	if got := v.Blocks(); got != int64(want) {
		t.Fatalf("Open 非空气 %d，期望 %d", got, want)
	}
}

// ---- Litematica .litematic ----

type liteTestState struct {
	name  string
	props [][2]string
}

type liteTestRegion struct {
	name string
	pos  [3]int32
	size [3]int32
	pal  []liteTestState
	vals []int // 调色板下标，存储顺序 YZX（X 最快）
}

// litePack 按 Litematica 的 LitematicaBitArray 布局打包调色板下标：
// 值可以跨 64 位 long 边界。
func litePack(vals []int, nbits int) []int64 {
	total := (len(vals)*nbits + 63) / 64
	out := make([]int64, total)
	mask := uint64(1)<<uint(nbits) - 1
	for i, v := range vals {
		bit := i * nbits
		li := bit >> 6
		off := uint(bit & 63)
		u := uint64(v) & mask
		out[li] |= int64(u << off)
		if int(off)+nbits > 64 {
			out[li+1] |= int64(u >> (64 - off))
		}
	}
	return out
}

func buildLitematicBytes(regions []liteTestRegion) []byte {
	var b nbtWriter
	b.root("")
	b.intField("Version", 6)
	b.intField("SubVersion", 1)
	b.intField("MinecraftDataVersion", 3700)
	b.compound("Metadata", func() {
		b.stringField("Name", "synth")
		b.compound("EnclosingSize", func() {
			b.intField("x", 11)
			b.intField("y", 2)
			b.intField("z", 6)
		})
		b.intField("TotalBlocks", 1)
	})
	b.compound("Regions", func() {
		for _, r := range regions {
			b.compound(r.name, func() {
				b.compound("Position", func() {
					b.intField("x", r.pos[0])
					b.intField("y", r.pos[1])
					b.intField("z", r.pos[2])
				})
				b.compound("Size", func() {
					b.intField("x", r.size[0])
					b.intField("y", r.size[1])
					b.intField("z", r.size[2])
				})
				b.list("BlockStatePalette", tagCompound, len(r.pal), func() {
					for _, st := range r.pal {
						b.compoundElem(func() {
							b.stringField("Name", st.name)
							if len(st.props) > 0 {
								b.compound("Properties", func() {
									for _, kv := range st.props {
										b.stringField(kv[0], kv[1])
									}
								})
							}
						})
					}
				})
				nbits := liteBits(len(r.pal))
				b.longArrayField("BlockStates", litePack(r.vals, nbits))
				b.list("TileEntities", tagCompound, 1, func() {
					b.compoundElem(func() {
						b.stringField("id", "minecraft:sign")
						b.intArrayField("Pos", []int32{0, 0, 0})
					})
				})
				b.list("Entities", tagCompound, 0, nil)
				b.list("PendingBlockTicks", tagCompound, 0, nil)
				b.list("PendingFluidTicks", tagCompound, 0, nil)
			})
		}
	})
	b.end()
	return b.buf.Bytes()
}

func litematicTestRegions() []liteTestRegion {
	// 17 个调色板项 -> nbits = 5（bits.Len(16)=5）；24 格 × 5 位 = 120 位，
	// 第 12 格（bit 60 起）刚好跨 64 位边界。
	pal1 := []liteTestState{
		{name: "minecraft:air"},
		{name: "minecraft:stone"},
		{name: "minecraft:cave_air"}, // 空气不在下标 0
		{name: "minecraft:granite"},
		{name: "minecraft:diorite"},
		{name: "minecraft:andesite"},
		{name: "minecraft:dirt"},
		{name: "minecraft:grass_block", props: [][2]string{{"snowy", "false"}}},
		{name: "minecraft:oak_planks"},
		{name: "minecraft:oak_log", props: [][2]string{{"axis", "y"}}},
		{name: "minecraft:glass"},
		{name: "minecraft:sand"},
		{name: "minecraft:gravel"},
		{name: "minecraft:gold_block"},
		{name: "minecraft:iron_block"},
		{name: "minecraft:bricks"},
		{name: "minecraft:deepslate", props: [][2]string{{"axis", "z"}}},
	}
	// Size {-3,2,-4} -> 3×2×4 = 24 格
	vals1 := make([]int, 3*2*4)
	for i := range vals1 {
		vals1[i] = i % len(pal1)
	}
	// 再用 cave_air 覆盖一格非空气（下标 1 -> 2），确认按名字判空气而不是按下标
	vals1[1] = 2

	pal2 := []liteTestState{
		{name: "minecraft:air"},
		{name: "minecraft:stone"},
		{name: "minecraft:dirt"},
	}
	// Size {2,1,2} -> 4 格，存储顺序 (x,z)：[ (0,0), (1,0), (0,1), (1,1) ]
	vals2 := []int{0, 1, 2, 1}

	return []liteTestRegion{
		{name: "r1", pos: [3]int32{10, 0, 5}, size: [3]int32{-3, 2, -4}, pal: pal1, vals: vals1},
		{name: "r2", pos: [3]int32{0, 0, 0}, size: [3]int32{2, 1, 2}, pal: pal2, vals: vals2},
	}
}

func litematicWantNonAir(regs []liteTestRegion) int {
	n := 0
	for _, r := range regs {
		for _, v := range r.vals {
			name := ""
			if v >= 0 && v < len(r.pal) {
				name = r.pal[v].name
			}
			if v == 0 || isAirName(name) {
				continue
			}
			if modernizeBlock(name, "") == "" {
				continue
			}
			n++
		}
	}
	return n
}

func TestLitematicSynthetic(t *testing.T) {
	regs := litematicTestRegions()
	want := litematicWantNonAir(regs)
	path := writeGzipTestFile(t, t.TempDir(), "synth.litematic", buildLitematicBytes(regs))

	// 包围盒：r1 最小角 (8,0,2) 最大角 (10,1,5)；r2 (0,0,0)-(1,0,1)
	// 合并 -> 11 × 2 × 6
	const W, H, L = 11, 2, 6

	// 1) OpenStat
	st, err := OpenStat(path)
	if err != nil {
		t.Fatalf("OpenStat: %v", err)
	}
	if st.Width != W || st.Height != H || st.Length != L {
		t.Fatalf("OpenStat 尺寸 %dx%dx%d，期望 %dx%dx%d", st.Width, st.Height, st.Length, W, H, L)
	}
	if st.StatBlocks != want {
		t.Fatalf("OpenStat 非空气 %d，期望 %d", st.StatBlocks, want)
	}
	if st.StatTotal != W*H*L {
		t.Fatalf("OpenStat 总格数 %d，期望 %d", st.StatTotal, W*H*L)
	}

	// 2) Open 完整解析
	v, err := Open(path)
	if err != nil {
		t.Fatalf("Open: %v", err)
	}
	if v.Format != "Litematica .litematic" {
		t.Fatalf("格式 = %q", v.Format)
	}
	if v.Width != W || v.Height != H || v.Length != L {
		t.Fatalf("Open 尺寸 %dx%dx%d，期望 %dx%dx%d", v.Width, v.Height, v.Length, W, H, L)
	}
	if got := v.Blocks(); got != int64(want) {
		t.Fatalf("Open 非空气 %d，期望 %d", got, want)
	}

	// 3) 逐格核对 r1（负 Size，最小角 = Position + Size + 1）
	r1 := regs[0]
	aw, ah, al := 3, 2, 4
	baseX, baseY, baseZ := 8, 0, 2
	baseName := func(st liteTestState) string {
		state := st.name
		if len(st.props) > 0 {
			parts := make([]string, 0, len(st.props))
			for _, kv := range st.props {
				parts = append(parts, kv[0]+"="+kv[1])
			}
			// 单个属性时无需排序；多属性样本未用到
			state += "[" + strings.Join(parts, ",") + "]"
		}
		bn := litePaletteName(state)
		return bn
	}
	for y := 0; y < ah; y++ {
		for z := 0; z < al; z++ {
			for x := 0; x < aw; x++ {
				pi := r1.vals[(y*al+z)*aw+x]
				bnb := baseName(r1.pal[pi])
				vx, vy, vz := baseX+x, baseY+y, baseZ+z
				got := v.IndexAt(vx, vy, vz)
				if bnb == "" {
					if got != 0 {
						t.Fatalf("r1 格 (%d,%d,%d) 下标 %d 应为空气，实际 Index=%d (%q)", x, y, z, pi, got, v.NameAt(vx, vy, vz))
					}
					continue
				}
				if got <= 0 {
					t.Fatalf("r1 格 (%d,%d,%d) 下标 %d 应非空气 (%s)，实际 Index=%d", x, y, z, pi, bnb, got)
				}
				if v.NameAt(vx, vy, vz) != bnb {
					t.Fatalf("r1 格 (%d,%d,%d) 名字 = %q，期望 %q", x, y, z, v.NameAt(vx, vy, vz), bnb)
				}
			}
		}
	}
	// 跨 long 的那一格：i=12 -> 存储 (x,y,z) = (0,1,0)，体积坐标 (8,1,2)
	if pi := r1.vals[12]; pi != 12 {
		t.Fatalf("样本 i=12 的下标 %d，期望 12（用于验证跨 64 位边界）", pi)
	}
	if got := v.IndexAt(8, 1, 2); got <= 0 {
		t.Fatalf("跨 long 的格子 (8,1,2) 读出来是空气，位数组解码有误")
	}
	if name := v.NameAt(8, 1, 2); !strings.HasPrefix(name, "minecraft:gravel") {
		t.Fatalf("跨 long 的格子名字 = %q，期望 minecraft:gravel...", name)
	}
	// cave_air 那格（r1 下标 2 -> 存储 (1,0,0)）必须是空气
	if got := v.IndexAt(8+1, 0, 2+0); got != 0 {
		t.Fatalf("cave_air 格应为空气，实际 Index=%d (%q)", got, v.NameAt(9, 0, 2))
	}
	// 带 Properties 的方块：oak_log[axis=y] -> 存储下标 9 -> (0,0,3)，体积坐标 (8,0,5)
	if name := v.NameAt(8, 0, 5); !strings.HasPrefix(name, "minecraft:oak_log") {
		t.Fatalf("oak_log 格名字 = %q，期望 minecraft:oak_log...", name)
	}

	// 4) 核对 r2（正 Size，位于原点）
	r2 := regs[1]
	for i, pi := range r2.vals {
		x, z := i%2, i/2
		bnb := baseName(r2.pal[pi])
		got := v.IndexAt(x, 0, z)
		if bnb == "" {
			if got != 0 {
				t.Fatalf("r2 格 (%d,0,%d) 应为空气，实际 Index=%d", x, z, got)
			}
			continue
		}
		if got <= 0 || v.NameAt(x, 0, z) != bnb {
			t.Fatalf("r2 格 (%d,0,%d) = %q (Index=%d)，期望 %q", x, z, v.NameAt(x, 0, z), got, bnb)
		}
	}

	// 5) OpenTileSource 返回 volumeSource，尺寸/统计一致
	ts, err := OpenTileSource(path)
	if err != nil {
		t.Fatalf("OpenTileSource: %v", err)
	}
	if _, ok := ts.(*volumeSource); !ok {
		t.Fatalf("litematic 应走 volumeSource，实际 %T", ts)
	}
	if w, h, l := ts.Size(); w != W || h != H || l != L {
		t.Fatalf("TileSource 尺寸 %dx%dx%d", w, h, l)
	}
	if n, tot := ts.Stat(); n != want || tot != W*H*L {
		t.Fatalf("TileSource.Stat = %d/%d，期望 %d/%d", n, tot, want, W*H*L)
	}
}

func TestOpenRegionLitematic(t *testing.T) {
	regs := litematicTestRegions()
	path := writeGzipTestFile(t, t.TempDir(), "region.litematic", buildLitematicBytes(regs))

	// 取 x∈[8,11) y=0..1 z∈[2,6) —— 正好是 r1 的包围盒
	rv, err := OpenRegion(path, Region{X0: 8, Y0: 0, Z0: 2, W: 3, H: 2, L: 4})
	if err != nil {
		t.Fatalf("OpenRegion: %v", err)
	}
	if rv.Width != 3 || rv.Height != 2 || rv.Length != 4 {
		t.Fatalf("切片尺寸 %dx%dx%d", rv.Width, rv.Height, rv.Length)
	}
	wantR1 := 0
	for _, pi := range regs[0].vals {
		if pi != 0 && pi != 2 {
			wantR1++
		}
	}
	if got := rv.Blocks(); got != int64(wantR1) {
		t.Fatalf("r1 切片非空气 %d，期望 %d", got, wantR1)
	}
}
