# JTS Build

网易《我的世界》中国版建筑导入云平台：用户在网页上传建筑文件（`.bdx` / `.schematic` / `.schem` / `.mcworld` / `.mcstructure` / `.litematic` / `.nbt`），平台解析方块数并按积分计费，确认后由 Worker 调用导入器进入 `#租赁服` 或 `@联机大厅` 放置建筑。

本仓库同时是**云托管部署源**（`web/`）与**GitHub Actions 版 Worker**（`.github/workflows/worker.yml`）的载体：**不需要常开的电脑，也不需要 SSH**。

> **当前版本 v1.1.7（Worker 1.1.5）**：白绿简洁官网 + 介绍首页（`landing`）、**3～10 位数字联机大厅房间号（网易分配，长度不固定，常见 5～6 位且每次建房可能变化）**、**建筑预览（平面 / 2.5D 等距，可旋转与按层查看）**、**邮箱验证码注册（PHPMailer，后台可配 SMTP 或用私有 `data/smtp.json` 接入）**、**图形人机验证（Gregwar/Captcha）**、后台统一在独立目录 **`JTSBuildAdmin/`**、一次性表单令牌防重复提交与全站限流；v1.1.1 新增**全站浅色 / 深色主题切换**、**统一主入口导航与账户菜单**、修复页脚 Logo 变形、官网域名统一为 `https://build.bilibil.eu.cc/`；v1.1.2 将联机大厅房间号校验放宽为 **`@` + 3～10 位数字**（网页 `validate_target` 与导入器 `parseTarget`/`LobbyEnter` 同步）；v1.1.3 修复官网首页建筑预览演示区空白（`landing.php` 补上 `JTS_PAGE_PREVIEW` 以加载 `assets/preview.js`）、增加骨架屏与加载失败重试兜底，并让 `preview.js` 兼容 proloader 的 `blocks_payload` 预览数据格式，版本号统一 `web V1.1.3`；v1.1.4 导入器进服后先发欢迎语，再以 `give @s apple` 探测管理员权限（未授权每 60 秒重试并提示），授权后提示「已获取管理员权限 正在导入中...」并自动接上原有初始化与导入流程，版本号统一 `web V1.1.4`（导入器 `nc 1.0.2` / Worker `1.1.3`）；v1.1.5 修复 Worker 以相对路径 `-jts ./bin/jtsbuild` 启动、导入时切任务目录导致的 `fork/exec ./bin/jtsbuild: no such file or directory`（启动时把 `-jts` 解析为绝对路径，Actions 同时改传 `$PWD/bin/jtsbuild`），并新增 `.litematic`（Litematica 投影）解析、支持 Sponge v3 `.schem`（`Schematic.Blocks.Palette/Data` 嵌套布局），版本号统一 `web V1.1.5`（导入器 `nc 1.0.3` / Worker `1.1.4`）；v1.1.6 为管理后台与用户端的导入任务/工单新增双端独立删除与批量勾选（`deleted_user` / `deleted_admin` 分端软删除，两端均删才物理移除并清理文件/预览/退款/释放机器人，列表筛选、计数、详情与业务流程均按端可见性过滤），全站页面提示统一固定在顶部居中并在 10 秒后自动消失，移除前台「机器人执行器」相关面板（管理后台保留），强化后台创建机器人的 Cookie（`sauth_json`）格式校验（前后端双重校验、格式错误阻止并明确提示），任务完整运行日志与详细错误信息仅管理后台可见、用户端仅保留通用错误提示与反馈工单入口，版本号统一 `web V1.1.6`（导入器 `nc 1.0.3` / Worker `1.1.4`）。v1.1.7 新增**机器人账号可用性检查与安全验证可视化处理**：后台新建/保存机器人后由 Worker 调用 `jtsbuild check` 实际登录一次检验账号是否可用；导入器新增非交互模式（`-noninteractive` / `NC_NONINTERACTIVE=1`），遇到「网易要求先完成安全验证」不再阻塞等回车，改为打印 `@@JTS_ACTION@@` 信号（退出码 42）并上报，后台在机器人卡片显示醒目提示条与右侧「检查」按钮（点击即重新检查，等同于在导入器里按回车继续）；可用性未通过的机器人不接单（前台显示「维护中」），侧边栏与控制台显示待验证提醒；版本号统一 `web V1.1.7`（导入器 `nc 1.0.4` / Worker `1.1.5`）。完整说明见 [`docs/使用说明.md`](docs/使用说明.md)。

