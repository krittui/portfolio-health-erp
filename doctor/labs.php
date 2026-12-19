<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_role('doctor');

$pending = q("SELECT lo.*, CONCAT(p.first_name, ' ', p.last_name) patient, DATEDIFF(CURDATE(), DATE(lo.ordered_at)) age_days
                FROM lab_orders lo JOIN users p ON p.id = lo.patient_id
               WHERE lo.doctor_id = ? AND lo.status = 'ordered' ORDER BY lo.ordered_at", [$u['id']])->fetchAll();
// Abnormal results in the last 45 days for patients this doctor can still see
$abnormal = q("SELECT lo.patient_id, CONCAT(p.first_name, ' ', p.last_name) patient, lo.collected_at, t.name_th, t.unit, r.value, t.normal_min, t.normal_max
                 FROM lab_results r JOIN lab_orders lo ON lo.id = r.order_id JOIN lab_tests t ON t.id = r.lab_test_id JOIN users p ON p.id = lo.patient_id
                 JOIN care_assignments ca ON ca.patient_id = lo.patient_id AND ca.doctor_id = ? AND ca.ended_at IS NULL
                 JOIN consents c ON c.user_id = lo.patient_id AND c.purpose_code = 'share_doctor' AND c.withdrawn_at IS NULL
                WHERE lo.collected_at >= NOW() - INTERVAL 45 DAY AND (r.value < t.normal_min OR r.value > t.normal_max)
                ORDER BY lo.collected_at DESC, p.first_name", [$u['id']])->fetchAll();

layout_start('ผลแล็บ', 'doctor/labs.php');
?>
<section class="panel">
  <h2>คำสั่งตรวจที่รอผล (<?= count($pending) ?>)</h2>
  <?php if (!$pending): ?><p class="muted">ไม่มีคำสั่งตรวจค้าง สั่งตรวจได้จากแท็บ “ผลแล็บ” ในหน้าผู้ป่วย</p><?php else: ?>
  <div class="table-wrap"><table><thead><tr><th>ผู้ป่วย</th><th>สั่งเมื่อ</th><th class="num">ค้างมา</th><th>หมายเหตุ</th><th></th></tr></thead>
    <tbody><?php foreach ($pending as $o): ?><tr>
      <td><?= e($o['patient']) ?></td><td class="nowrap"><?= thai_date($o['ordered_at']) ?></td>
      <td class="num"<?= $o['age_days'] > 7 ? ' style="color:var(--risk);font-weight:600"' : '' ?>><?= (int)$o['age_days'] ?> วัน</td>
      <td><?= e($o['note'] ?? '—') ?></td>
      <td class="num"><a class="btn btn-sm" href="<?= url('doctor/patient.php?id=' . $o['patient_id'] . '&tab=labs') ?>">บันทึกผล</a></td></tr><?php endforeach; ?></tbody>
  </table></div><?php endif; ?>
</section>

<section class="panel">
  <h2>ค่าผิดปกติใน 45 วันล่าสุด (<?= count($abnormal) ?>)</h2>
  <?php if (!$abnormal): ?><p class="muted">ไม่มีค่าผิดปกติ</p><?php else: ?>
  <div class="table-wrap"><table><thead><tr><th>ผู้ป่วย</th><th>วันที่ตรวจ</th><th>รายการ</th><th class="num">ผล</th><th>ค่าปกติ</th><th>สถานะ</th></tr></thead>
    <tbody><?php foreach ($abnormal as $r): $st = metric_status($r, (float)$r['value']); ?><tr>
      <td><a href="<?= url('doctor/patient.php?id=' . $r['patient_id'] . '&tab=labs') ?>"><?= e($r['patient']) ?></a></td>
      <td class="nowrap"><?= thai_date($r['collected_at']) ?></td><td><?= e($r['name_th']) ?></td>
      <td class="num"><b><?= fmt_num((float)$r['value']) ?></b> <small class="muted"><?= e($r['unit']) ?></small></td>
      <td class="nowrap"><?= (float)$r['normal_min'] > 0 ? fmt_num((float)$r['normal_min']) . '–' : '≤ ' ?><?= fmt_num((float)$r['normal_max']) ?></td>
      <td><span class="tag tag-<?= $st ?>"><?= STATUS_TH[$st] ?></span></td></tr><?php endforeach; ?></tbody>
  </table></div><?php endif; ?>
</section>
<?php layout_end();
