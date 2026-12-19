# JTS Build

网易《我的世界》中国版建筑导入云平台：用户在网页上传建筑文件（`.bdx` / `.schematic` / `.schem` / `.mcworld` / `.mcstructure` / `.litematic` / `.nbt`），平台解析方块数并按积分计费，确认后由 Worker 调用导入器进入 `#租赁服` 或 `@联机大厅` 放置建筑。

本仓库同时是**云托管部署源**（`web/`）与**GitHub Actions 版 Worker**（`.github/workflows/worker.yml`）的载体：**不需要常开的电脑，也不需要 SSH**。

## 组件

| 路径 | 说明 |
|---|---|
| `web/` | PHP 平台：用户端 + 管理后台 + 工单 + 激活码 + 积分 + Worker API（PHP 7.0+，JSON 文件存储，无需数据库） |
| `importer/` | Go 源码：导入器 `jtsbuild`（`cmd/a`）与执行器 `jtsworker`（`cmd/jtsworker`） |
| `.github/workflows/worker.yml` | GitHub Actions 云端 Worker：构建 Linux 版程序并处理队列 |
| `Dockerfile` | 可选：容器型云托管一键构建平台（PHP 8.3 内置服务器） |
| `deploy/start-worker.bat` | Windows 本机跑 Worker 的启动脚本（可选） |
| `docs/使用说明.md` | 平台完整使用说明（功能、计费、管理后台、常见问题） |

---

## 一、部署平台到云托管（无 SSH）

### 方式 A：PHP 虚拟主机 / 支持 PHP 的云托管（推荐）

1. 站点根目录指向本仓库的 `web/` 目录（或把 `web/` 里的全部文件上传到站点目录；子目录如 `/jts/` 也可）。
2. 要求：**PHP 7.0 及以上**（实测 8.3；不依赖 curl、mbstring 扩展）、无需数据库；`web/data/` 对 PHP 可写。
3. 上传大小：站点 `php.ini` 的 `upload_max_filesize` ≥ 200M、`post_max_size` ≥ 210M（后台「系统设置 → 部署检查」可看到当前值；也可在后台调小单文件上限）。
4. 保护数据目录（内含机器人凭据、用户、任务）：
   - Apache：仓库自带的 `web/data/.htaccess` 自动生效，无需配置；
   - **Nginx：必须手动添加** `location ^~ /data/ { deny all; }`；
   - PHP 内置服务器（Dockerfile / 本地）：`web/router.php` 已拦截 `/data` 与隐藏文件（返回 403）。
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

### 一次性设置（GitHub 网页上点几下）

1. 打开仓库 **Settings → Secrets and variables → Actions**：
   - **Variables** 标签 → *New repository variable*：名称 `JTS_API`，值 = 你的平台地址（到 `index.php` 所在目录，**不带** `api.php`，例如 `https://jts.example.com` 或 `https://example.com/jts`）。
   - **Secrets** 标签 → *New repository secret*：名称 `JTS_WORKER_KEY`，值 = 平台「管理后台 → 系统设置」里显示的 **Worker Key**。
2. 打开仓库 **Actions** 标签 → 左侧 **JTS Worker** → **Run workflow**（分支 `main`）→ 运行变绿即部署成功；此时平台首页/系统设置里的「执行器」显示在线。
3. 让平台自动唤醒（推荐，秒级响应）：平台「管理后台 → 系统设置 → **GitHub Actions 自动唤醒**」：
   - 勾选「启用自动唤醒」；
   - GitHub 仓库填 `fhgg4554/JTSBuild`，工作流 `worker.yml`，分支 `main`；
   - GitHub 令牌：在 GitHub → Settings → Developer settings → Personal access tokens → **Fine-grained tokens** 新建，Repository access 只选 `JTSBuild`，权限给 **Actions: Read and write**（Classic 令牌则勾 `repo` + `workflow`）；粘贴后保存，再点「立即触发一次（测试）」验证。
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

## 五、安全约定

- `web/data/` 是运行时数据目录，已写入 `.gitignore`，**不会提交到仓库**；首次部署自动生成。
- 不要把真实令牌、Worker Key、机器人 Cookie / user-token 写进代码或提交记录；机器人凭据只在平台后台填写。
- 管理员默认密码 `admin888`，部署后请立刻修改；Worker Key 可在后台一键重置。

更多细节见 [`docs/使用说明.md`](docs/使用说明.md)。
