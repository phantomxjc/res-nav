# 资源站 PHP 项目（网盘导航 + 后台 + 付费解锁）

一个轻量 PHP + **SQLite 单文件数据库**资源站系统，仿 WebStackPage 的左侧分类 + 右侧卡片布局，无需 MySQL，额外带：

> **界面风格**：后台采用 lylme_spage 同款 Light Year Admin 模板（Bootstrap5 + MDI 图标 + 柔和卡片/表格），前台参考其质感重做（浅蓝白底、半透明白卡、圆角搜索框、左侧分类导航）。UI 资产在 `assets/admin/`，前台样式在 `assets/style.css`。**无任何授权验证逻辑**，可自由使用。

- 左侧分类导航、右侧卡片式资源展示
- 卡片展示：资源名称、介绍、网盘链接徽章（左下 / 右下布局）
- **网盘链接自动识别**：粘贴网盘地址时自动判断是百度 / 夸克 / 阿里 / 123 / 蓝奏 / 天翼 / 迅雷 / 城通 / 飞猫 / 微云 / PikPak / 移动云盘 / OneDrive 等，多链接可并存
- 后台管理：分类管理、资源上架/下架、订单管理、站点设置
- 付费资源：免费资源点击直跳；付费资源先支付后解锁网盘链接
- 支付：内置「易支付 EPay」集成（notify / return 回调 + 订单查询页）
- 纯原生 PHP（无需 Composer / 框架），**SQLite 单文件数据库**，可部署到任意支持 PHP 的主机

---

## 一、在虚拟主机 / 服务器上部署

### 1. 上传文件
- 用在线文件管理器（File Manager）进到 `htdocs`（网站根目录）
- 把本项目 **所有文件/文件夹** 上传进去（直接铺在 htdocs 下最省事；也可放子目录，程序会自动适配路径）
- 确保站点目录**可写**（SQLite 会在 `data/` 下创建数据库文件）

> **无需创建 MySQL 数据库**：本站用 SQLite，数据存在 `data/resnav.db`，不需要在主机控制台建库。

### 2. 运行安装
浏览器访问 `你的域名/install.php`，在网页上填写：
- 数据库文件路径（留空用默认 `data/resnav.db`，一般不用改）
- 管理员账号、密码
- 勾选「导入示例数据」可快速看到效果
- 点「开始安装」→ 自动建库建表、写入配置 → **务必删除 install.php**

> 部署上线后，把 `config.php` 里的 `APP_DEBUG` 改为 `false`。
> **注意**：SQLite 靠文件持久化，务必保证 `data/` 目录可写且不被公开下载（建议 Web 服务器配置禁止访问 `data/`）。

---

## 二、使用说明

### 前台
- 首页：`index.php`（左侧分类、右侧卡片、顶部搜索）
- 免费资源：卡片上的网盘徽章直接打开分享页
- 付费资源：徽章变为「购买后获取」，点击进入购买页 → 支付 → 凭订单号在 `mylink.php` 查看已购链接

### 后台（`admin/`）
- 登录：`admin/login.php`
- 资源管理：上架 / 编辑 / 下架 / 删除；网盘链接每行一个，保存时**自动识别类型**
- 分类管理：增删改、上下架、排序
- 订单管理：查看订单、手动标记“已支付”（用于线下收款）
- 站点设置：站点名、标语、易支付开关与密钥、改密码

### 网盘自动识别规则
粘贴的链接按域名识别，支持：百度网盘、夸克网盘、阿里云盘、123云盘、蓝奏云、天翼云盘、迅雷云盘、城通网盘、飞猫云盘、微云、PikPak、移动云盘、OneDrive、GitHub 等，其余归为「网盘链接」。

---

## 三、接入易支付（在线付费）

在「站点设置 → 易支付配置」填写：
- 支付网关地址（如 `https://pay.xxx.com`）
- 商户 PID、商户 KEY
- 打开开关

支付走标准 EPay `submit.php` + MD5 签名：
- 异步回调：`pay/notify.php`（以它为准入账）
- 同步跳转：`pay/return.php`
- 订单查询：`mylink.php`

> 没有支付接口也能用：把付费资源当“联系站长”模式；或接入任意支持 EPay 协议的商户。

---

