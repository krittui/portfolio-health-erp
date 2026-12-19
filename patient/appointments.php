<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_role('patient');
$id = $u['id'];
$doctors = q("SELECT d.id, CONCAT(d.first_name, ' ', d.last_name) name, d.organization_id FROM care_assignments ca JOIN users d ON d.id = ca.doctor_id
               WHERE ca.patient_id = ? AND ca.ended_at IS NULL", [$id])->fetchAll();
$docIds = array_column($doctors, 'id');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'cancel') {
        $aid = (int)($_POST['appointment_id'] ?? 0);
        q("UPDATE appointments SET status = 'cancelled' WHERE id = ? AND patient_id = ? AND status IN ('requested','confirmed') AND starts_at > NOW()", [$aid, $id]);
        audit('cancel_appointment', 'appointment', $aid);
        flash('ok', 'ยกเลิกนัดหมายแล้ว');
    } else {
        $doc = (int)($_POST['doctor_id'] ?? 0);
        $date = (string)($_POST['date'] ?? ''); $time = (string)($_POST['time'] ?? '');
        $channel = in_array($_POST['channel'] ?? '', array_keys(CHANNEL_TH), true) ? $_POST['channel'] : 'clinic';
        $reason = trim((string)($_POST['reason'] ?? ''));
        $at = strtotime("$date $time");
        if (!in_array($doc, $docIds, true)) flash('error', 'เลือกแพทย์ผู้ดูแลของคุณ');
        elseif (!$at || $at < strtotime('tomorrow') || $at > strtotime('+60 days')) flash('error', 'เลือกวันที่ตั้งแต่พรุ่งนี้ถึง 60 วันข้างหน้า');
        elseif ($reason === '') flash('error', 'กรุณาระบุเหตุผลที่ขอนัด');
        elseif (q("SELECT 1 FROM appointments WHERE doctor_id = ? AND starts_at = ? AND status IN ('requested','confirmed')", [$doc, date('Y-m-d H:i:s', $at)])->fetchColumn())
            flash('error', 'เวลานี้มีผู้จองแล้ว กรุณาเลือกเวลาอื่น');
        else {
            $org = current(array_filter($doctors, fn($d) => $d['id'] === $doc))['organization_id'];
            q('INSERT INTO appointments (patient_id, doctor_id, organization_id, starts_at, channel, reason, created_by) VALUES (?,?,?,?,?,?,?)',
              [$id, $doc, $org, date('Y-m-d H:i:s', $at), $channel, mb_substr($reason, 0, 255), $id]);
            audit('request_appointment', 'appointment', (int)db()->lastInsertId());
            flash('ok', 'ส่งคำขอนัดหมายแล้ว รอแพทย์ยืนยัน');
        }
    }
    redirect('patient/appointments.php');
}

$upcoming = appointments_for('patient_id', $id, "a.starts_at >= NOW() AND a.status IN ('requested','confirmed')");
$past = array_reverse(appointments_for('patient_id', $id, "(a.starts_at < NOW() OR a.status IN ('completed','cancelled','no_show'))"));

layout_start('นัดหมาย', 'patient/appointments.php');
?>
<div class="grid-2" style="grid-template-columns: 1.4fr 1fr">
  <section class="panel">
    <h2>นัดหมายที่จะถึง</h2>
    <?php if (!$upcoming): ?><p class="muted">ยังไม่มีนัดหมาย ขอนัดแพทย์ได้จากแบบฟอร์มด้านข้าง</p><?php else: ?>
    <ul class="timeline"><?php foreach ($upcoming as $a): ?>
      <li>
        <div class="tl-date"><b><?= date('j', strtotime($a['starts_at'])) ?></b><?= e(explode(' ', thai_date($a['starts_at']))[1]) ?></div>
        <div class="tl-body">
          <strong><?= e($a['reason']) ?></strong> <span class="tag tag-<?= APPT_TAG[$a['status']] ?>"><?= APPT_STATUS[$a['status']] ?></span>
          <br><small class="muted"><?= date('H:i', strtotime($a['starts_at'])) ?> น. · <?= e($a['doctor']) ?> · <?= CHANNEL_TH[$a['channel']] ?><?= $a['org'] ? ' · ' . e($a['org']) : '' ?></small>
        </div>
        <form method="post" data-confirm="ยกเลิกนัด “<?= e($a['reason']) ?>” วันที่ <?= e(thai_date($a['starts_at'], true)) ?> หรือไม่">
          <?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="appointment_id" value="<?= $a['id'] ?>">
          <button class="btn btn-sm btn-danger" type="submit">ยกเลิก</button></form>
      </li>
    <?php endforeach; ?></ul>
    <?php endif; ?>
  </section>

  <section class="panel">
    <h2>ขอนัดแพทย์</h2>
    <?php if (!$doctors): ?><p class="muted">คุณยังไม่มีแพทย์ผู้ดูแล</p><?php else: ?>
    <form method="post" class="stack">
      <?= csrf_field() ?><input type="hidden" name="action" value="request">
      <div class="field"><label for="doctor_id">แพทย์</label><select id="doctor_id" name="doctor_id">
        <?php foreach ($doctors as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
      <div class="form-grid form-grid-tight">
        <div class="field"><label for="date">วันที่</label><input id="date" name="date" type="date" required min="<?= date('Y-m-d', strtotime('tomorrow')) ?>" max="<?= date('Y-m-d', strtotime('+60 days')) ?>"></div>
        <div class="field"><label for="time">เวลา</label><select id="time" name="time">
          <?php foreach (['09:00','09:20','09:40','10:00','10:20','10:40','11:00','13:00','13:20','13:40','14:00','14:20','14:40','15:00'] as $t): ?><option><?= $t ?></option><?php endforeach; ?></select></div>
      </div>
      <fieldset style="margin:0"><legend>ช่องทาง</legend><div class="choice">
        <?php foreach (CHANNEL_TH as $k => $l): ?><label><input type="radio" name="channel" value="<?= $k ?>" <?= $k === 'clinic' ? 'checked' : '' ?>> <?= $l ?></label><?php endforeach; ?></div></fieldset>
      <div class="field"><label for="reason">เหตุผลที่ขอนัด</label><input id="reason" name="reason" type="text" maxlength="255" required placeholder="เช่น ปรึกษาผลน้ำตาลที่สูงขึ้น"></div>
      <button class="btn" type="submit">ส่งคำขอนัด</button>
    </form>
    <?php endif; ?>
  </section>
</div>

<section class="panel">
  <h2>ประวัติการนัดหมาย</h2>
  <?php if (!$past): ?><p class="muted">ยังไม่มีประวัติ</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>วันที่</th><th>แพทย์</th><th>เรื่อง</th><th>ช่องทาง</th><th>สถานะ</th><th>บันทึกจากแพทย์</th></tr></thead>
    <tbody><?php foreach ($past as $a): ?>
      <tr><td class="nowrap"><?= thai_date($a['starts_at'], true) ?></td><td><?= e($a['doctor']) ?></td><td><?= e($a['reason']) ?></td>
        <td><?= CHANNEL_TH[$a['channel']] ?></td><td><span class="tag tag-<?= APPT_TAG[$a['status']] ?>"><?= APPT_STATUS[$a['status']] ?></span></td>
        <td><?= e($a['doctor_note'] ?? '—') ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php layout_end();