## 组件

| 路径 | 说明 |
|---|---|
| `web/` | PHP 平台：前台（介绍首页 / 导入大厅 / 任务 / 积分 / 工单 / 用户中心）+ Worker API（PHP 7.0+，JSON 文件存储，无需数据库） |
| `web/JTSBuildAdmin/` | **管理后台独立目录**：入口 `index.php`、`lib/`、`views/`、`assets/`（部署与升级时整目录上传） |
| `web/vendor/` | 内嵌第三方库：Gregwar/Captcha 1.2.1、PHPMailer 6.6.0（免 composer） |
| `web/captcha.php` / `web/preview.php` | 图形验证码输出（JPEG）/ 建筑预览 JSON（仅任务所有者与管理员可读） |
| `importer/` | Go 源码：导入器 `jtsbuild`（`cmd/a`，含 `count -preview` 预览）与执行器 `jtsworker` 1.1.5（`cmd/jtsworker`） |
| `.github/workflows/worker.yml` | GitHub Actions 云端 Worker：构建 Linux 版程序并处理队列 |
| `Dockerfile` | 可选：容器型云托管一键构建平台（PHP 8.3 内置服务器） |
| `deploy/start-worker.bat` | Windows 本机跑 Worker 的启动脚本（可选） |
| `docs/使用说明.md` | 平台完整使用说明（功能、计费、管理后台、常见问题） |

---

## 一、部署平台到云托管（无 SSH）

### 方式 A：PHP 虚拟主机 / 支持 PHP 的云托管（推荐）

1. 站点根目录指向本仓库的 `web/` 目录（或把 `web/` 里的**全部内容**上传到站点根目录，**含 `JTSBuildAdmin/`、`vendor/`、`router.php`、`robots.txt`、`sitemap.xml`、`data/`**；线上官网为 `https://build.bilibil.eu.cc/`，子目录部署同样自动识别）。
2. 要求：**PHP 7.0 及以上**（实测 8.3；不依赖 curl、mbstring 扩展）、无需数据库；`web/data/` 对 PHP 可写。
   推荐扩展：`gd`（Gregwar/Captcha 图形验证码，缺 FreeType 时验证码不可用）、`openssl`（SMTP SSL/TLS 发信）；`mbstring` 有内置兜底。
3. 上传大小：站点 `php.ini` 的 `upload_max_filesize` ≥ 200M、`post_max_size` ≥ 210M（后台「系统设置」可看到当前值；也可在后台调小单文件上限）。
4. **上线后到「管理后台 → 系统设置 → 邮件服务」配置 SMTP 并点「发送测试邮件」**（或在 `web/data/smtp.json` 放置私有 SMTP 配置，优先级更高且授权码不入库、不显示）——注册必须邮箱验证码（后台「注册与安全」可调开关与验证码参数）。
5. 保护数据与代码目录（内含机器人凭据、用户、任务）：
   - Apache：仓库自带的 `web/data/.htaccess`、`lib/`、`views/`、`vendor/`、`JTSBuildAdmin/lib|views` 的 `.htaccess` 自动生效；
   - **Nginx：必须手动添加** `location ~ ^/(data|lib|vendor|views)/ { deny all; }` 与 `location ~ ^/JTSBuildAdmin/(lib|views)/ { deny all; }`；
   - PHP 内置服务器（Dockerfile / 本地）：`web/router.php` 已拦截上述路径与隐藏文件（返回 403）。
5. 浏览器打开站点 → **首次访问自动安装**，默认管理员 **`admin` / `admin888`**，登录后立即到「用户中心」改密码。
6. 数据持久化：所有运行数据在 `web/data/`（`users.json`、`tasks.json`、`bots.json`、`codes.json`、`ledger.json`、`tickets.json`、`files/` 等）。**重新部署前请备份该目录**；若平台重建实例会清空文件系统，请使用持久化磁盘或重新上传备份。
7. **免费 PHP 共享主机也可用**（ByetHost / InfinityFree 等，免 SSH、带持久磁盘）：把 `web/` 里的内容（或另附的「网页上传包」）解压到 `htdocs` 即可。这类主机前面有 JS 挑战页（`aes.js` / `slowAES.decrypt`）并会 403 掉 Go 默认 User-Agent —— **Worker 1.1.1 已内置自动处理**（本地解出 `__test` Cookie 重试 + 使用 `JTSBuild-Worker/x.y.z` UA），无需额外配置；免费主机通常限制单文件上传 10MB，部署后请把后台「单文件大小上限」调到 8~10MB。

