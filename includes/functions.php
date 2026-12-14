<?php
require_once __DIR__ . '/db.php';

/**
 * 清洗字符串中"不可见 / 无法渲染"的杂字符
 * - 过滤掉零宽空格、ZWJ、变体选择符、私有区段、控制字符等
 * - 这些字符经常让"phantomxjc????"这类乱码呈现在浏览器里
 * - 只保留：可见 Unicode + 换行 / 制表符
 */
function clean_text($s) {
    if ($s === null) return '';
    $s = (string) $s;
    if ($s === '') return '';
    // 1. 剥离所有控制字符（除了 \n \r \t）和零宽/格式字符 / 私有区段
    $s = preg_replace(
        '/[\x00-\x08\x0B-\x1F\x7F'                  // ASCII 控制字符（\n\t\r 之外）
        . '\x{200B}-\x{200F}'                         // 零宽空格 / ZWNJ / ZWJ / LRM/RLM
        . '\x{202A}-\x{202E}'                         // 双向文本控制
        . '\x{2060}-\x{2064}'                         // 不可见算子 / 命名空间
        . '\x{FE00}-\x{FE0F}'                         // 变体选择符（VS1-VS16，emoji 修饰）
        . '\x{E0100}-\x{E01EF}'                       // 高级变体选择符
        . '\x{E0000}-\x{E007F}'                       // 标签区段（emoji flag 等）
        . '\x{F0000}-\x{FFFFD}'                       // 私有区段
        . '\x{100000}-\x{10FFFD}]/u',                 // 补充私有区段 A/B
        '',
        $s
    );
    return trim($s);
}

/** HTML 转义（默认先 clean_text 一遍，杜绝乱码方块） */
function e($s) {
    return htmlspecialchars(clean_text($s), ENT_QUOTES, 'UTF-8');
}

/** 生成网站根 URL（自动剥离 /admin 或 /pay 子目录） */
function site_url($path = '') {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $dir = preg_replace('#/(admin|pay)$#', '', rtrim($dir, '/'));
    return ($https ? 'https' : 'http') . '://' . $host . $dir . '/' . ltrim($path, '/');
}

/** 从文本中抠出第一个 http(s) 真实链接（屏蔽 CJK / 全角标点等非链接字符） */
function extract_first_url($text) {
    if (preg_match('~https?://[A-Za-z0-9\-._:/?#\[\]@!$&\'()*+,;=%]+~i', $text, $m)) {
        return rtrim($m[0], '。，、）；),.;:');
    }
    return '';
}

/** 从文本中提取提取码 / 访问码 / 密码（如「提取码：abcd」或「pwd=abcd」） */
function extract_pan_code($text) {
    if (preg_match('~(?:提取码|提取密码|访问码|密码)\s*[:：]?\s*([A-Za-z0-9]{3,12})~u', $text, $m)) {
        return $m[1];
    }
    if (preg_match('~(?:[?&#/]pwd=)([A-Za-z0-9]{3,12})~i', $text, $m)) {
        return $m[1];
    }
    return '';
}

/** 从整段分享文案中自动提取资源名称（书名号 / 文件名 / 引号包裹） */
function extract_resource_name($text) {
    // 1. 「中文书名号」/【】/ “”
    if (preg_match('~[「【“]([^」】”]{1,60})[」】”]~u', $text, $m)) {
        return trim($m[1]);
    }
    // 2. 带常见扩展名的文件名（支持中文）
    if (preg_match('~([\p{L}\p{N}_\-.]+\.(?:rar|zip|7z|tar|gz|tgz|bz2|exe|apk|ipa|pdf|mp4|mkv|avi|mov|docx?|xlsx?|pptx?|txt|iso|dmg|deb|rpm|msi|img|torrent|epub|mobi))~iu', $text, $m)) {
        return trim($m[1]);
    }
    // 3. 引号包裹的内容
    if (preg_match('~["\']([^"\']{2,60})["\']~u', $text, $m)) {
        return trim($m[1]);
    }
    return '';
}

