<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_role('admin');
$id = (int)($_GET['id'] ?? 0);
$t = q('SELECT u.*, r.code role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [$id])->fetch();
if (!$t) { flash('error', 'ไม่พบผู้ใช้งานนี้'); redirect('admin/users.php'); }
$roles = q('SELECT * FROM roles ORDER BY id')->fetchAll();
$orgs = q('SELECT * FROM organizations ORDER BY id')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $email = trim((string)$_POST['email']);
        $roleId = (int)$_POST['role_id'];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || trim((string)$_POST['first_name']) === '') flash('error', 'กรุณากรอกชื่อและอีเมลให้ถูกต้อง');
        elseif (q('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$email, $id])->fetchColumn()) flash('error', 'อีเมลนี้ถูกใช้โดยบัญชีอื่นแล้ว');
        elseif ($id === $u['id'] && $roleId !== (int)$t['role_id']) flash('error', 'เปลี่ยนบทบาทของตัวเองไม่ได้ เพื่อป้องกันระบบไม่มีผู้ดูแล');
        else {
            q('UPDATE users SET role_id = ?, organization_id = ?, first_name = ?, last_name = ?, email = ?, birth_date = ?, gender = ? WHERE id = ?',
              [$roleId, ($_POST['organization_id'] ?? '') ?: null, trim((string)$_POST['first_name']), trim((string)$_POST['last_name']), $email,
               ($_POST['birth_date'] ?? '') ?: null, ($_POST['gender'] ?? '') ?: null, $id]);
            audit('update_user', 'user', $id, $roleId !== (int)$t['role_id'] ? 'role ' . $t['role_id'] . '→' . $roleId : null);
            flash('ok', 'บันทึกการแก้ไขแล้ว');
        }
    }
    if ($action === 'password') {
        $pw = (string)$_POST['password'];
        if (strlen($pw) < 8) flash('error', 'รหัสผ่านต้องยาวอย่างน้อย 8 ตัวอักษร');
        else { q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $id]); audit('reset_password', 'user', $id); flash('ok', 'ตั้งรหัสผ่านใหม่แล้ว'); }
    }
    if ($action === 'assign') {
        $doc = (int)$_POST['doctor_id'];
        if (q("SELECT 1 FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND r.code = 'doctor'", [$doc])->fetchColumn()) {
            q('INSERT INTO care_assignments (patient_id, doctor_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE ended_at = NULL, assigned_at = NOW()', [$id, $doc]);
            audit('assign_doctor', 'user', $id, 'doctor ' . $doc);
            flash('ok', 'มอบหมายแพทย์แล้ว');
        }
    }
    if ($action === 'unassign') {
        q('UPDATE care_assignments SET ended_at = NOW() WHERE patient_id = ? AND doctor_id = ?', [$id, (int)$_POST['doctor_id']]);
        audit('unassign_doctor', 'user', $id, 'doctor ' . (int)$_POST['doctor_id']);
        flash('ok', 'ยกเลิกการมอบหมายแล้ว แพทย์ท่านนี้จะไม่เห็นข้อมูลผู้ป่วยรายนี้อีก');
    }
    if ($action === 'delete' && $id !== $u['id']) {
        // Right to erasure: cascades remove records, assessments, alerts, notes and consents
        q("UPDATE data_requests SET status = 'done', resolved_at = NOW(), resolved_by = ? WHERE user_id = ? AND type = 'delete' AND status = 'pending'", [$u['id'], $id]);
        q('DELETE FROM users WHERE id = ?', [$id]);
        audit('delete_user', 'user', null, 'erased ' . $t['username']);
        flash('ok', 'ลบบัญชี ' . $t['username'] . ' และข้อมูลทั้งหมดแล้ว');
        redirect('admin/users.php');
    }
    redirect('admin/user_edit.php?id=' . $id);
}

