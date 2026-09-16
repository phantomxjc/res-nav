<?php
/**
 * Bing 每日壁纸代理（直出图片 + HTTP 缓存 + 服务端磁盘缓存）
 * ---------------------------------------------------------------------------
 * 用法：把背景图指向本文件即可
 *   background-image: url('assets/bing.php');
 *   （index.php 已带日级串 ?d=YYYYMMDD，保证跨日自动换新）
 *
 * 设计要点：
 *   1. 直出图片 + 标准 HTTP 缓存头（次日 10:00 前浏览器不重复下载）
 *   2. 服务端磁盘缓存：一天只真正抓一次远程，之后全走本地文件（快、不超时）
 *   3. 缓存目录独立 assets/bgcache/，不会污染后台「已上传背景图」列表
 *   4. 加固原则：任何失败都不返回 500 —— 依次降级 远程图 → 陈旧缓存 → 兜底图
 *   5. 排障：访问 assets/bing.php?debug=1 输出 JSON 诊断（不含任何密钥）
 *
 * 参考 LyLme 的 bing.php 直出写法（admin@lylme.com），改为 HTTPS + 磁盘缓存 + 全兼容降级。
 * 兼容 PHP 5.4+（不使用 Throwable / 短闭包等新版语法）。
 */

// ---------- 0. 防输出污染：BOM / 空格 / 警告都不会导致 headers already sent ----------
while (ob_get_level() > 0) { @ob_end_clean(); }
ob_start();

$DEBUG = isset($_GET['debug']);
ini_set('display_errors', $DEBUG ? '1' : '0');
error_reporting($DEBUG ? E_ALL : 0);
@set_time_limit(25);
@ini_set('default_socket_timeout', '6');

$CACHE_DIR  = __DIR__ . '/bgcache';
$CACHE_FILE = $CACHE_DIR . '/bing-' . date('Ymd') . '.jpg';
$MIN_SIZE   = 10000;                       // 小于 10KB 视为无效图（多为错误页/占位图）

/** 判断函数是否被 disable_functions 禁用（function_exists 对禁用函数仍可能返回 true） */
function rn_fn_disabled($fn) {
    $d = @ini_get('disable_functions');
    if (!$d) return false;
    $list = array_map('trim', explode(',', strtolower($d)));
    return in_array(strtolower($fn), $list, true);
}

/** 发送本地文件（带缓存头）并结束脚本 */
function rn_send_file($file, $maxAge, $expires, $type) {
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', filemtime($file)) . ' GMT');
    header('Expires: ' . $expires);
    header('Cache-Control: public, max-age=' . $maxAge);
    header('Content-Type: ' . $type);
    header('Content-Length: ' . filesize($file));
    while (ob_get_level() > 0) { @ob_end_clean(); }   // 丢弃缓冲区里的警告文本
    @readfile($file);
    exit;
}

/** 抓取远端内容：优先 file_get_contents，失败回退 curl，全程静默不抛错 */
function rn_fetch($url, &$diag) {
    $ua  = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/101.0.4951.54 Safari/537.36';
    $ref = 'https://www.bing.com/';

    // 方式 A：file_get_contents
    if (@ini_get('allow_url_fopen')) {
        try {
            $ctx = @stream_context_create(array(
                'http' => array(
                    'timeout' => 5,
                    'header'  => "User-Agent: $ua\r\nReferer: $ref\r\n",
                ),
            ));
            $bin = @file_get_contents($url, false, $ctx);
            if (is_string($bin) && $bin !== '') {
                $diag['steps'][] = 'file_get_contents OK, len=' . strlen($bin);
                return $bin;
            }
            $diag['steps'][] = 'file_get_contents empty/false';
        } catch (Exception $e) {
            $diag['steps'][] = 'file_get_contents threw: ' . $e->getMessage();
        }
    } else {
        $diag['steps'][] = 'allow_url_fopen OFF, skip A';
    }

    // 方式 B：curl
    if (function_exists('curl_init') && !rn_fn_disabled('curl_init')) {
        try {
            $ch = @curl_init($url);
            if ($ch === false) {
                $diag['steps'][] = 'curl_init returned false';
            } else {
                @curl_setopt_array($ch, array(
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_TIMEOUT        => 6,
                    CURLOPT_CONNECTTIMEOUT => 4,
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_SSL_VERIFYHOST => false,
                    CURLOPT_HTTPHEADER     => array("User-Agent: $ua", 'Referer: ' . $ref),
                ));
                $r  = @curl_exec($ch);
                $ce = @curl_error($ch);
                @curl_close($ch);
                if (is_string($r) && $r !== '') {
                    $diag['steps'][] = 'curl OK, len=' . strlen($r);
                    return $r;
                }
                $diag['steps'][] = 'curl empty, err=' . ($ce ? $ce : '(none)');
            }
        } catch (Exception $e) {
            $diag['steps'][] = 'curl threw: ' . $e->getMessage();
        }
    } else {
        $diag['steps'][] = 'curl unavailable/disabled, skip B';
    }
    return false;
}