### 方式 B：容器型云托管（本仓库根目录 `Dockerfile`）

- 平台识别到 `Dockerfile` 后会自动构建：`php:8.3-cli` + 内置服务器（`PHP_CLI_SERVER_WORKERS=4` 并发处理请求）+ `web/router.php`，监听 `$PORT`（默认 8080）。
- **必须把 `/app/web/data` 挂载为持久卷**，否则每次重新部署后用户、积分、任务、机器人全部丢失（很多免费容器没有持久盘 → 请用方式 A，或换支持 Volume 的平台）。

---

## 二、Worker 替代方案：GitHub Actions 云端执行器

原理：平台（云端 PHP）只负责网页与任务队列；真正运行 `jtsbuild` 的是 GitHub Actions 提供的临时 Linux 机器（`ubuntu-latest`），**不需要你的电脑开机，也不需要 SSH**：

1. 触发：平台在「上传文件 / 确认导入 / 重新解析 / 管理员重新排队」时调用 GitHub API `workflow_dispatch` 立即唤醒；另有每 10 分钟的定时任务兜底。
2. 工作流：`actions/checkout` → `actions/setup-go` → 编译 Linux 版 `jtsbuild` 与 `jtsworker` → 运行  
   `jtsworker -api $JTS_API -key $JTS_WORKER_KEY -drain -idle 20s`
3. `-drain` 是专门为 Actions 加的一次性模式：把队列里的解析/导入任务处理完，连续空闲 20 秒自动退出；单次运行上限 150 分钟（单个导入超时 2 小时）。
4. Worker 1.1.5 解析时执行 `jtsbuild count -json -preview 96` 并把建筑预览随 `parse_result` 回传（Web 端归一化后存 `data/previews/`，任务页可交互查看）。

### 一次性设置（GitHub 网页上点几下）

1. 打开仓库 **Settings → Secrets and variables → Actions**：
   - **Variables** 标签 → *New repository variable*：名称 `JTS_API`，值 = 你的平台地址（到 `index.php` 所在目录，**不带** `api.php`，当前线上为 `https://build.bilibil.eu.cc`）。
   - **Secrets** 标签 → *New repository secret*：名称 `JTS_WORKER_KEY`，值 = 平台「管理后台 → 系统设置」里显示的 **Worker Key**。
2. 打开仓库 **Actions** 标签 → 左侧 **JTS Worker** → **Run workflow**（分支 `main`）→ 运行变绿即部署成功；此时平台首页/系统设置里的「执行器」显示在线。
3. 让平台自动唤醒（推荐，秒级响应）：平台「管理后台 → 系统设置 → **GitHub Actions 自动唤醒**」：
   - 勾选「启用自动唤醒」；
   - GitHub 仓库填 `fhgg4554/239183JTSBUILDuneudn`（原 `fhgg4554/JTSBuild` 已迁移），工作流 `worker.yml`，分支 `main`；
   - GitHub 令牌：在 GitHub → Settings → Developer settings → Personal access tokens → **Fine-grained tokens** 新建，Repository access 只选 `239183JTSBUILDuneudn`，权限给 **Actions: Read and write**（Classic 令牌则勾 `repo` + `workflow`）；粘贴后保存，再点「立即触发一次（测试）」验证。
   - 令牌只保存在你的平台 `data/settings.json`，不会进入本仓库。

### 触发方式汇总

| 方式 | 延迟 | 说明 |
|---|---|---|
| 平台自动唤醒（`workflow_dispatch`） | 约 20~60 秒 | 上传/确认后平台调用 GitHub API；后台会显示最近一次触发成功或失败原因 |
| 定时任务 `*/10 * * * *` | 0~15 分钟 | GitHub 对定时任务常有排队延迟；作为兜底 |
| 手动 Run workflow | 即时 | Actions 页面点击，用于首次测试 |

> 如果云托管在国内、访问不了 `api.github.com`：自动唤醒会失败（后台显示「无法连接」），上传/确认不受影响，任务靠定时任务兜底（最长等约 10~15 分钟）；也可以把 `worker.yml` 里的 cron 改成 `*/5 * * * *`。

