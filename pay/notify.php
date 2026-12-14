<?php
/**
 * 易支付异步回调（notify_url）
 * 由支付平台服务器访问，输出 success 表示已收到
 */
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/epay.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') { http_response_code(405); exit; }

if (!epay_verify($_GET)) {
    echo 'fail';
    exit;
}

/** @var string $out_trade_no */
$out_trade_no = $_GET['out_trade_no'] ?? '';
$trade_status = $_GET['trade_status'] ?? '';
$trade_no    = $_GET['trade_no'] ?? '';

if ($trade_status === 'TRADE_SUCCESS' && $out_trade_no !== '') {
    try {
        $st = db()->prepare('SELECT * FROM orders WHERE id=?');
        $st->execute([$out_trade_no]);
        $order = $st->fetch();
        if ($order && $order['status'] !== 'paid') {
            db()->prepare("UPDATE orders SET status='paid', trade_no=?, paid_at=datetime('now') WHERE id=?")
                ->execute([$trade_no, $out_trade_no]);
        }
        echo 'success';
    } catch (Exception $e) {
        echo 'fail';
    }
} else {
    echo 'success'; // 非成功状态也回 success，避免平台持续重试
}
