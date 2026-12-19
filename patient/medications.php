<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_role('patient');
$id = $u['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $rx = q("SELECT * FROM prescriptions WHERE id = ? AND patient_id = ? AND status = 'active'", [(int)($_POST['rx'] ?? 0), $id])->fetch();
    if ($rx) {
        if (($_POST['action'] ?? '') === 'take') {
            q('INSERT INTO medication_intakes (prescription_id, taken_on, doses_taken) VALUES (?, CURDATE(), 1)
               ON DUPLICATE KEY UPDATE doses_taken = LEAST(doses_taken + 1, ?)', [$rx['id'], $rx['times_per_day']]);
        } else {
            q('UPDATE medication_intakes SET doses_taken = doses_taken - 1 WHERE prescription_id = ? AND taken_on = CURDATE()', [$rx['id']]);
            q('DELETE FROM medication_intakes WHERE prescription_id = ? AND taken_on = CURDATE() AND doses_taken <= 0', [$rx['id']]);
        }
        audit('medication_intake', 'prescription', (int)$rx['id'], $_POST['action'] ?? '');
    }
    redirect('patient/medications.php');
}

$rxs = q("SELECT p.*, m.name, m.strength, m.form, m.purpose_th, CONCAT(d.first_name, ' ', d.last_name) doctor,
                 COALESCE((SELECT doses_taken FROM medication_intakes WHERE prescription_id = p.id AND taken_on = CURDATE()), 0) today
            FROM prescriptions p JOIN medications m ON m.id = p.medication_id LEFT JOIN users d ON d.id = p.doctor_id
           WHERE p.patient_id = ? ORDER BY p.status, p.start_date DESC", [$id])->fetchAll();
$active = array_filter($rxs, fn($r) => $r['status'] === 'active');
$stopped = array_filter($rxs, fn($r) => $r['status'] === 'stopped');
$adh = adherence($id);
$days14 = array_map(fn($i) => date('Y-m-d', strtotime("-$i day")), range(13, 0));

layout_start('ยาของฉัน', 'patient/medications.php');
?>
<?php if (!$rxs): ?>
  <div class="panel empty"><p>ยังไม่มียาที่แพทย์สั่ง เมื่อแพทย์ผู้ดูแลสั่งยา รายการจะแสดงที่นี่พร้อมช่องบันทึกการกินยาแต่ละวัน</p></div>
<?php else: ?>
<div class="kpis">
  <div class="kpi"><span>ยาที่ใช้อยู่</span><b class="reading-value"><?= count($active) ?></b></div>
  <div class="kpi"><span>กินยาครบตามสั่ง (30 วัน)</span><b class="reading-value" <?= $adh !== null && $adh < 80 ? 'style="color:var(--watch)"' : '' ?>><?= $adh ?? '—' ?>%</b></div>
  <div class="kpi"><span>วันนี้กินแล้ว</span><b class="reading-value"><?= array_sum(array_column($active, 'today')) ?>/<?= array_sum(array_column($active, 'times_per_day')) ?></b><small class="muted">ครั้ง</small></div>
  <div class="kpi"><span>หยุดใช้แล้ว</span><b class="reading-value"><?= count($stopped) ?></b></div>
</div>

<section class="panel">
  <h2>วันนี้ <?= thai_date(date('Y-m-d')) ?></h2>
  <div class="table-wrap"><table>
    <thead><tr><th style="min-width:12rem">ยา</th><th style="min-width:11rem">วิธีใช้</th><th>14 วันล่าสุด</th><th class="num">วันนี้</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($active as $r):
        $taken = q('SELECT taken_on, doses_taken FROM medication_intakes WHERE prescription_id = ? AND taken_on >= CURDATE() - INTERVAL 13 DAY', [$r['id']])->fetchAll(PDO::FETCH_KEY_PAIR); ?>
      <tr>
        <td><strong><?= e($r['name']) ?> <?= e($r['strength']) ?></strong><br><small class="muted"><?= e($r['purpose_th']) ?> · สั่งโดย <?= e($r['doctor'] ?? '—') ?></small></td>
        <td><?= e($r['dose']) ?> วันละ <?= (int)$r['times_per_day'] ?> ครั้ง<br><small class="muted"><?= e($r['instructions'] ?? '') ?></small></td>
        <td><span class="dots" aria-label="กินยาครบ <?= count(array_filter($days14, fn($d) => ($taken[$d] ?? 0) >= $r['times_per_day'])) ?> จาก 14 วัน">
          <?php foreach ($days14 as $d): $t = (int)($taken[$d] ?? 0); $cls = $d < $r['start_date'] ? 'na' : ($t >= $r['times_per_day'] ? 'full' : ($t > 0 ? 'part' : 'miss')); ?>
            <i class="dot dot-<?= $cls ?>" title="<?= e(thai_date($d)) ?>: <?= $t ?>/<?= (int)$r['times_per_day'] ?>"></i>
          <?php endforeach; ?></span></td>
        <td class="num"><b><?= (int)$r['today'] ?>/<?= (int)$r['times_per_day'] ?></b></td>
        <td><div class="row-actions">
          <?php if ($r['today'] < $r['times_per_day']): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="rx" value="<?= $r['id'] ?>"><input type="hidden" name="action" value="take">
            <button class="btn btn-sm" type="submit">กินแล้ว</button></form>
          <?php endif; ?>
          <?php if ($r['today'] > 0): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="rx" value="<?= $r['id'] ?>"><input type="hidden" name="action" value="undo">
            <button class="btn btn-sm btn-quiet" type="submit">ย้อนกลับ</button></form>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="muted" style="margin-top:.75rem"><small><i class="dot dot-full"></i> ครบ <i class="dot dot-part"></i> ไม่ครบ <i class="dot dot-miss"></i> ไม่ได้กิน · อย่าหยุดหรือปรับยาเองโดยไม่ปรึกษาแพทย์</small></p>
</section>

<?php if ($stopped): ?>
<section class="panel">
  <h2>ยาที่หยุดใช้แล้ว</h2>
  <ul class="notes"><?php foreach ($stopped as $r): ?>
    <li><?= e($r['name'] . ' ' . $r['strength']) ?> <small class="muted">ใช้ <?= thai_date($r['start_date']) ?> – <?= thai_date($r['end_date']) ?></small></li>
  <?php endforeach; ?></ul>
</section>
<?php endif; ?>
<?php endif; ?>
<?php layout_end();
