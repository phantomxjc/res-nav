<?php
// 资源详情页（明亮目录风格）——展示资源信息 + 下载地址
header('Content-Type: text/html; charset=UTF-8');
require __DIR__ . '/includes/functions.php';

// 懒迁移：为旧库补详情页可选字段（存在则跳过，失败不影响主流程）
ensure_resource_extras();

$id = intval($_GET['id'] ?? 0);
$res = null;
if ($id > 0) {
    try {
        $st = db()->prepare('SELECT r.*, c.name AS cat_name FROM resources r LEFT JOIN categories c ON c.id=r.cat_id WHERE r.id=? AND r.status=1');
        $st->execute([$id]);
        $res = $st->fetch();
    } catch (Exception $e) { $res = null; }
}
if (!$res) {
    http_response_code(404);
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><title>未找到资源</title></head><body style="font-family:Microsoft YaHei;text-align:center;padding:80px;color:#64748b"><h2>资源不存在或已下架</h2><p><a href="index.php" style="color:#4e6ef2">返回首页</a></p></body></html>';
    exit;
}

// 浏览量 +1（容错）
try { db()->exec('UPDATE resources SET views = COALESCE(views,0)+1 WHERE id=' . $id); } catch (Exception $e) {}

// 下载链接
$links = [];
try {
    $st = db()->prepare('SELECT * FROM resource_links WHERE resource_id=? ORDER BY id');
    $st->execute([$id]);
    $links = $st->fetchAll();
} catch (Exception $e) {}

