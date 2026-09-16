<?php
/**
 * 易支付（EPay / 码支付类）集成
 * 标准 submit.php 表单提交模式，MD5 签名
 * 配置来源：settings 表中的 epay_api / epay_pid / epay_key
 */

/** 生成自动提交的支付表单 HTML */
function epay_build_form($out_trade_no, $money, $name) {
    $api  = rtrim(setting('epay_api'), '/');
    $pid  = setting('epay_pid');
    $key  = setting('epay_key');

    $params = [
        'pid'         => $pid,
        'type'        => 'alipay', // 也可由前端选择，这里默认支付宝；如需微信可改 wxpay
        'out_trade_no'=> $out_trade_no,
        'notify_url'  => site_url('pay/notify.php'),
        'return_url'  => site_url('pay/return.php'),
        'name'        => $name,
        'money'       => $money,
        'sitename'    => setting('site_name', '资源站'),
    ];

    ksort($params);
    $sign = md5(http_build_query($params) . $key);
    $params['sign'] = $sign;
    $params['sign_type'] = 'MD5';

    $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>正在跳转支付…</title></head><body>'
          . '<form id="epay" action="' . $api . '/submit.php" method="post">';
    foreach ($params as $k => $v) {
        $html .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    }
    $html .= '</form><script>document.getElementById("epay").submit();</script></body></html>';
    return $html;
}

/** 校验回调签名（GET 参数） */
function epay_verify($get) {
    $key = setting('epay_key');
    $sign = $get['sign'] ?? '';
    $data = $get;
    unset($data['sign'], $data['sign_type']);
    ksort($data);
    $expect = md5(http_build_query($data) . $key);
    return hash_equals($expect, (string)$sign);
}
