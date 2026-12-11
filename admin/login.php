<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require __DIR__ . '/../includes/functions.php';

if (!empty($_SESSION['admin_id'])) { header('Location: index.php'); exit; }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $error = '校验失败，请重试。';
    } else {
        $u = trim($_POST['username'] ?? '');
        $p = $_POST['password'] ?? '';
        $st = db()->prepare('SELECT * FROM admins WHERE username=?');
        $st->execute([$u]);
        $a = $st->fetch();
        if ($a && password_verify($p, $a['password'])) {
            $_SESSION['admin_id']   = $a['id'];
            $_SESSION['admin_user'] = $a['username'];
            header('Location: index.php');
            exit;
        }
        $error = '账号或密码错误';
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>后台登录 - 资源站</title>
<link href="../assets/admin/css/bootstrap.min.css" rel="stylesheet">
<link href="../assets/admin/css/materialdesignicons.min.css" rel="stylesheet">
<style>
  body{background:linear-gradient(135deg,#4e6ef2,#7c4dff);min-height:100vh;display:flex;align-items:center;justify-content:center;font-family:-apple-system,"PingFang SC","Microsoft YaHei",sans-serif;}
  .auth-card{width:360px;background:#fff;border-radius:14px;padding:34px 30px;box-shadow:0 20px 50px rgba(0,0,0,.25);}
  .auth-logo{text-align:center;margin-bottom:18px;color:#4e6ef2;font-size:21px;font-weight:700;}
  .auth-logo .mdi{font-size:30px;vertical-align:middle;}
  .auth-card h3{margin:0 0 20px;text-align:center;font-weight:700;color:#1f2937;}
  .form-control{height:44px;border-radius:10px;}
  .btn-primary{background:#4e6ef2;border-color:#4e6ef2;height:44px;border-radius:10px;font-weight:600;}
  .btn-primary:hover{background:#4662d9;}
  .back{text-align:center;margin-top:16px;font-size:13px;}
  .back a{color:#94a3b8;}
</style>
</head>
<body>
  <div class="auth-card">
    <div class="auth-logo"><span class="mdi mdi-cube-outline"></span> 资源站后台</div>
    <h3>欢迎登录</h3>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <div class="mb-3">
        <label class="form-label">账号</label>
        <input class="form-control" name="username" autocomplete="off" required autofocus>
      </div>
      <div class="mb-3">
        <label class="form-label">密码</label>
        <input class="form-control" type="password" name="password" autocomplete="new-password" required>
      </div>
      <button class="btn btn-primary w-100" type="submit">登 录</button>
    </form>
    <p class="back"><a href="../index.php">← 返回前台首页</a></p>
  </div>
</body>
</html>