$assigned = $t['role'] === 'patient' ? q("SELECT d.id, CONCAT(d.first_name, ' ', d.last_name) name, ca.assigned_at FROM care_assignments ca JOIN users d ON d.id = ca.doctor_id
                                           WHERE ca.patient_id = ? AND ca.ended_at IS NULL", [$id])->fetchAll() : [];
$doctors = $t['role'] === 'patient' ? q("SELECT u.id, CONCAT(u.first_name, ' ', u.last_name) name FROM users u JOIN roles r ON r.id = u.role_id
                                          WHERE r.code = 'doctor' AND u.is_active = 1 ORDER BY u.first_name")->fetchAll() : [];
$caseload = $t['role'] === 'doctor' ? q("SELECT p.id, CONCAT(p.first_name, ' ', p.last_name) name FROM care_assignments ca JOIN users p ON p.id = ca.patient_id
                                          WHERE ca.doctor_id = ? AND ca.ended_at IS NULL", [$id])->fetchAll() : [];
$consents = q("SELECT p.name_th, c.granted_at FROM consent_purposes p LEFT JOIN consents c ON c.purpose_code = p.code AND c.user_id = ? AND c.withdrawn_at IS NULL", [$id])->fetchAll();

layout_start($t['first_name'] . ' ' . $t['last_name'], 'admin/users.php', ['crumb' => '<a href="' . url('admin/users.php') . '">ผู้ใช้งานและสิทธิ์</a>']);
?>
<div class="grid-2" style="grid-template-columns: 2fr 1fr">
  <section class="panel">
    <h2>ข้อมูลบัญชี</h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <div class="form-grid">
        <div class="field"><label for="role_id">บทบาท</label><select id="role_id" name="role_id">
          <?php foreach ($roles as $r): ?><option value="<?= $r['id'] ?>" <?= $r['id'] == $t['role_id'] ? 'selected' : '' ?>><?= e($r['name_th']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="org">สังกัด</label><select id="org" name="organization_id"><option value="">ไม่มี</option>
          <?php foreach ($orgs as $o): ?><option value="<?= $o['id'] ?>" <?= $o['id'] == $t['organization_id'] ? 'selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="fn">ชื่อ</label><input id="fn" name="first_name" type="text" value="<?= e($t['first_name']) ?>"></div>
        <div class="field"><label for="ln">นามสกุล</label><input id="ln" name="last_name" type="text" value="<?= e($t['last_name']) ?>"></div>
        <div class="field"><label for="em">อีเมล</label><input id="em" name="email" type="email" value="<?= e($t['email']) ?>"></div>
        <div class="field"><label for="bd">วันเกิด</label><input id="bd" name="birth_date" type="date" value="<?= e($t['birth_date']) ?>"></div>
        <div class="field"><label for="g">เพศ</label><select id="g" name="gender"><option value="">ไม่ระบุ</option>
          <?php foreach (['male' => 'ชาย', 'female' => 'หญิง', 'other' => 'อื่น ๆ'] as $v => $l): ?><option value="<?= $v ?>" <?= $t['gender'] === $v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
      </div>
      <dl class="meta" style="margin-top:1rem">
        <dt>ชื่อผู้ใช้</dt><dd><?= e($t['username']) ?></dd>
        <dt>สร้างเมื่อ</dt><dd><?= thai_date($t['created_at'], true) ?></dd>
        <dt>เข้าใช้ล่าสุด</dt><dd><?= thai_date($t['last_login_at'], true) ?></dd>
      </dl>
      <div class="form-actions">
        <button class="btn" type="submit">บันทึกการแก้ไข</button>
        <a class="btn btn-quiet" href="<?= url('admin/users.php') ?>">กลับไปหน้าผู้ใช้งาน</a>
      </div>
    </form>
  </section>

  <div>
    <section class="panel">
      <h2>ความยินยอม</h2>
      <ul class="notes"><?php foreach ($consents as $c): ?>
        <li><?= e($c['name_th']) ?><br><small class="muted"><?= $c['granted_at'] ? 'ยินยอม ' . thai_date($c['granted_at']) : 'ไม่ยินยอม' ?></small></li>
      <?php endforeach; ?></ul>
      <p class="muted"><small>ผู้ดูแลระบบเปลี่ยนความยินยอมแทนเจ้าของบัญชีไม่ได้</small></p>
    </section>
    <section class="panel">
      <h2>ตั้งรหัสผ่านใหม่</h2>
      <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="password">
        <div class="field"><label for="pw">รหัสผ่านใหม่</label><input id="pw" name="password" type="text" autocomplete="off" minlength="8"></div>
        <button class="btn btn-quiet" type="submit">ตั้งรหัสผ่าน</button></form>
    </section>
  </div>
</div>

<?php if ($t['role'] === 'patient'): ?>
<section class="panel">
  <h2>แพทย์ผู้ดูแล</h2>
  <?php if ($assigned): ?>
  <div class="table-wrap" style="margin-bottom:1rem"><table><tbody>
    <?php foreach ($assigned as $a): ?><tr><td><?= e($a['name']) ?></td><td>ตั้งแต่ <?= thai_date($a['assigned_at']) ?></td>
      <td class="num"><form method="post" data-confirm="ยกเลิกการมอบหมาย <?= e($a['name']) ?> หรือไม่"><?= csrf_field() ?><input type="hidden" name="action" value="unassign"><input type="hidden" name="doctor_id" value="<?= $a['id'] ?>">
        <button class="btn btn-sm btn-danger" type="submit">ยกเลิก</button></form></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php else: ?><p class="muted">ยังไม่มีแพทย์ผู้ดูแล</p><?php endif; ?>
  <form method="post" class="toolbar"><?= csrf_field() ?><input type="hidden" name="action" value="assign">
    <div class="field"><label for="doc">มอบหมายแพทย์</label><select id="doc" name="doctor_id">
      <?php foreach ($doctors as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
    <button class="btn" type="submit">มอบหมาย</button></form>
</section>
<?php elseif ($t['role'] === 'doctor'): ?>
<section class="panel">
  <h2>ผู้ป่วยในความดูแล (<?= count($caseload) ?>)</h2>
  <?php if (!$caseload): ?><p class="muted">ยังไม่มีผู้ป่วย มอบหมายได้จากหน้าแก้ไขของผู้ป่วยแต่ละราย</p><?php else: ?>
  <ul><?php foreach ($caseload as $c): ?><li><a href="<?= url('admin/user_edit.php?id=' . $c['id']) ?>"><?= e($c['name']) ?></a></li><?php endforeach; ?></ul>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($id !== $u['id']): ?>
<section class="panel" style="border-color:#E8B9BC">
  <h2>ลบบัญชีและข้อมูลทั้งหมด</h2>
  <p class="muted">ใช้เมื่อเจ้าของบัญชีขอลบข้อมูลตามสิทธิ์ PDPA ระบบจะลบบัญชี ค่าสุขภาพ ผลประเมิน การแจ้งเตือน และคำแนะนำทั้งหมด กู้คืนไม่ได้
    ถ้าต้องการหยุดใช้งานชั่วคราว ให้ใช้ “ระงับ” ในหน้าผู้ใช้งานแทน</p>
  <form method="post" data-confirm="ลบบัญชี <?= e($t['username']) ?> และข้อมูลทั้งหมดถาวรหรือไม่ กู้คืนไม่ได้"><?= csrf_field() ?><input type="hidden" name="action" value="delete">
    <button class="btn btn-danger" type="submit">ลบบัญชีถาวร</button></form>
</section>
<?php endif; ?>
<?php layout_end();
