<?php
require __DIR__ . '/guard.php';

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) { $msg = ['err', '校验失败']; }
    else {
        $act = $_POST['act'] ?? '';
        $id  = intval($_POST['id'] ?? 0);
        if ($act === 'paid') {
            db()->prepare("UPDATE orders SET status='paid', paid_at=datetime('now') WHERE id=? AND status<>'paid'")->execute([$id]);
            $msg = ['ok', '已标记为已支付（线下/手动确认）'];
        } elseif ($act === 'del') {
            db()->prepare('DELETE FROM orders WHERE id=?')->execute([$id]);
            $msg = ['ok', '订单已删除'];
        }
    }
}

$list = db()->query('SELECT o.*, r.title FROM orders o LEFT JOIN resources r ON o.resource_id=r.id ORDER BY o.created_at DESC')->fetchAll();

$title = '订单管理';
require __DIR__ . '/head.php';
?>
<div class="card">
  <div class="card-header"><h4>订单管理</h4></div>
  <div class="card-body">
    <?php if ($msg): ?><div class="alert alert-<?= $msg[0]==='ok'?'success':'danger' ?>"><?= e($msg[1]) ?></div><?php endif; ?>
    <div class="alert alert-info">自动支付以 <code>pay/notify.php</code> 回调为准；线下收款可在此手动标记「已支付」。</div>
    <div class="table-responsive">
      <table class="table table-hover">
        <thead>
          <tr><th>订单号</th><th>资源</th><th>金额</th><th>联系方式</th><th>状态</th><th>下单时间</th><th>操作</th></tr>
        </thead>
        <tbody>
        <?php foreach ($list as $o): ?>
          <tr>
            <td><code><?= e($o['id']) ?></code></td>
            <td><?= e(cut($o['title'] ?? '资源已删除', 20)) ?></td>
            <td>¥<?= e($o['amount']) ?></td>
            <td><?= e($o['contact'] ?: '—') ?></td>
            <td>
              <?php if ($o['status']==='paid'): ?>
                <span class="badge bg-success">已支付</span>
              <?php else: ?>
                <span class="badge bg-warning">待支付</span>
              <?php endif; ?>
            </td>
            <td><?= e($o['created_at']) ?></td>
            <td>
              <?php if ($o['status']!=='paid'): ?>
                <form method="post" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="act" value="paid"><input type="hidden" name="id" value="<?= $o['id'] ?>"><button class="btn btn-sm btn-success">标记已付</button></form>
              <?php endif; ?>
              <form method="post" style="display:inline;" onsubmit="return confirm('确认删除该订单？');"><?= csrf_field() ?><input type="hidden" name="act" value="del"><input type="hidden" name="id" value="<?= $o['id'] ?>"><button class="btn btn-sm btn-danger">删除</button></form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$list): ?><tr><td colspan="7" class="text-center text-muted">暂无订单</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
