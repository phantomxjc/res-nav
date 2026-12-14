<?php
session_start();
// config.php 由本向导生成，首次安装时它并不存在 —— 这里必须"存在才加载"，
// 否则 config 一旦丢失就会致命 500，连安装向导都进不去，形成无法自愈的死锁。
if (is_file(__DIR__ . '/config.php')) {
    require __DIR__ . '/config.php';
}
if (!defined('DB_FILE')) define('DB_FILE', __DIR__ . '/data/resnav.db');
if (!defined('APP_DEBUG')) define('APP_DEBUG', true);   // 安装阶段默认开调试，便于看到具体错误

require __DIR__ . '/includes/functions.php';

/**
 * 优雅检测是否已安装（连不上库也不会白屏）
 */
function _installed_safe() {
    try {
        return setting('installed') === '1';
    } catch (Exception $e) {
        return false;
    }
}
if (_installed_safe() && !isset($_GET['force'])) {
    die('系统已安装。如需重装，请访问 install.php?force=1（重装会清空数据）。');
}

$error = '';
$ok = false;

$sql = [
    "CREATE TABLE IF NOT EXISTS categories (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name VARCHAR(50) NOT NULL,
        icon VARCHAR(50) DEFAULT 'mdi-folder-outline',
        sort INT DEFAULT 0,
        status TINYINT DEFAULT 1
    )",
    "CREATE TABLE IF NOT EXISTS resources (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        cat_id INT NOT NULL DEFAULT 1,
        title VARCHAR(200) NOT NULL,
        description VARCHAR(1000) DEFAULT '',
        price DECIMAL(10,2) NOT NULL DEFAULT 0,
        status TINYINT DEFAULT 1,
        wechat_url VARCHAR(600) NULL,
        created_at DATETIME,
        size VARCHAR(60) DEFAULT '',
        language VARCHAR(60) DEFAULT '',
        os_env VARCHAR(120) DEFAULT '',
        views INT DEFAULT 0,
        downloads INT DEFAULT 0,
        updated_at VARCHAR(40) DEFAULT ''
    )",
    "CREATE TABLE IF NOT EXISTS resource_links (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        resource_id INT NOT NULL,
        pan_type VARCHAR(20),
        url VARCHAR(600) NOT NULL,
        code VARCHAR(32) NULL
    )",
    "CREATE INDEX IF NOT EXISTS idx_res ON resource_links(resource_id)",
    "CREATE TABLE IF NOT EXISTS orders (
        id VARCHAR(32) PRIMARY KEY,
        resource_id INT NOT NULL,
        amount DECIMAL(10,2),
        status VARCHAR(10) DEFAULT 'unpaid',
        contact VARCHAR(100) DEFAULT '',
        trade_no VARCHAR(64) DEFAULT '',
        created_at DATETIME,
        paid_at DATETIME NULL
    )",
    "CREATE TABLE IF NOT EXISTS settings (
        k VARCHAR(50) PRIMARY KEY,
        v TEXT
    )",
    "CREATE TABLE IF NOT EXISTS admins (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username VARCHAR(50) UNIQUE,
        password VARCHAR(255),
        created_at DATETIME
    )",
    "CREATE TABLE IF NOT EXISTS friend_links (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name VARCHAR(60) NOT NULL,
        url VARCHAR(600) NOT NULL,
        description VARCHAR(300) DEFAULT '',
        status VARCHAR(12) DEFAULT 'pending',
        ip VARCHAR(45) DEFAULT '',
        created_at DATETIME,
        approved_at DATETIME NULL
    )",
];

/**
 * 把 SQLite 库文件路径写回 config.php（无需手动改文件）
 */
function write_config_db($dbFile) {
    $file = __DIR__ . '/config.php';
    $content = "<?php\n"
         . "/**\n * 数据库配置（由 install.php 安装向导自动生成，SQLite 单文件）\n */\n"
         . "define('DB_FILE', " . var_export($dbFile, true) . ");\n\n"
         . "/** 调试模式：上线运行后请改为 false */\ndefine('APP_DEBUG', false);\n";
    if (@file_put_contents($file, $content) === false) return false;
    @chmod($file, 0644);
    return true;
}