/** 根据 URL 识别网盘 / 网站类型，返回 [type, label, color] */
function pan_identify($url) {
    $host = strtolower((string)(parse_url(trim((string)$url), PHP_URL_HOST) ?: ''));
    $rules = [
        ['/^pan\.baidu\.com$/',            'baidu',  '百度网盘', '#4e6ef2'],
        ['/(^|\.)quark\.cn$/',             'quark',  '夸克网盘', '#00b1ff'],
        ['/(^|\.)aliyundrive\.com$|(^|\.)alipan\.com$/', 'aliyun', '阿里云盘', '#ff7300'],
        ['/(^|\.)123pan\.com$|(^|\.)123654\.com$/',       '123',   '123云盘', '#4285f4'],
        ['/lanzou|lanzn/',                 'lanzou', '蓝奏云',   '#3b82f6'],
        ['/(^|\.)189\.cn$/',              'tianyi', '天翼云盘', '#e60012'],
        ['/(^|\.)xunlei\.com$/',          'xunlei', '迅雷云盘', '#00a0ff'],
        ['/(^|\.)ctfile\.com$/',          'ctfile', '城通网盘', '#f59e0b'],
        ['/(^|\.)feimaoyun\.com$/',       'feimao', '飞猫云盘', '#8b5cf6'],
        ['/(^|\.)weiyun\.com$/',          'weiyun', '微云',     '#10b981'],
        ['/(^|\.)mypikpak\.com$/',        'pikpak', 'PikPak',  '#6366f1'],
        ['/(^|\.)caiyun\.(feixin\.)?10086\.cn$/', 'yidong', '移动云盘', '#0ea5e9'],
        ['/(^|\.)onedrive\.com$|(^|\.)1drv\.ms$/', 'onedrive', 'OneDrive', '#0078d4'],
        ['/(^|\.)github\.com$/',          'github', 'GitHub',  '#24292f'],
        ['/(^|\.)google\.com$|(^|\.)googleusercontent\.com$/', 'google', 'Google Drive', '#34a853'],
    ];
    foreach ($rules as $r) {
        if (preg_match($r[0], $host)) {
            return ['type' => $r[1], 'label' => $r[2], 'color' => $r[3]];
        }
    }
    // 未命中任何已知网盘 → 视为普通网站
    return ['type' => 'website', 'label' => '网站链接', 'color' => '#64748b'];
}

/**
 * 解析单行（可是一整段分享文案）为结构化链接
 * 返回 null 表示该行无可用链接；否则返回 [url, type, label, color, code]
 * 支持编辑回显约定的 "url #码:CODE" 格式
 */
function parse_link_line($line) {
    $line = clean_text($line);
    if ($line === '') return null;
    $code = '';
    if (preg_match('/^(.*?)\s*#码:(\S+)\s*$/u', $line, $m)) {
        $line = $m[1];
        $code = $m[2];
    }
    $url = extract_first_url($line);
    if (!$url) {
        // 没有 http 链接：仅当整段"确实像一个裸域名"时才当作网站，
        // 否则（如文件名 C盘清道夫v2.0.rar / 版本号 v2.0）一律跳过，
        // 避免把文件名里的 "v2.0.rar" 误判成域名 → 凭空造出 https://v2.0.rar → 网站链接
        if (preg_match('/\b([a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}\b/i', $line, $m)) {
            $host = $m[0];
            $extBlack = 'rar|zip|7z|tar|gz|tgz|bz2|exe|apk|ipa|pdf|mp4|mkv|avi|mov|docx?|xlsx?|pptx?|txt|iso|dmg|deb|rpm|msi|img|torrent|epub|mobi';
            if (!preg_match('/\.(?:' . $extBlack . ')$/i', $host)) {
                $url = 'https://' . $host;
            }
        }
        if (!$url) return null;
    }
    $info = pan_identify($url);
    if ($code === '') $code = extract_pan_code($line);
    $info['url'] = $url;
    $info['code'] = $code;
    return $info;
}

