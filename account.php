<?php
require __DIR__ . '/inc/bootstrap.php';
$u = require_role();
$id = $u['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'profile') {
        $first = trim((string)$_POST['first_name']); $last = trim((string)$_POST['last_name']);
        $email = trim((string)$_POST['email']); $phone = trim((string)($_POST['phone'] ?? ''));
        if ($first === '' || $last === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'กรุณากรอกชื่อ นามสกุล และอีเมลให้ถูกต้อง');
        } elseif (q('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$email, $id])->fetchColumn()) {
            flash('error', 'อีเมลนี้ถูกใช้โดยบัญชีอื่นแล้ว');
        } else {
            q('UPDATE users SET first_name = ?, last_name = ?, email = ?, phone = ? WHERE id = ?', [$first, $last, $email, $phone ?: null, $id]);
            $_SESSION['user']['first_name'] = $first; $_SESSION['user']['last_name'] = $last;
            audit('update_profile', 'user', $id);
            flash('ok', 'บันทึกข้อมูลส่วนตัวแล้ว');
        }
    }

    if ($action === 'password') {
        $hash = q('SELECT password_hash FROM users WHERE id = ?', [$id])->fetchColumn();
        $new = (string)$_POST['new_password'];
        if (!password_verify((string)$_POST['current_password'], $hash)) flash('error', 'รหัสผ่านปัจจุบันไม่ถูกต้อง');
        elseif (strlen($new) < 8) flash('error', 'รหัสผ่านใหม่ต้องยาวอย่างน้อย 8 ตัวอักษร');
        else {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $id]);
            audit('change_password', 'user', $id);
            flash('ok', 'เปลี่ยนรหัสผ่านแล้ว');
        }
    }

    if ($action === 'consent') {
        $purpose = (string)$_POST['purpose'];
        $p = q('SELECT * FROM consent_purposes WHERE code = ?', [$purpose])->fetch();
        if ($p && $_POST['grant'] === '1') { grant_consent($id, $purpose); audit('consent_grant', 'consent', $id, $purpose); flash('ok', 'ให้ความยินยอม “' . $p['name_th'] . '” แล้ว'); }
        elseif ($p && !$p['is_required']) { withdraw_consent($id, $purpose); audit('consent_withdraw', 'consent', $id, $purpose); flash('ok', 'ถอนความยินยอม “' . $p['name_th'] . '” แล้ว มีผลทันที'); }
        elseif ($p) flash('info', 'ความยินยอมข้อนี้จำเป็นต่อการใช้บัญชี หากต้องการถอน กรุณาส่งคำขอลบบัญชีด้านล่าง');
    }

    if ($action === 'export') {
        // Right of access / data portability (PDPA s.30–31): everything we hold about this user
        $data = [
            'exported_at' => date('c'),
            'profile' => q('SELECT username, email, first_name, last_name, gender, birth_date, phone, created_at, last_login_at FROM users WHERE id = ?', [$id])->fetch(),
            'consents' => q('SELECT purpose_code, version, granted_at, withdrawn_at FROM consents WHERE user_id = ?', [$id])->fetchAll(),
            'health_records' => q('SELECT r.recorded_at, mt.code AS metric, mt.unit, v.value FROM health_records r
                                     JOIN health_record_values v ON v.record_id = r.id JOIN metric_types mt ON mt.id = v.metric_type_id
                                    WHERE r.patient_id = ? ORDER BY r.recorded_at, mt.sort_order', [$id])->fetchAll(),
            'risk_assessments' => q('SELECT rm.code AS model, ra.assessed_at, ra.y_value, ra.risk_level, ra.inputs_json FROM risk_assessments ra
                                      JOIN risk_models rm ON rm.id = ra.model_id WHERE ra.patient_id = ?', [$id])->fetchAll(),
            'doctor_notes' => q('SELECT n.created_at, CONCAT(d.first_name, " ", d.last_name) AS doctor, n.topic, n.body, n.acknowledged_at FROM care_notes n
                                  JOIN users d ON d.id = n.doctor_id WHERE n.patient_id = ?', [$id])->fetchAll(),
            'who_viewed_my_data' => q("SELECT a.created_at, CONCAT(x.first_name, ' ', x.last_name) AS viewer, a.action FROM audit_logs a
                                        JOIN users x ON x.id = a.user_id WHERE a.entity = 'patient' AND a.entity_id = ?", [$id])->fetchAll(),
        ];
        audit('export_data', 'user', $id);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="my-health-data-' . date('Ymd') . '.json"');
        echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'request') {
        $type = in_array($_POST['type'] ?? '', ['delete', 'correct', 'other'], true) ? $_POST['type'] : 'other';
        $detail = mb_substr(trim((string)($_POST['detail'] ?? '')), 0, 500);
        if (q("SELECT 1 FROM data_requests WHERE user_id = ? AND type = ? AND status = 'pending'", [$id, $type])->fetchColumn()) {
            flash('info', 'คุณมีคำขอประเภทนี้ที่รอดำเนินการอยู่แล้ว');
        } else {
            q('INSERT INTO data_requests (user_id, username, type, detail) VALUES (?,?,?,?)', [$id, $u['username'], $type, $detail ?: null]);
            audit('data_request', 'user', $id, $type);
            flash('ok', 'ส่งคำขอแล้ว ผู้ดูแลระบบจะดำเนินการภายใน 30 วัน');
        }
    }
    redirect('account.php');
}

$me = q('SELECT u.*, r.name_th AS role_th FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [$id])->fetch();
$purposes = q("SELECT p.*, c.granted_at FROM consent_purposes p
                 LEFT JOIN consents c ON c.purpose_code = p.code AND c.user_id = ? AND c.withdrawn_at IS NULL
                ORDER BY p.is_required DESC, p.code", [$id])->fetchAll();
$requests = q('SELECT * FROM data_requests WHERE user_id = ? ORDER BY created_at DESC', [$id])->fetchAll();
$viewers = q("SELECT a.created_at, CONCAT(x.first_name, ' ', x.last_name) AS viewer, r.name_th AS role_th
                FROM audit_logs a JOIN users x ON x.id = a.user_id JOIN roles r ON r.id = x.role_id
               WHERE a.entity = 'patient' AND a.entity_id = ? AND a.user_id <> ? ORDER BY a.created_at DESC LIMIT 10", [$id, $id])->fetchAll();

layout_start('บัญชีและความเป็นส่วนตัว', 'account.php');
?>
<div class="grid-2">
  <section class="panel">
    <h2>ข้อมูลส่วนตัว</h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="profile">
      <div class="form-grid">
        <div class="field"><label for="fn">ชื่อ</label><input id="fn" name="first_name" type="text" required value="<?= e($me['first_name']) ?>"></div>
        <div class="field"><label for="ln">นามสกุล</label><input id="ln" name="last_name" type="text" required value="<?= e($me['last_name']) ?>"></div>
        <div class="field"><label for="em">อีเมล</label><input id="em" name="email" type="email" required value="<?= e($me['email']) ?>"></div>
        <div class="field"><label for="ph">เบอร์โทร (ไม่บังคับ)</label><input id="ph" name="phone" type="text" value="<?= e($me['phone']) ?>"></div>
      </div>
      <dl class="meta" style="margin-top:1rem">
        <dt>ชื่อผู้ใช้</dt><dd><?= e($me['username']) ?></dd>
        <dt>บทบาท</dt><dd><?= e($me['role_th']) ?></dd>
        <dt>วันเกิด</dt><dd><?= thai_date($me['birth_date']) ?> <small class="muted">(แก้ไขได้โดยส่งคำขอด้านล่าง)</small></dd>
      </dl>
      <div class="form-actions"><button class="btn" type="submit">บันทึกข้อมูลส่วนตัว</button></div>
    </form>
  </section>

  <section class="panel">
    <h2>เปลี่ยนรหัสผ่าน</h2>
    <form method="post" class="stack">
      <?= csrf_field() ?><input type="hidden" name="action" value="password">
      <div class="field"><label for="cp">รหัสผ่านปัจจุบัน</label><input id="cp" name="current_password" type="password" autocomplete="current-password" required></div>
      <div class="field"><label for="np">รหัสผ่านใหม่</label><input id="np" name="new_password" type="password" autocomplete="new-password" minlength="8" required><small>อย่างน้อย 8 ตัวอักษร</small></div>
      <div class="form-actions"><button class="btn" type="submit">เปลี่ยนรหัสผ่าน</button></div>
    </form>
  </section>
</div>

<?php if ($u['role'] === 'patient'): ?>
<section class="panel">
  <div class="panel-head"><h2>ความยินยอมของฉัน</h2><a href="<?= url('privacy.php') ?>">อ่านประกาศความเป็นส่วนตัว</a></div>
  <div class="table-wrap">
  <table>
    <thead><tr><th>เรื่อง</th><th>สถานะ</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($purposes as $p): $on = $p['granted_at'] !== null; ?>
      <tr>
        <td><strong><?= e($p['name_th']) ?></strong><br><small class="muted"><?= e($p['description']) ?></small></td>
        <td><?= $on ? '<span class="tag tag-normal">ยินยอมแล้ว</span><br><small class="muted">' . thai_date($p['granted_at']) . '</small>' : '<span class="tag tag-none">ไม่ยินยอม</span>' ?></td>
        <td class="num">
          <?php if (!$p['is_required'] || !$on): ?>
          <form method="post" <?= $on && $p['code'] === 'share_doctor' ? 'data-confirm="แพทย์ที่ดูแลคุณจะดูข้อมูลสุขภาพและส่งคำแนะนำไม่ได้ทันทีหลังถอน ต้องการถอนความยินยอมหรือไม่"' : '' ?>>
            <?= csrf_field() ?><input type="hidden" name="action" value="consent"><input type="hidden" name="purpose" value="<?= e($p['code']) ?>">
            <input type="hidden" name="grant" value="<?= $on ? '0' : '1' ?>">
            <button class="btn btn-sm <?= $on ? 'btn-danger' : 'btn-quiet' ?>" type="submit"><?= $on ? 'ถอนความยินยอม' : 'ให้ความยินยอม' ?></button>
          </form>
          <?php else: ?><small class="muted">จำเป็นต่อการใช้บัญชี</small><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>

<section class="panel">
  <h2>ใครเปิดดูข้อมูลของฉัน</h2>
  <?php if (!$viewers): ?><p class="muted">ยังไม่มีผู้อื่นเปิดดูข้อมูลสุขภาพของคุณ</p><?php else: ?>
  <div class="table-wrap"><table><thead><tr><th>เวลา</th><th>ผู้เปิดดู</th><th>บทบาท</th></tr></thead><tbody>
    <?php foreach ($viewers as $v): ?><tr><td class="nowrap"><?= thai_date($v['created_at'], true) ?></td><td><?= e($v['viewer']) ?></td><td><?= e($v['role_th']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</section>
<?php endif; ?>

<div class="grid-2">
  <section class="panel">
    <h2>ดาวน์โหลดข้อมูลของฉัน</h2>
    <p class="muted">ไฟล์ JSON ที่มีข้อมูลบัญชี ความยินยอม ค่าสุขภาพ ผลประเมิน คำแนะนำจากแพทย์ และประวัติการเปิดดูข้อมูลทั้งหมดของคุณ</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="export">
      <button class="btn btn-quiet" type="submit">ดาวน์โหลดข้อมูล (.json)</button></form>
  </section>

  <section class="panel">
    <h2>ส่งคำขอถึงผู้ดูแลระบบ</h2>
    <form method="post" class="stack" data-confirm="ส่งคำขอนี้ถึงผู้ดูแลระบบหรือไม่ หากเป็นคำขอลบบัญชี ข้อมูลทั้งหมดของคุณจะถูกลบและกู้คืนไม่ได้">
      <?= csrf_field() ?><input type="hidden" name="action" value="request">
      <div class="field"><label for="rt">ประเภทคำขอ</label>
        <select id="rt" name="type"><option value="correct">แก้ไขข้อมูลให้ถูกต้อง</option><option value="delete">ลบบัญชีและข้อมูลทั้งหมด</option><option value="other">อื่น ๆ</option></select></div>
      <div class="field"><label for="rd">รายละเอียด</label><textarea id="rd" name="detail" rows="3" maxlength="500"></textarea></div>
      <div class="form-actions"><button class="btn btn-quiet" type="submit">ส่งคำขอ</button></div>
    </form>
    <?php if ($requests): ?>
      <h3 style="margin-top:1rem">คำขอของฉัน</h3>
      <ul class="notes"><?php foreach ($requests as $r): ?>
        <li><?= e(['delete' => 'ลบบัญชี', 'correct' => 'แก้ไขข้อมูล', 'other' => 'อื่น ๆ'][$r['type']]) ?> ·
          <?= e(['pending' => 'รอดำเนินการ', 'done' => 'ดำเนินการแล้ว', 'rejected' => 'ไม่อนุมัติ'][$r['status']]) ?>
          <br><small class="muted"><?= thai_date($r['created_at'], true) ?></small></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>
  </section>
</div>
<?php layout_end();
