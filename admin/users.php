<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_role('admin');
$roles = q('SELECT * FROM roles ORDER BY id')->fetchAll();
$orgs = q('SELECT * FROM organizations ORDER BY id')->fetchAll();
$new = ['role_id' => '1', 'organization_id' => '', 'username' => '', 'email' => '', 'first_name' => '', 'last_name' => '', 'gender' => '', 'birth_date' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'toggle') {
        $tid = (int)$_POST['user_id'];
        if ($tid === $u['id']) flash('error', 'ระงับบัญชีของตัวเองไม่ได้');
        else {
            q('UPDATE users SET is_active = 1 - is_active WHERE id = ?', [$tid]);
            audit('toggle_active', 'user', $tid);
            flash('ok', 'เปลี่ยนสถานะบัญชีแล้ว');
        }
        redirect('admin/users.php?' . http_build_query(array_intersect_key($_GET, ['role' => 1, 'q' => 1])));
    }
    if ($action === 'create') {
        foreach ($new as $k => $_) $new[$k] = trim((string)($_POST[$k] ?? ''));
        $pw = (string)($_POST['password'] ?? '');
        if (!preg_match('/^[a-z0-9._-]{3,50}$/i', $new['username'])) $errors[] = 'ชื่อผู้ใช้ใช้ได้เฉพาะอังกฤษ ตัวเลข . _ - (3–50 ตัว)';
        if (!filter_var($new['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'อีเมลไม่ถูกต้อง';
        if ($new['first_name'] === '' || $new['last_name'] === '') $errors[] = 'กรุณากรอกชื่อและนามสกุล';
        if (strlen($pw) < 8) $errors[] = 'รหัสผ่านชั่วคราวต้องยาวอย่างน้อย 8 ตัวอักษร';
        if (!in_array((int)$new['role_id'], array_column($roles, 'id'))) $errors[] = 'เลือกบทบาท';
        if (q('SELECT 1 FROM users WHERE username = ? OR email = ?', [$new['username'], $new['email']])->fetchColumn()) $errors[] = 'ชื่อผู้ใช้หรืออีเมลนี้มีอยู่แล้ว';
        if (!$errors) {
            q('INSERT INTO users (role_id, organization_id, username, email, password_hash, first_name, last_name, gender, birth_date) VALUES (?,?,?,?,?,?,?,?,?)',
              [(int)$new['role_id'], $new['organization_id'] ?: null, $new['username'], $new['email'], password_hash($pw, PASSWORD_DEFAULT),
               $new['first_name'], $new['last_name'], $new['gender'] ?: null, $new['birth_date'] ?: null]);
            $nid = (int)db()->lastInsertId();
            grant_consent($nid, 'service');
            audit('create_user', 'user', $nid, 'role ' . $new['role_id']);
            flash('ok', 'สร้างบัญชี ' . $new['username'] . ' แล้ว แจ้งรหัสผ่านชั่วคราวให้เจ้าของบัญชีเปลี่ยนเมื่อเข้าสู่ระบบครั้งแรก');
            redirect('admin/user_edit.php?id=' . $nid);
        }
    }
}

$role = $_GET['role'] ?? '';
$search = trim((string)($_GET['q'] ?? ''));
$sql = "SELECT u.*, r.code role, r.name_th role_th, o.name org FROM users u JOIN roles r ON r.id = u.role_id
          LEFT JOIN organizations o ON o.id = u.organization_id WHERE 1=1";
$params = [];
if ($role !== '') { $sql .= ' AND r.code = ?'; $params[] = $role; }
if ($search !== '') { $sql .= " AND (CONCAT(u.first_name, ' ', u.last_name) LIKE ? OR u.username LIKE ? OR u.email LIKE ?)"; array_push($params, "%$search%", "%$search%", "%$search%"); }
$users = q($sql . ' ORDER BY r.id DESC, u.first_name', $params)->fetchAll();

layout_start('ผู้ใช้งานและสิทธิ์', 'admin/users.php', ['action' => '<a class="btn" href="#create">เพิ่มผู้ใช้งาน</a>']);
?>
<form class="toolbar" method="get" role="search">
  <div class="field"><label for="q">ค้นหา</label><input id="q" type="search" name="q" value="<?= e($search) ?>" placeholder="ชื่อ ชื่อผู้ใช้ หรืออีเมล"></div>
  <div class="field" style="flex:0 1 200px"><label for="role">บทบาท</label>
    <select id="role" name="role"><option value="">ทุกบทบาท</option>
      <?php foreach ($roles as $r): ?><option value="<?= e($r['code']) ?>" <?= $role === $r['code'] ? 'selected' : '' ?>><?= e($r['name_th']) ?></option><?php endforeach; ?>
    </select></div>
  <button class="btn" type="submit">กรอง</button>
</form>

<div class="table-wrap" style="margin-bottom:1.5rem"><table>
  <thead><tr><th>ชื่อ</th><th>บทบาท</th><th>สังกัด</th><th>เข้าใช้ล่าสุด</th><th>สถานะ</th><th></th></tr></thead>
  <tbody><?php foreach ($users as $r): ?>
    <tr>
      <td><strong><?= e($r['first_name'] . ' ' . $r['last_name']) ?></strong><br><small class="muted"><?= e($r['username']) ?> · <?= e($r['email']) ?></small></td>
      <td><?= e($r['role_th']) ?></td>
      <td><?= e($r['org'] ?? '—') ?></td>
      <td class="nowrap"><?= thai_date($r['last_login_at'], true) ?></td>
      <td><?= $r['is_active'] ? '<span class="tag tag-normal">ใช้งาน</span>' : '<span class="tag tag-none">ระงับ</span>' ?></td>
      <td><div class="row-actions">
        <a class="btn btn-sm btn-quiet" href="<?= url('admin/user_edit.php?id=' . $r['id']) ?>">แก้ไข</a>
        <?php if ($r['id'] !== $u['id']): ?>
        <form method="post" <?= $r['is_active'] ? 'data-confirm="ระงับบัญชี ' . e($r['username']) . ' หรือไม่ เจ้าของบัญชีจะเข้าสู่ระบบไม่ได้จนกว่าจะเปิดใช้งานอีกครั้ง"' : '' ?>>
          <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>">
          <button class="btn btn-sm <?= $r['is_active'] ? 'btn-danger' : 'btn-quiet' ?>" type="submit"><?= $r['is_active'] ? 'ระงับ' : 'เปิดใช้งาน' ?></button>
        </form>
        <?php endif; ?>
      </div></td>
    </tr>
  <?php endforeach; ?></tbody>
</table></div>

<section class="panel" id="create">
  <h2>เพิ่มผู้ใช้งาน</h2>
  <p class="muted">ใช้สร้างบัญชีแพทย์และผู้ดูแลระบบ หรือลงทะเบียนผู้ใช้งานแทน (เช่น ผู้ที่อายุต่ำกว่า 20 ปีที่ผู้ปกครองยินยอมเป็นลายลักษณ์อักษรแล้ว)</p>
  <?php if ($errors): ?><div class="flash flash-error" role="alert"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <div class="form-grid">
      <div class="field"><label for="c_role">บทบาท</label><select id="c_role" name="role_id">
        <?php foreach ($roles as $r): ?><option value="<?= $r['id'] ?>" <?= (string)$r['id'] === $new['role_id'] ? 'selected' : '' ?>><?= e($r['name_th']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="c_org">สังกัด</label><select id="c_org" name="organization_id"><option value="">ไม่มี</option>
        <?php foreach ($orgs as $o): ?><option value="<?= $o['id'] ?>" <?= (string)$o['id'] === $new['organization_id'] ? 'selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="c_fn">ชื่อ</label><input id="c_fn" name="first_name" type="text" value="<?= e($new['first_name']) ?>" required></div>
      <div class="field"><label for="c_ln">นามสกุล</label><input id="c_ln" name="last_name" type="text" value="<?= e($new['last_name']) ?>" required></div>
      <div class="field"><label for="c_un">ชื่อผู้ใช้</label><input id="c_un" name="username" type="text" value="<?= e($new['username']) ?>" required></div>
      <div class="field"><label for="c_em">อีเมล</label><input id="c_em" name="email" type="email" value="<?= e($new['email']) ?>" required></div>
      <div class="field"><label for="c_bd">วันเกิด</label><input id="c_bd" name="birth_date" type="date" value="<?= e($new['birth_date']) ?>"></div>
      <div class="field"><label for="c_g">เพศ</label><select id="c_g" name="gender"><option value="">ไม่ระบุ</option>
        <?php foreach (['male' => 'ชาย', 'female' => 'หญิง', 'other' => 'อื่น ๆ'] as $v => $l): ?><option value="<?= $v ?>" <?= $new['gender'] === $v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="c_pw">รหัสผ่านชั่วคราว</label><input id="c_pw" name="password" type="text" autocomplete="off" minlength="8" required></div>
    </div>
    <div class="form-actions"><button class="btn" type="submit">สร้างบัญชี</button></div>
  </form>
</section>
<?php layout_end();
