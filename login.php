<?php
require __DIR__ . '/inc/bootstrap.php';
if ($u = user()) redirect(HOME_BY_ROLE[$u['role']]);

$error = '';
$login = '';
$lockedUntil = $_SESSION['login_lock'] ?? 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $login = trim((string)($_POST['login'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($lockedUntil > time()) {
        $error = 'เข้าสู่ระบบผิดหลายครั้ง กรุณารอ ' . ceil(($lockedUntil - time()) / 60) . ' นาทีแล้วลองใหม่';
    } else {
        $row = q('SELECT u.*, r.code AS role FROM users u JOIN roles r ON r.id = u.role_id
                   WHERE u.username = ? OR u.email = ? LIMIT 1', [$login, $login])->fetch();
        if ($row && password_verify($password, $row['password_hash'])) {
            if (!$row['is_active']) {
                $error = 'บัญชีนี้ถูกระงับ กรุณาติดต่อผู้ดูแลระบบ';
            } else {
                session_regenerate_id(true);
                unset($_SESSION['login_fail'], $_SESSION['login_lock']);
                $_SESSION['user'] = [
                    'id' => (int)$row['id'], 'role' => $row['role'], 'username' => $row['username'],
                    'first_name' => $row['first_name'], 'last_name' => $row['last_name'],
                ];
                q('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$row['id']]);
                audit('login', 'user', (int)$row['id']);
                redirect(HOME_BY_ROLE[$row['role']]);
            }
        } else {
            $_SESSION['login_fail'] = ($_SESSION['login_fail'] ?? 0) + 1;
            if ($_SESSION['login_fail'] >= 5) { $_SESSION['login_lock'] = time() + 300; $_SESSION['login_fail'] = 0; }
            $error = 'ชื่อผู้ใช้/อีเมล หรือรหัสผ่านไม่ถูกต้อง';
        }
    }
}
public_start('เข้าสู่ระบบ');
?>
<header class="pub-top">
  <a class="brand" href="<?= url() ?>"><svg viewBox="0 0 40 16" aria-hidden="true"><polyline points="0,9 10,9 14,2 19,14 23,6 26,9 40,9"/></svg>Portfolio Health</a>
</header>
<div class="auth">
  <?php foreach (take_flashes() as [$type, $msg]): ?><div class="flash flash-<?= e($type) ?>" role="status"><?= e($msg) ?></div><?php endforeach; ?>
  <div class="panel">
    <h1>เข้าสู่ระบบ</h1>
    <?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="stack" novalidate>
      <?= csrf_field() ?>
      <div class="field">
        <label for="login">ชื่อผู้ใช้หรืออีเมล</label>
        <input id="login" name="login" type="text" autocomplete="username" required value="<?= e($login) ?>" autofocus>
      </div>
      <div class="field">
        <label for="password">รหัสผ่าน</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
      </div>
      <button class="btn" type="submit" style="width:100%">เข้าสู่ระบบ</button>
    </form>
    <p style="margin-top:1rem">ยังไม่มีบัญชี? <a href="<?= url('register.php') ?>">สร้างบัญชี</a></p>
    <p class="demo">บัญชีทดลอง (รหัสผ่าน <code>demo1234</code>): ผู้ใช้งาน <code>somchai</code> · แพทย์ <code>dr.anan</code> · ผู้ดูแลระบบ <code>admin</code></p>
  </div>
</div>
</body>
</html>
