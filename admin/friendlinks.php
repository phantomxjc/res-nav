<?php
require __DIR__ . '/guard.php';

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $msg = ['err', '校验失败'];
    } else {
        ensure_friendlinks();
        $act = $_POST['act'] ?? '';
        $id  = intval($_POST['id'] ?? 0);
        if ($act === 'approve') {
            db()->prepare("UPDATE friend_links SET status='approved', approved_at=datetime('now') WHERE id=?")->execute([$id]);
            $msg = ['ok', '已通过该友链，前台下拉即可看到'];
        } elseif ($act === 'reject') {
            db()->prepare("UPDATE friend_links SET status='rejected' WHERE id=?")->execute([$id]);
            $msg = ['ok', '已拒绝该友链'];
        } elseif ($act === 'del') {
            db()->prepare("DELETE FROM friend_links WHERE id=?")->execute([$id]);
            $msg = ['ok', '已删除'];
        }
    }
}

ensure_friendlinks();
$list = db()->query("SELECT * FROM friend_links ORDER BY (status='pending') DESC, id DESC")->fetchAll();

$title = '友链管理';
require __DIR__ . '/head.php';
?>
<div class="card">
  <div class="card-header"><h4>友链申请管理</h4></div>
  <div class="card-body">
    <?php if ($msg): ?><div class="alert alert-<?= $msg[0] === 'ok' ? 'success' : 'danger' ?>"><?= e($msg[1]) ?></div><?php endif; ?>
    <div class="table-responsive">
      <table class="table table-hover">
        <thead>
          <tr>
            <th>ID</th><th>站点名称</th><th>链接</th><th>描述</th><th>状态</th><th>提交时间</th><th>操作</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($list as $fl): ?>
          <tr>
            <td><?= $fl['id'] ?></td>
            <td><?= e($fl['name']) ?></td>
            <td><a href="<?= e($fl['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($fl['url']) ?></a></td>
            <td><?= e($fl['description']) ?></td>
            <td>
              <?php if ($fl['status'] === 'approved'): ?><span class="badge bg-success">已通过</span>
              <?php elseif ($fl['status'] === 'rejected'): ?><span class="badge bg-secondary">已拒绝</span>
              <?php else: ?><span class="badge bg-warning">待审核</span><?php endif; ?>
            </td>
            <td><?= e($fl['created_at']) ?></td>
            <td>
              <?php if ($fl['status'] !== 'approved'): ?>
                <form method="post" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="act" value="approve"><input type="hidden" name="id" value="<?= $fl['id'] ?>"><button class="btn btn-sm btn-success">通过</button></form>
              <?php endif; ?>
              <?php if ($fl['status'] !== 'rejected'): ?>
                <form method="post" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="act" value="reject"><input type="hidden" name="id" value="<?= $fl['id'] ?>"><button class="btn btn-sm btn-warning">拒绝</button></form>
              <?php endif; ?>
              <form method="post" style="display:inline;" onsubmit="return confirm('确认删除该友链？');"><?= csrf_field() ?><input type="hidden" name="act" value="del"><input type="hidden" name="id" value="<?= $fl['id'] ?>"><button class="btn btn-sm btn-danger">删除</button></form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if (empty($list)): ?><p class="text-muted">暂无友链申请。访客可在前台「友链 → 申请友链」提交，审核通过后在此通过即可展示。</p><?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