$site_name = setting('site_name', '资源目录');
$paid = floatval($res['price']) > 0;
$wechat = !empty($res['wechat_url']);
$colors = ['#2C73D2','#D65DB1','#00C9A7','#009EFA','#FFA400','#EA5455','#7367F0','#0FBBB6'];
$catColor = $colors[intval($res['cat_id']) % count($colors)];
$glyph = mb_substr(trim($res['title']), 0, 1, 'UTF-8');
if ($glyph === '') $glyph = '资';
$desc = strip_tags($res['description'] ?? '');
$size = trim($res['size'] ?? '');
$lang = trim($res['language'] ?? '');
$os   = trim($res['os_env'] ?? '');
$views = intval($res['views'] ?? 0);
$downloads = intval($res['downloads'] ?? 0);
$updated = trim($res['updated_at'] ?? '');
if ($updated === '') $updated = !empty($res['created_at']) ? date('Y-m-d', strtotime($res['created_at'])) : date('Y-m-d');
function dv($v, $fallback = '—') { $v = trim((string)$v); return $v === '' ? $fallback : e($v); }
?>
<!DOCTYPE html>
<html lang="zh-CN"><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($res['title']) ?> - <?= e($site_name) ?></title>
<link href="assets/admin/css/materialdesignicons.min.css" rel="stylesheet">
<link rel="stylesheet" href="assets/bright.css?v=d1214">
<style>
  body { background: linear-gradient(180deg,#f6f9ff 0%,#eef2ff 45%,#f3f0ff 100%) !important; min-height:100vh; color:#1e293b; font-family:'Microsoft YaHei','PingFang SC',sans-serif; }
  .dt-wrap { max-width:1000px; margin:0 auto; padding:84px 20px 60px; }
  .crumb { font-size:12.5px; color:#94a3b8; padding:0 4px 18px; }
  .crumb a { color:#64748b; } .crumb a:hover { color:#4e6ef2; }
  .crumb span { margin:0 6px; color:#cbd5e1; }
  .card { background:#fff; border:1px solid #eef0f6; border-radius:16px; box-shadow:0 4px 24px rgba(78,110,242,.05); }
  .info { padding:26px 28px; margin-bottom:20px; }
  .info-head { display:flex; gap:18px; align-items:flex-start; }
  .info-icon { width:72px; height:72px; border-radius:16px; flex-shrink:0; display:flex; align-items:center; justify-content:center; color:#fff; font-weight:800; font-size:34px; }
  .info-h1 { font-size:25px; font-weight:900; color:#1e293b; line-height:1.3; }
  .meta { display:flex; gap:26px; margin-top:14px; flex-wrap:wrap; }
  .meta div { font-size:13px; color:#64748b; } .meta b { color:#334155; font-weight:700; }
  .desc { margin-top:18px; font-size:13.5px; line-height:1.9; color:#64748b; white-space:pre-wrap; }
  .stats { display:flex; gap:22px; margin-top:16px; font-size:12px; color:#a3adc2; } .stats b { color:#64748b; }
  .sec-title { font-size:18px; font-weight:800; color:#1e293b; padding:4px 4px 14px; }
  .dl { padding:22px 26px; }
  .dl-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:14px; margin-bottom:18px; }
  .dl-btn { display:flex; align-items:center; justify-content:center; gap:9px; height:48px; border:1px solid #e2e8f0; border-radius:11px; background:#fbfcff; font-size:14px; font-weight:700; color:#475569; transition:.18s; }
  .dl-btn:hover { border-color:#4e6ef2; color:#4e6ef2; background:#f5f8ff; transform:translateY(-2px); box-shadow:0 6px 18px rgba(78,110,242,.12); }
  .dl-btn .mdi { font-size:17px; }
  .locked { grid-column:1/-1; justify-content:center; background:#fff7ed; border-color:#fed7aa; color:#ea580c; }
  .tips { display:grid; grid-template-columns:repeat(2,1fr); gap:10px; }
  .tip { display:flex; align-items:center; justify-content:space-between; padding:12px 16px; border-radius:10px; font-size:13px; font-weight:600; }
  .tip.o { background:#fff7ed; border:1px solid #fed7aa; color:#ea580c; }
  .tip.b { background:#eff6ff; border:1px solid #bfdbfe; color:#2563eb; }
  .tip a { color:inherit; }
  @media(max-width:640px){ .dl-grid{grid-template-columns:1fr} .tips{grid-template-columns:1fr} .info{padding:20px} .info-icon{width:56px;height:56px;font-size:26px} .info-h1{font-size:20px} }
</style>
</head>
<body>
<div class="dt-wrap">
  <div class="crumb"><a href="index.php">首页</a><span>/</span><?php if ($res['cat_name']): ?><a href="index.php?cat=<?= intval($res['cat_id']) ?>"><?= e($res['cat_name']) ?></a><span>/</span><?php endif; ?><?= e($res['title']) ?></div>

  <div class="card info">
    <div class="info-head">
      <div class="info-icon" style="background:linear-gradient(135deg,<?= $catColor ?>,<?= $catColor ?>cc)"><?= e($glyph) ?></div>
      <div style="flex:1;min-width:0">
        <div class="info-h1"><?= e($res['title']) ?></div>
        <div class="meta">
          <div>大小：<b><?= dv($size) ?></b></div>
          <div>语言：<b><?= dv($lang, '简体中文') ?></b></div>
          <div>运行环境：<b><?= dv($os) ?></b></div>
        </div>
      </div>
    </div>
    <?php if ($desc): ?><div class="desc"><?= e($desc) ?></div><?php endif; ?>
    <div class="stats"><span>更新：<b><?= e($updated) ?></b></span><span>浏览：<b><?= $views ?></b></span><span>下载：<b><?= $downloads ?></b></span></div>
  </div>

  <div class="sec-title">下载地址</div>
  <div class="card dl">
    <?php if ($paid): ?>
      <div class="dl-grid"><a class="dl-btn locked" href="buy.php?rid=<?= intval($res['id']) ?>"><i class="mdi mdi-lock-outline"></i> 付费资源 · 购买后获取下载地址</a></div>
    <?php elseif ($links): ?>
      <div class="dl-grid">
        <?php foreach ($links as $l):
          $p = pan_detect($l['url']);
          $code = $l['code'] ?? '';
        ?>
          <a class="dl-btn" href="<?= e($l['url']) ?>" target="_blank" rel="noopener noreferrer"<?php if ($code !== ''): ?> data-code="<?= e($code) ?>"<?php endif; ?>>
            <i class="mdi mdi-download"></i> <?= e($p['label']) ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="dl-grid"><div class="dl-btn locked" style="background:#f8fafc;border-color:#e2e8f0;color:#94a3b8"><i class="mdi mdi-link-off"></i> 暂未收录下载地址</div></div>
    <?php endif; ?>
    <?php if ($wechat): ?>
      <div class="dl-grid"><a class="dl-btn" href="<?= e($res['wechat_url']) ?>" target="_blank" rel="noopener noreferrer"><i class="mdi mdi-wechat"></i> 微信推文</a></div>
    <?php endif; ?>
    <div class="tips">
      <div class="tip o"><span>下载太慢？▷ 点击前往高速下载</span><span>→</span></div>
      <div class="tip o"><span>人工服务：▷ 在线远程安装服务</span><span>→</span></div>
      <div class="tip b"><a href="index.php?view=friends">下载方法：▷ 点击查看【帮助中心】</a><span>→</span></div>
      <div class="tip b"><a href="index.php?view=friends">问题反馈：▷ 联系站长获取支持</a><span>→</span></div>
    </div>
  </div>
</div>
<script>
// 提取码自动复制（复用首页逻辑）
document.addEventListener('click', function (e) {
  var a = e.target.closest ? e.target.closest('a.dl-btn[data-code]') : null;
  if (!a) return;
  var code = a.getAttribute('data-code'); if (!code) return;
  function copy(t){ if(navigator.clipboard&&navigator.clipboard.writeText) return navigator.clipboard.writeText(t);
    return new Promise(function(res,rej){var ta=document.createElement('textarea');ta.value=t;ta.style.position='fixed';ta.style.opacity='0';document.body.appendChild(ta);ta.select();var ok=false;try{ok=document.execCommand('copy')}catch(x){}document.body.removeChild(ta);ok?res():rej();}); }
  copy(code).then(function(){alert('提取码已复制：'+code)})['catch'](function(){alert('提取码：'+code+'（请手动复制）')});
}, false);
</script>
</body></html>