function seed_sample($pdo) {
    $cat = $pdo->prepare('INSERT INTO categories (name,icon,sort) VALUES (?,?,?)');
    $cat->execute(['软件工具', 'mdi-wrench', 1]); $cid1 = $pdo->lastInsertId();
    $cat->execute(['学习教程', 'mdi-book-open-page-variant-outline', 2]); $cid2 = $pdo->lastInsertId();
    $cat->execute(['影视资源', 'mdi-movie-open-outline', 3]); $cid3 = $pdo->lastInsertId();

    $res = $pdo->prepare("INSERT INTO resources (cat_id,title,description,price,status,wechat_url,created_at) VALUES (?,?,?,?,?,?,datetime('now'))");
    $res->execute([$cid1, '示例免费资源：常用装机包', '这是一个免费示例，点击网盘即可直接跳转。', 0, 1, 'https://mp.weixin.qq.com/s/exampleDemo']);
    $rid1 = $pdo->lastInsertId();
    $res->execute([$cid2, '示例付费资源：进阶教程合集', '付费示例，需购买后才能获取网盘链接。', 9.90, 1, null]);
    $rid2 = $pdo->lastInsertId();

    $link = $pdo->prepare('INSERT INTO resource_links (resource_id,pan_type,url) VALUES (?,?,?)');
    $link->execute([$rid1, 'baidu', 'https://pan.baidu.com/s/1exampleFree']);
    $link->execute([$rid1, 'quark', 'https://pan.quark.cn/s/1exampleFree']);
    $link->execute([$rid2, 'quark', 'https://pan.quark.cn/s/1examplePaid']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $error = '表单校验失败，请重试。';
    } else {
        // SQLite：库文件路径默认 data/resnav.db，不填则用默认
        $dbFile = trim($_POST['db_path'] ?? '');
        if ($dbFile === '') {
            $dbFile = DB_FILE;                       // 默认绝对路径（基于 __DIR__）
        } elseif ($dbFile[0] !== '/' && $dbFile[1] !== ':') {
            $dbFile = __DIR__ . '/' . ltrim($dbFile, './');   // 相对路径转绝对路径
        }
        $u = trim($_POST['username'] ?? '');
        $p = $_POST['password'] ?? '';
        $p2 = $_POST['password2'] ?? '';

        if ($u === '' || strlen($u) < 3) {
            $error = '管理员账号至少 3 个字符。';
        } elseif (strlen($p) < 6) {
            $error = '管理员密码至少 6 位。';
        } elseif ($p !== $p2) {
            $error = '两次输入的密码不一致。';
        } else {
            try {
                $dir = dirname($dbFile);
                if (!is_dir($dir)) @mkdir($dir, 0775, true);
                $pdo = new PDO('sqlite:' . $dbFile, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
                $pdo->exec('PRAGMA journal_mode=WAL');
                $pdo->exec('PRAGMA busy_timeout=10000');

                foreach ($sql as $s) $pdo->exec($s);

                $defaults = [
                    'installed'     => '1',
                    'site_name'     => '我的资源站',
                    'site_desc'     => '精选资源 · 一键直达',
                    'site_footer'   => '© 2026 我的资源站 · 精选资源导航 · 发现好资源 · 分享好资源',
                    'epay_api'      => '',
                    'epay_pid'      => '',
                    'epay_key'      => '',
                    'epay_enabled'  => '0',
                    'bg_mode'       => 'bing',
                    'bg_image'      => '',
                    'bg_url'        => '',
                    'bg_api_url'    => 'https://loremflickr.com/1920/1080/landscape,nature,mountain,forest',
                    'card_opacity'  => '0.72',
                    'side_opacity'  => '0.36',
                ];
                $ins = $pdo->prepare('INSERT OR REPLACE INTO settings (k,v) VALUES (?,?)');
                foreach ($defaults as $k => $v) $ins->execute([$k, $v]);

                $pdo->exec('DELETE FROM admins');
                $pdo->prepare("INSERT INTO admins (username,password,created_at) VALUES (?,?,datetime('now'))")
                    ->execute([$u, password_hash($p, PASSWORD_DEFAULT)]);

                if (!empty($_POST['sample'])) {
                    seed_sample($pdo);
                }

                // 把库文件路径写回 config.php
                if (!write_config_db($dbFile)) {
                    throw new Exception('无法写入 config.php，请检查站点目录是否可写。');
                }
                $ok = true;
            } catch (Exception $e) {
                $error = '安装失败' . (defined('APP_DEBUG') && APP_DEBUG ? '：' . $e->getMessage() : '');
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>安装 - 资源站</title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="login-box">
    <h2 style="margin-top:0;color:#2563eb;">资源站安装向导</h2>
    <?php if ($ok): ?>
        <div class="notice ok">安装成功！SQLite 数据库已创建，路径已写入 config.php。</div>
        <p style="color:#475569;font-size:13px;">为安全起见，请手动删除本目录下的 <b>install.php</b> 文件。</p>
        <p><a class="btn" href="index.php">进入前台首页</a></p>
        <p style="margin-top:12px;"><a class="btn gray" href="admin/login.php">进入后台</a></p>
    <?php else: ?>
        <?php if ($error): ?><div class="notice err"><?= e($error) ?></div><?php endif; ?>
        <p style="font-size:13px;color:#64748b;line-height:1.6;">
            本站使用 <b>SQLite 单文件数据库</b>，无需另建 MySQL。数据保存在 <b>data/resnav.db</b>，
            请确保站点目录可写。一般保持默认即可，无需修改路径。
        </p>
        <form method="post">
            <?= csrf_field() ?>
            <div class="form-row">
                <label>数据库文件路径（选填，留空用默认 data/resnav.db）</label>
                <input name="db_path" value="<?= e($_POST['db_path'] ?? '') ?>" placeholder="data/resnav.db（相对路径）或绝对路径">
            </div>
            <hr style="border:none;border-top:1px dashed #e2e8f0;margin:18px 0;">
            <div class="form-row">
                <label>管理员账号</label>
                <input name="username" required value="<?= e($_POST['username'] ?? '') ?>">
            </div>
            <div class="form-row">
                <label>管理员密码（≥6 位）</label>
                <input type="password" name="password" required>
            </div>
            <div class="form-row">
                <label>确认密码</label>
                <input type="password" name="password2" required>
            </div>
            <div class="form-row">
                <label><input type="checkbox" name="sample" value="1" checked> 导入示例数据（便于快速看到效果）</label>
            </div>
            <button class="btn" style="width:100%;">开始安装</button>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
