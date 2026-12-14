<?php
header('Content-Type: application/json; charset=utf-8');
require __DIR__ . '/includes/functions.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// 确保友链表存在（老站点未重装也能正常申请）
ensure_friendlinks();

function fl_json($ok, $msg) {
    echo json_encode(['ok' => $ok, 'msg' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') fl_json(false, '请求方式错误');

// 表单 token 校验（由 index.php 注入，防止基础 CSRF / 重复提交）
if (!isset($_POST['_token']) || !hash_equals($_SESSION['fl_token'] ?? '', $_POST['_token'])) {
    fl_json(false, '表单已过期，请刷新页面后重试');
}

$name = clean_text($_POST['name'] ?? '');
$url  = trim($_POST['url'] ?? '');
$desc = clean_text($_POST['description'] ?? '');
$ip   = $_SERVER['REMOTE_ADDR'] ?? '';

if ($name === '' || mb_strlen($name, 'UTF-8') > 40) {
    fl_json(false, '请填写站点名称（不超过 40 字）');
}
// 仅接受 http(s) 链接，且不能只是域名（避免空 path 误判）
if (!preg_match('~^https?://[^\s/$.?#].[^\s]*$~i', $url)) {
    fl_json(false, '请填写有效的 http(s) 链接');
}
if (mb_strlen($desc, 'UTF-8') > 120) {
    $desc = mb_substr($desc, 0, 120, 'UTF-8');
}

// 基础防刷：同一 IP 60 秒内最多提交 3 条待审申请
try {
    $stmt = db()->prepare("SELECT COUNT(*) FROM friend_links WHERE status='pending' AND ip=? AND created_at > datetime('now','-60 seconds')");
    $stmt->execute([$ip]);
    if ((int)$stmt->fetchColumn() >= 3) {
        fl_json(false, '提交过于频繁，请稍后再试');
    }
} catch (Exception $e) {
    // 统计异常不影响主流程
}

try {
    db()->prepare("INSERT INTO friend_links (name,url,description,status,ip,created_at) VALUES (?,?,?,'pending',?,datetime('now'))")
        ->execute([$name, $url, $desc, $ip]);
} catch (Exception $e) {
    fl_json(false, '提交失败，请稍后重试');
}

fl_json(true, '申请已提交，等待站长审核通过后即可在「友链」中显示');