## 四、目录结构
```
res-nav/
├── config.php              # 数据库配置（DB_FILE 指向 SQLite 库，安装向导自动写入）
├── data/resnav.db          # SQLite 数据库文件（运行时生成，含真实数据，勿提交）
├── install.php             # 安装向导（装完删除）
├── index.php               # 前台首页（明亮目录风格）
├── detail.php              # 资源详情页（信息卡 + 下载地址）
├── assets/bright.css       # 前台明亮目录风格样式
├── buy.php                 # 购买/免费展示页
├── mylink.php              # 已购链接查询
├── _free.php               # 免费资源展示模板
├── assets/style.css        # 样式
├── includes/
│   ├── db.php              # PDO 连接 + 设置读取
│   ├── functions.php       # 网盘识别 / CSRF / 工具函数
│   └── epay.php           # 易支付表单与签名
├── pay/                   # notify / return 回调
└── admin/                 # 后台（登录/控制台/资源/分类/订单/设置）
```

## 五、安全提示
- 安装后**删除 install.php**
- 管理员密码请使用强密码
- 正式运营请将 `APP_DEBUG` 设为 `false`

---

## 六、Docker 一键部署

项目已内置 `Dockerfile` + `docker-compose.yml`，一条命令起单容器（PHP + Apache + SQLite，无 MySQL）。

### 快速开始
```bash
# 1. 准备环境变量（可选，不准备则用 .env.example 里的默认值）
cp .env.example .env
# 2. 启动（自动建 SQLite 库/表并写入配置，无需走网页安装）
docker compose up -d
# 3. 访问
#    前台：http://localhost:8080
#    后台：http://localhost:8080/admin/login.php   （默认 admin / admin123，请务必修改）
```

### 自定义
- 改端口 / 密码 / 站点名：编辑 `.env`（`WEB_PORT` / `ADMIN_PASS` / `SITE_NAME` 等）。
- 走网页安装向导（不用自动安装）：把 `.env` 里 `AUTO_INSTALL` 改为 `0`，再访问 `http://localhost:8080/install.php`。
- 上线后删除 `install.php`，并把配置里 `APP_DEBUG` 设为 `false`。

### 镜像说明
- 基础镜像 `php:8.2-apache`，已启用 `pdo_sqlite` / `curl` / `mbstring`。
- `docker/` 目录仅放容器启动用的 CLI 脚本，已在 Apache 层 `Require all denied` 禁止 HTTP 访问。
- SQLite 库文件落在 `data/resnav.db`，由 `resnav_data` 卷持久化，重建容器不丢数据。

---

## 七、开源与 GitHub

- 仓库已配置 `.gitignore`，**不会提交** `config.php`、`data/`（含真实数据的 SQLite 库）、`.env`、`res-nav.zip`。
- 发布前已做隐私核查：代码中无硬编码密钥 / Token / API Key（易支付密钥均在后台填写，不入库）。
- 推送到你自己的 GitHub 仓库即可；做公开镜像时记得改默认管理员密码。

---

## 八、推送即自动发布 Docker 镜像（GitHub Actions）

本项目已内置 `.github/workflows/docker-publish.yml`。你**只要把代码 push 到 GitHub 的 `main` 分支**（或打 `v*` 标签），GitHub 会自动：

1. 检出代码 → 用官方 `php:8.2-apache` 构建镜像；
2. 同时构建 **linux/amd64 与 linux/arm64** 双架构（飞牛 NAS 等 ARM 设备也能直接跑）；
3. 把镜像推送到 **GitHub Container Registry (GHCR)**，地址为：

   ```
   ghcr.io/phantomxjc/res-nav:latest
   ghcr.io/phantomxjc/res-nav:sha-<提交短哈希>
   ghcr.io/phantomxjc/res-nav:<版本号>   # 仅打 v* 标签时
   ```

镜像已设为**公开**，无需登录即可拉取。全程**不需要配置任何密钥 / PAT**——登录用的是仓库自带的 `GITHUB_TOKEN`，权限 `packages: write` 已在工作流里声明。

### 发布后怎么一键部署（任意机器）
发布版 compose 已内置官方镜像地址，拉镜像即可，免去本地 build：

```bash
# 1) 只取这两个文件即可部署：docker-compose.prod.yml 和 .env.example
#    （GitHub 仓库根目录可直接下载）
# 2) 准备环境变量（务必改掉默认管理员密码！）
cp .env.example .env
vi .env
# 3) 一键拉起（自动建表 + 写配置，无需网页安装）
docker compose -f docker-compose.prod.yml up -d
# 4) 访问 http://localhost:8080
#    后台：http://localhost:8080/admin/login.php
```

