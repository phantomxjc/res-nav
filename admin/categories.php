<?php
require __DIR__ . '/guard.php';

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) { $msg = ['err', '校验失败']; }
    else {
        $act = $_POST['act'] ?? '';
        if ($act === 'add') {
            $name = trim($_POST['name'] ?? '');
            $icon = trim($_POST['icon'] ?? 'mdi-folder-outline');
            $sort = intval($_POST['sort'] ?? 0);
            if ($name === '') { $msg = ['err', '分类名不能为空']; }
            else {
                db()->prepare('INSERT INTO categories (name,icon,sort) VALUES (?,?,?)')->execute([$name, $icon, $sort]);
                $msg = ['ok', '分类已添加'];
            }
        } elseif ($act === 'edit') {
            $id   = intval($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $icon = trim($_POST['icon'] ?? 'mdi-folder-outline');
            $sort = intval($_POST['sort'] ?? 0);
            db()->prepare('UPDATE categories SET name=?,icon=?,sort=? WHERE id=?')->execute([$name, $icon, $sort, $id]);
            $msg = ['ok', '分类已更新'];
        } elseif ($act === 'toggle') {
            $id = intval($_POST['id'] ?? 0);
            db()->prepare('UPDATE categories SET status=1-status WHERE id=?')->execute([$id]);
            $msg = ['ok', '状态已切换'];
        } elseif ($act === 'del') {
            $id = intval($_POST['id'] ?? 0);
            db()->prepare('DELETE FROM categories WHERE id=?')->execute([$id]);
            $msg = ['ok', '分类已删除'];
        }
    }
}

$edit = null;
if (isset($_GET['edit'])) {
    $st = db()->prepare('SELECT * FROM categories WHERE id=?');
    $st->execute([intval($_GET['edit'])]);
    $edit = $st->fetch();
}
$list = db()->query('SELECT * FROM categories ORDER BY sort, id')->fetchAll();

$title = '分类管理';
require __DIR__ . '/head.php';
?>
<div class="card">
  <div class="card-header"><h4><?= $edit ? '编辑分类' : '添加分类' ?></h4></div>
  <div class="card-body">
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="act" value="<?= $edit?'edit':'add' ?>">
      <?php if ($edit): ?><input type="hidden" name="id" value="<?= $edit['id'] ?>"><?php endif; ?>
      <div class="row">
        <div class="col-md-5 mb-3"><label class="form-label">分类名</label><input class="form-control" name="name" value="<?= e($edit['name'] ?? '') ?>" required></div>
        <div class="col-md-4 mb-3">
          <label class="form-label">图标（点击选择，或手动填 MDI 类名）</label>
          <div class="icon-picker" id="iconPicker"></div>
          <input type="hidden" name="icon" id="iconInput" value="<?= e($edit['icon'] ?? 'mdi-folder-outline') ?>">
          <div class="icon-preview">当前：<i class="mdi" id="iconPreview"></i> <code id="iconName"></code></div>
        </div>
        <div class="col-md-3 mb-3"><label class="form-label">排序</label><input class="form-control" type="number" name="sort" value="<?= e($edit['sort'] ?? 0) ?>"></div>
      </div>
      <button class="btn btn-primary"><?= $edit ? '保存修改' : '添加分类' ?></button>
      <?php if ($edit): ?><a class="btn btn-default" href="categories.php">取消</a><?php endif; ?>
    </form>
    <script>
    (function () {
      var icons = ['mdi-folder-outline','mdi-folder','mdi-star-outline','mdi-heart-outline','mdi-book-open-page-variant-outline','mdi-movie-open-outline','mdi-music','mdi-gamepad-variant','mdi-image','mdi-download','mdi-cloud','mdi-code-tags','mdi-cellphone','mdi-laptop','mdi-tools','mdi-wrench','mdi-shape','mdi-fire','mdi-tag','mdi-link-variant','mdi-application','mdi-apps','mdi-bookmark-outline','mdi-earth','mdi-flash','mdi-headphones','mdi-palette','mdi-shield-outline','mdi-store','mdi-video','mdi-wifi'];
      var picker = document.getElementById('iconPicker');
      var input  = document.getElementById('iconInput');
      var prev   = document.getElementById('iconPreview');
      var nameEl = document.getElementById('iconName');
      if (!picker) return;
      function setIcon(v) {
        input.value = v;
        picker.querySelectorAll('.ip-item').forEach(function (b) { b.classList.toggle('sel', b.dataset.icon === v); });
        prev.className = 'mdi ' + v;
        nameEl.textContent = v;
      }
      icons.forEach(function (ic) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'ip-item';
        b.dataset.icon = ic;
        b.title = ic;
        b.innerHTML = '<i class="mdi ' + ic + '"></i>';
        b.addEventListener('click', function () { setIcon(ic); });
        picker.appendChild(b);
      });
      setIcon(input.value || 'mdi-folder-outline');
    })();
    </script>
  </div>
</div>

<div class="card">
  <div class="card-header"><h4>分类列表</h4></div>
  <div class="card-body">
    <?php if ($msg): ?><div class="alert alert-<?= $msg[0]==='ok'?'success':'danger' ?>"><?= e($msg[1]) ?></div><?php endif; ?>
    <div class="table-responsive">
      <table class="table table-hover">
        <thead><tr><th>ID</th><th>图标</th><th>名称</th><th>排序</th><th>状态</th><th>操作</th></tr></thead>
        <tbody>
        <?php foreach ($list as $c): ?>
          <tr>
            <td><?= $c['id'] ?></td>
            <td><?= e($c['icon']) ?></td>
            <td><?= e($c['name']) ?></td>
            <td><?= $c['sort'] ?></td>
            <td><?= $c['status'] ? '<span class="badge bg-success">上架</span>' : '<span class="badge bg-secondary">下架</span>' ?></td>
            <td>
              <a href="categories.php?edit=<?= $c['id'] ?>" class="btn btn-sm btn-default">编辑</a>
              <form method="post" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="btn btn-sm btn-warning"><?= $c['status']?'下架':'上架' ?></button></form>
              <form method="post" style="display:inline;" onsubmit="return confirm('确认删除？');"><?= csrf_field() ?><input type="hidden" name="act" value="del"><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="btn btn-sm btn-danger">删除</button></form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