### 免费额度与注意事项

- 私有仓库每月有 **2000 分钟** GitHub Actions 免费额度（Linux 按 1 倍计费）。每次运行 ≈ 启动+编译 1~2 分钟（有缓存更快）+ 任务实际耗时 + 20 秒空闲；按需触发不会空转。
- 若把仓库改为公开则 Actions 不限时长，但源码对所有人可见——**建议保持 Private**。
- `concurrency: jts-worker`：同一时刻只跑一个 Worker，重复触发会排队（GitHub 只保留最新一个排队 run）。
- 任务异常中断（如手动取消 Actions 运行）→ 管理后台「任务管理 → 重新排队」，积分不受影响。
- 导入由 GitHub 海外机器发起，访问网易服务器延迟高于国内；若遇登录/进服失败，任务页会展示导入器原始日志，可复制到工单排查。

---

## 三、本地运行（可选，不想用 GitHub Actions 时）

```bash
# 平台（需要 PHP 7.0+）
php -S 0.0.0.0:8080 -t web web/router.php
# Windows 本机 Worker（需要先编译或下载 Windows 版 jtsbuild.exe / jtsworker.exe 放同一目录）
deploy\start-worker.bat
```

Windows 编译（Go 1.25+）：

```bat
cd importer
go build -o ..\bin\jtsbuild.exe .\cmd\a
go build -o ..\bin\jtsworker.exe .\cmd\jtsworker
```

`jtsworker` 常用参数：`-api <平台地址> -key <Worker Key> [-jts jtsbuild路径] [-interval 5s] [-drain -idle 15s] [-timeout 3h]`。

---

## 四、积分与计费（默认值，后台可改）

| 方块数 N | 积分 |
|---|---|
| N ≤ 5,000 | 1 |
| 5,000 < N ≤ 10,000 | 3 |
| N > 10,000 | 5 + 3 × ceil((N − 10,000) / 10,000) |

示例：3,000→1；5,000→1；5,001→3；10,000→3；10,001→8；20,000→8；20,001→11；167,314→53。  
积分通过激活码兑换或管理员调整；确认导入时扣费并占住机器人，失败/取消自动退回。

## 五、安全约定（v1.1.1）

- `web/data/` 是运行时数据目录，已写入 `.gitignore`，**不会提交到仓库**；首次部署自动生成。升级时**不要覆盖 `web/data/`**（仅整目录覆盖其余文件）。
- 不要把真实令牌、Worker Key、SMTP 密码、机器人 Cookie / user-token 写进代码或提交记录；这些只在平台后台填写并保存在 `data/settings.json` / `data/bots.json`。**私有 SMTP 文件 `web/data/smtp.json` 同样已被 `.gitignore` 忽略且外网不可访问（403），请勿强制加入 git**。
- 管理员默认密码 `admin888`，部署后请立刻修改；Worker Key 可在后台一键重置。
- 全站 POST 动作带 CSRF + **一次性表单令牌 `_ft`**（提交一次即作废，防重复提交/重放）；注册、发验证码、上传、确认导入、兑换、改密等均有频率限制。
- 注册：邮箱验证码（6 位、SHA-256 存储、默认 10 分钟有效、一次性、错 5 次作废）+ Gregwar/Captcha 图形验证码（发送验证码前必须通过）；登录连续失败达到阈值要求图形验证码、超过上限临时锁定 15 分钟。
- 会话：HttpOnly + SameSite=Lax Cookie、UA 指纹绑定、2 小时空闲超时、登录/注册/退出重建会话 ID；响应带 nosniff / X-Frame-Options / Referrer-Policy / CSP。
- 联机大厅房间号接受 `@` + 3～10 位数字（网易房间号长度不固定、每次建房可能变化；导入器 `parseTarget`/`isLobbyCode`/`isLobbyRoomCode` 与网页 `validate_target` 一致）；租赁服为 `#` + 8 位数字。
- 官网对外地址统一为 `https://build.bilibil.eu.cc/`：模板输出 `canonical` / `og:url`、`robots.txt`、`sitemap.xml` 均使用该域名（后台可改 `site_url`）；如更换域名请同步更新后台「官网域名」与仓库 Variables `JTS_API`。

更多细节见 [`docs/使用说明.md`](docs/使用说明.md)。