/** 兼容旧调用的包装：仅做类型识别 */
function pan_detect($url) {
    return pan_identify($url);
}

/** 懒迁移：为旧库补详情页扩展字段（幂等，失败不影响主流程） */
function ensure_resource_extras() {
    static $done = false;
    if ($done) return;
    $defs = [
        'size'      => "VARCHAR(60) DEFAULT ''",
        'language'  => "VARCHAR(60) DEFAULT ''",
        'os_env'    => "VARCHAR(120) DEFAULT ''",
        'views'     => "INT DEFAULT 0",
        'downloads' => "INT DEFAULT 0",
        'updated_at'=> "VARCHAR(40) DEFAULT ''",
    ];
    foreach ($defs as $col => $def) {
        try {
            if (!table_has_col('resources', $col)) db()->exec("ALTER TABLE resources ADD COLUMN $col $def");
        } catch (\Throwable $e) { /* 忽略：无权限时详情页优雅降级 */ }
    }
    $done = true;
}

/** 通用：表是否含某字段（SQLite 用 PRAGMA table_info） */
function table_has_col($table, $col) {
    static $cache = [];
    $key = $table . '.' . $col;
    if (array_key_exists($key, $cache)) return $cache[$key];
    try {
        $cols = db()->query('PRAGMA table_info(' . preg_replace('/[^a-z_]/','',$table) . ')')->fetchAll();
        $found = false;
        foreach ($cols as $c) { if ($c['name'] === $col) { $found = true; break; } }
        $cache[$key] = $found;
    } catch (\Throwable $e) {
        $cache[$key] = false;
    }
    return $cache[$key];
}

/** resources 表是否含某个可选字段（详情页扩展字段，旧库兼容） */
function res_has_col($col) {
    return table_has_col('resources', $col);
}

/** resource_links 表是否含 code 字段（旧库兼容，避免 INSERT 报错） */
function rl_has_code() {
    return table_has_col('resource_links', 'code');
}

/** resources 表是否含 wechat_url 字段（旧库兼容：未迁移时优雅忽略公众号链接） */
function res_has_wechat() {
    return table_has_col('resources', 'wechat_url');
}

/** 写入单条设置（KV 表，重复则覆盖；SQLite 用 INSERT OR REPLACE） */
function set_setting($k, $v) {
    db()->prepare('INSERT OR REPLACE INTO settings (k,v) VALUES (?,?)')
        ->execute([$k, (string)$v]);
}

/** 表是否存在（SQLite 查 sqlite_master） */
function table_exists($table) {
    static $cache = [];
    if (array_key_exists($table, $cache)) return $cache[$table];
    try {
        $st = db()->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=?");
        $st->execute([$table]);
        $cache[$table] = (bool)$st->fetchColumn();
    } catch (\Throwable $e) {
        $cache[$table] = false;
    }
    return $cache[$table];
}

/** 友链申请表：若库里没有则自动创建（兼容老站点未重装的情况，避免手动迁移） */
function ensure_friendlinks() {
    try {
        if (!table_exists('friend_links')) {
            db()->exec("CREATE TABLE IF NOT EXISTS friend_links (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name VARCHAR(60) NOT NULL,
                url VARCHAR(600) NOT NULL,
                description VARCHAR(300) DEFAULT '',
                status VARCHAR(12) DEFAULT 'pending',
                ip VARCHAR(45) DEFAULT '',
                created_at DATETIME,
                approved_at DATETIME NULL
            )");
        }
    } catch (\Throwable $e) {
        // 数据库未配置等情况，忽略（调用方已 try/catch）
    }
}