> 若你 fork 了仓库想用自己的镜像，在 `.env` 里把 `RES_NAV_IMAGE` 改成 `ghcr.io/<你的用户名>/res-nav:latest` 即可覆盖默认值。

### 方式二：纯 docker run（不依赖 compose 文件）
镜像本身不依赖 compose，把环境变量和卷直接写在命令里即可，效果完全一样。

> ⚠️ 请**整条复制下面这一行**（已写成单行）。多行命令里的 `\` 换行在聊天/网页复制时容易丢失，残留的 `\ ` 会让 Docker 报 `invalid reference format`。

```bash
docker run -d --name resnav-web --restart unless-stopped -p 8080:80 -e ADMIN_USER=admin -e 'ADMIN_PASS=改成强密码' -e 'SITE_NAME=我的资源站' -e AUTO_INSTALL=1 -v resnav_data:/var/www/html/data ghcr.io/phantomxjc/res-nav:latest
```

> 密码 / 站点名用单引号包住，可含 `@`、中文等特殊字符；改端口只改 `-p` 左边数字（如 `-p 9000:80`）。

参数说明：
- `-p 8080:80`：宿主 8080 → 容器 80；改左边数字即可换端口（如 `-p 9000:80`）。
- `-v resnav_data:/var/www/html/data`：SQLite 数据库持久化到具名卷，删容器不丢数据，也可换成宿主目录 `-v /opt/resnav/data:/var/www/html/data`。
- `ADMIN_PASS`：**首次启动生效**，务必改成强密码。
- `AUTO_INSTALL=1`：首次启动自动建库建表 + 写 `config.php`。

日常运维：
```bash
docker logs -f resnav-web        # 看日志
docker restart resnav-web        # 重启
docker pull ghcr.io/phantomxjc/res-nav:latest && docker rm -f resnav-web   # 更新镜像后需重建容器（数据卷保留）
```
> 注意：更新镜像后要 `docker rm -f` 再重新 `run`（同一容器名不能重复创建），数据卷 `resnav_data` 会自动挂回，数据不丢。嫌麻烦就用上面的 compose 方式，改镜像后一条 `up -d` 自动重建。

### 第一次发布后务必检查
- **镜像可见性**：GHCR 新推送的包默认可能是「私有」。公开仓库建议在
  GitHub → 头像 → Packages → `res-nav` → Settings → Change visibility 改为 **Public**，
  否则别人 `docker pull` 会 403。
- **改默认密码**：`.env` 里的 `ADMIN_PASS` 上线前务必修改（默认值仅用于本地测试）。
- **删除 install.php**：正式对外前删掉，并把 `APP_DEBUG` 设为 `false`。

> 本地调试想自己 build 镜像（不走 GitHub）时，用原来的 `docker-compose.yml`（`build: .`）即可。

---

## 九、迁移已有数据（SQLite）

SQLite 的迁移非常简单——**数据库就是一个文件** `data/resnav.db`。

### 从旧版 SQLite 站迁移
直接把旧站的 `data/resnav.db` 整个拷到新站的 `data/` 目录即可。若表结构较旧，访问一次 `tools/migrate.php` 补字段（用完删除）。

### 从 MySQL 旧站迁移
旧版曾用 MySQL，如需要把旧数据搬过来：
1. 在旧站用 phpMyAdmin 导出各表数据（CSV / SQL）；
2. 新站先自动安装建好 SQLite 库（得到 `data/resnav.db`）；
3. 用一个小脚本把 CSV 数据 `INSERT` 进对应表（categories / resources / resource_links / orders / settings / admins）；
4. 拷贝完成后登录后台核对。

> **只搬代码、不要旧数据**：直接 `cp .env.example .env && docker compose up -d` 即可，登录用 `.env` 里的 `ADMIN_USER` / `ADMIN_PASS`，上线前务必改掉默认密码。

### 备份
SQLite 备份 = 复制文件。建议定期把 `data/resnav.db` 复制到安全位置（停机或 WAL 检查点后复制最稳妥）：
```bash
docker compose exec web sh -c 'sqlite3 /var/www/html/data/resnav.db "VACUUM INTO ..."'
# 或停容器后直接复制 data 卷里的 resnav.db
```
