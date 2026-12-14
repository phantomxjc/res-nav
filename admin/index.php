<?php
require __DIR__ . '/guard.php';
$title = '控制台';
require __DIR__ . '/head.php';

$recent = db()->query('SELECT r.*, c.name as cat FROM resources r LEFT JOIN categories c ON r.cat_id=c.id ORDER BY r.id DESC LIMIT 6')->fetchAll();
$phpv   = phpversion();
$dbVer = '';
try { $dbVer = 'SQLite ' . db()->query('SELECT sqlite_version()')->fetchColumn(); } catch (Exception $e) { $dbVer = '未知'; }
?>
<div class="row">
  <div class="col-sm-6 col-lg-3">
    <div class="card bg-primary">
      <div class="card-body clearfix">
        <div class="float-end" style="text-align:right;"><p class="h6 text-white" style="opacity:.9;">资源总数</p><p class="h3 text-white m-b-0"><?= intval($stats['resources']) ?></p></div>
        <div class="float-start"><i class="mdi mdi-package-variant-closed" style="font-size:42px;color:rgba(255,255,255,.85);"></i></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-lg-3">
    <div class="card bg-success">
      <div class="card-body clearfix">
        <div class="float-end" style="text-align:right;"><p class="h6 text-white" style="opacity:.9;">分类数量</p><p class="h3 text-white m-b-0"><?= intval($stats['categories']) ?></p></div>
        <div class="float-start"><i class="mdi mdi-folder-multiple" style="font-size:42px;color:rgba(255,255,255,.85);"></i></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-lg-3">
    <div class="card bg-warning">
      <div class="card-body clearfix">
        <div class="float-end" style="text-align:right;"><p class="h6 text-white" style="opacity:.9;">付费资源</p><p class="h3 text-white m-b-0"><?= intval($stats['paid']) ?></p></div>
        <div class="float-start"><i class="mdi mdi-lock-outline" style="font-size:42px;color:rgba(255,255,255,.85);"></i></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-lg-3">
    <div class="card bg-info">
      <div class="card-body clearfix">
        <div class="float-end" style="text-align:right;"><p class="h6 text-white" style="opacity:.9;">订单总数</p><p class="h3 text-white m-b-0"><?= intval($stats['orders']) ?></p></div>
        <div class="float-start"><i class="mdi mdi-receipt" style="font-size:42px;color:rgba(255,255,255,.85);"></i></div>
      </div>
    </div>
  </div>
</div>

<div class="row">
  <div class="col-lg-7">
    <div class="card">
      <div class="card-header"><h4>最近上架资源</h4></div>
      <div class="card-body">
        <div class="table-responsive">
          <table class="table table-hover">
            <thead><tr><th>名称</th><th>分类</th><th>价格</th><th>状态</th><th>操作</th></tr></thead>
            <tbody>
              <?php foreach ($recent as $r): ?>
              <tr>
                <td><?= e(cut($r['title'], 24)) ?></td>
                <td><?= e($r['cat'] ?? '—') ?></td>
                <td><?= $r['price'] > 0 ? '¥' . $r['price'] : '免费' ?></td>
                <td><?= $r['status'] ? '<span class="badge bg-success">上架</span>' : '<span class="badge bg-secondary">下架</span>' ?></td>
                <td><a href="resources.php?edit=<?= $r['id'] ?>" class="btn btn-sm btn-default">管理</a></td>
              </tr>
              <?php endforeach; ?>
              <?php if (!$recent): ?><tr><td colspan="5" class="text-center text-muted">暂无资源，去「资源管理」上架吧</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
        <a href="resources.php" class="btn btn-primary btn-sm">查看全部资源</a>
      </div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card">
      <div class="card-header"><h4>服务器信息</h4></div>
      <ul class="list-group">
        <li class="list-group-item"><b>PHP 版本：</b><?= e($phpv) ?></li>
        <li class="list-group-item"><b>数据库版本：</b><?= e($dbVer) ?></li>
        <li class="list-group-item"><b>服务器软件：</b><?= e($_SERVER['SERVER_SOFTWARE'] ?? '未知') ?></li>
        <li class="list-group-item"><b>程序：</b>资源站 PHP 版</li>
      </ul>
    </div>
  </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