// ---------- 1. 诊断信息 ----------
$t0 = microtime(true);
$diag = array(
    'ok'              => false,
    'php'             => PHP_VERSION,
    'allow_url_fopen' => (bool)@ini_get('allow_url_fopen'),
    'curl_loaded'     => function_exists('curl_init'),
    'curl_disabled'   => rn_fn_disabled('curl_init'),
    'cache_dir'       => $CACHE_DIR,
    'cache_writable'  => false,
    'cache_file'      => basename($CACHE_FILE),
    'served_from'     => null,
    'steps'           => array(),
    'imgurl'          => null,
    'error'           => null,
);

// ---------- 2. 缓存头（成功按 Bing 更新节奏到次日 10:00；失败短缓存便于快速重试） ----------
$nowTs   = time();
$nextTen = strtotime('tomorrow 10:00:00');
$maxAge  = max(3600, $nextTen - $nowTs);
$expires = gmdate('D, d M Y H:i:s', $nextTen) . ' GMT';

// ---------- 3. 快路径：今天已缓存 → 直接本地直出（零远程请求） ----------
if (is_file($CACHE_FILE) && filesize($CACHE_FILE) > $MIN_SIZE) {
    $diag['ok']          = true;
    $diag['served_from'] = 'cache';
    if (!$DEBUG) rn_send_file($CACHE_FILE, $maxAge, $expires, 'image/jpeg');
}

// ---------- 4. 慢路径：抓远程并落盘 ----------
if (!is_dir($CACHE_DIR)) @mkdir($CACHE_DIR, 0755, true);
$diag['cache_writable'] = is_dir($CACHE_DIR) && is_writable($CACHE_DIR);

try {
    $json = rn_fetch('https://www.bing.com/HPImageArchive.aspx?format=js&idx=0&n=1', $diag);
    $imgurl = '';
    if ($json && preg_match('/"url"\s*:\s*"([^"]+)"/i', $json, $m)) {
        $rel    = $m[1];
        $imgurl = (stripos($rel, 'http') === 0) ? $rel : ('https://www.bing.com' . $rel);
    }
    $diag['imgurl'] = $imgurl ? $imgurl : null;
    $diag['steps'][] = $imgurl ? 'parsed imgurl from JSON' : 'FAILED to parse imgurl';

    if ($imgurl) {
        $bin = rn_fetch($imgurl, $diag);
        if (is_string($bin) && strlen($bin) > $MIN_SIZE) {
            $diag['ok']          = true;
            $diag['served_from'] = 'remote';
            // 落盘（原子写：tmp → rename，避免半截图）
            if ($diag['cache_writable']) {
                $tmp = $CACHE_FILE . '.tmp.' . getmypid();
                if (@file_put_contents($tmp, $bin) !== false) {
                    @chmod($tmp, 0644);
                    @rename($tmp, $CACHE_FILE);
                    $diag['steps'][] = 'saved to cache';
                }
                @unlink($tmp);
            }
            // 清理非今日的旧缓存，防止越攒越多
            foreach (glob($CACHE_DIR . '/bing-*.jpg') as $f) {
                if (basename($f) !== basename($CACHE_FILE)) @unlink($f);
            }
            if (!$DEBUG) {
                while (ob_get_level() > 0) { @ob_end_clean(); }
                header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $nowTs) . ' GMT');
                header('Expires: ' . $expires);
                header('Cache-Control: public, max-age=' . $maxAge);
                header('Content-Type: image/jpeg');
                header('Content-Length: ' . strlen($bin));
                echo $bin;
                exit;
            }
        } else {
            $diag['steps'][] = 'image too small/empty';
        }
    }
} catch (Exception $e) {
    $diag['error'] = get_class($e) . ': ' . $e->getMessage();
}

// ---------- 5. 降级：用陈旧缓存（哪怕不是今天的），好过没有图 ----------
if (!$DEBUG) {
    $stale = glob($CACHE_DIR . '/bing-*.jpg');
    if ($stale) {
        rsort($stale);                                  // 取最新的一张
        if (is_file($stale[0]) && filesize($stale[0]) > $MIN_SIZE) {
            $diag['served_from'] = 'stale-cache';
            rn_send_file($stale[0], 1800, gmdate('D, d M Y H:i:s', $nowTs + 1800) . ' GMT', 'image/jpeg');
        }
    }
}

$diag['elapsed_ms'] = (int)((microtime(true) - $t0) * 1000);

// ---------- 6. 排障模式：输出诊断 JSON ----------
if ($DEBUG) {
    while (ob_get_level() > 0) { @ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($diag, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// ---------- 7. 最终兜底：1x1 透明 GIF（不报错、不白屏，.rn-bg 的 background-color 品牌蓝托底） ----------
while (ob_get_level() > 0) { @ob_end_clean(); }
header('Expires: ' . gmdate('D, d M Y H:i:s', $nowTs + 1800) . ' GMT');
header('Cache-Control: public, max-age=1800');
header('Content-Type: image/gif');
header('Content-Length: 42');
echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
exit;