/* ==========================================================================
   背景图管理（后台「外观与背景」用）
   - 上传的图片统一存到 assets/bg/
   - 跳过 Bing 每日图（YYYY-MM-DD.jpg）与 fallback.jpg，互不干扰
   ========================================================================== */
function bg_upload_dir() {
    $d = __DIR__ . '/../assets/bg';
    if (!is_dir($d)) @mkdir($d, 0755, true);
    return $d;
}

/** 处理上传的背景图，成功返回文件名（存库用），失败返回 null */
function bg_handle_upload($file) {
    $dir = bg_upload_dir();
    if (!is_writable($dir)) return null;
    if (empty($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) return null;
    if ($file['size'] > 5 * 1024 * 1024) return null;          // 限 5MB

    $name = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($file['name']));
    $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','gif','webp'], true)) return null;

    // 不允许覆盖 Bing 每日图
    if (preg_match('/^\d{4}-\d{2}-\d{2}\.jpg$/i', $name)) $name = 'u_' . $name;
    // 校验真实图片类型
    if (@getimagesize($file['tmp_name']) === false) return null;

    $base   = pathinfo($name, PATHINFO_FILENAME);
    $target = $dir . '/' . $base . '_' . substr(md5(uniqid('', true)), 0, 8) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $target)) return null;
    @chmod($target, 0644);
    return basename($target);
}

/** 列出已上传的自定义背景图（不含 Bing 每日图） */
function bg_list_images() {
    $dir = bg_upload_dir();
    $out = [];
    foreach (glob($dir . '/*.{jpg,jpeg,png,gif,webp}', GLOB_BRACE) as $f) {
        $b = basename($f);
        if (preg_match('/^\d{4}-\d{2}-\d{2}\.jpg$/i', $b)) continue;
        if ($b === 'fallback.jpg') continue;
        $out[] = ['name' => $b, 'mtime' => filemtime($f), 'size' => filesize($f)];
    }
    usort($out, function ($a, $b) { return $b['mtime'] - $a['mtime']; });
    return $out;
}

/** 文件名是否存在于背景目录（防目录穿越） */
function bg_file_exists($name) {
    $name = basename($name);
    return is_file(bg_upload_dir() . '/' . $name);
}

/** 删除背景图；若当前正用它，则清空 bg_image 并退回 Bing，避免前台变空白 */
function bg_delete_image($name) {
    $name = basename($name);
    if (strpos($name, '..') !== false) return false;
    $f = bg_upload_dir() . '/' . $name;
    if (!is_file($f) || preg_match('/^\d{4}-\d{2}-\d{2}\.jpg$/i', $name)) return false;
    @unlink($f);
    if (setting('bg_image') === $name) {
        set_setting('bg_image', '');
        set_setting('bg_mode', 'bing');   // 删掉正在用的图后自动退回 Bing，避免空白背景
    }
    return true;
}

/** 生成 CSRF token */
function csrf_token() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}
function csrf_field() {
    return '<input type="hidden" name="_token" value="' . csrf_token() . '">';
}
function csrf_check() {
    return isset($_POST['_token']) && hash_equals($_SESSION['csrf'] ?? '', $_POST['_token']);
}

/** 截断文本 */
function cut($s, $len = 60) {
    $s = strip_tags((string)$s);
    if (mb_strlen($s, 'UTF-8') > $len) {
        return mb_substr($s, 0, $len, 'UTF-8') . '…';
    }
    return $s;
}

/** 老库兜底：确保 categories 表含 icon 列（否则 SELECT * 会出错，导致前台 500） */
function ensure_category_icon() {
    try {
        db()->query('SELECT icon FROM categories LIMIT 1');
    } catch (Exception $e) {
        try {
            db()->exec("ALTER TABLE categories ADD COLUMN icon VARCHAR(50) NOT NULL DEFAULT 'mdi-folder-outline'");
        } catch (\Throwable $e2) {}
    }
}
