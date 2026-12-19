<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_role('doctor', 'admin');
$isDoctor = $u['role'] === 'doctor';

// Cohort: a doctor's consenting patients; admin: every patient
$ids = $isDoctor
    ? q("SELECT ca.patient_id FROM care_assignments ca JOIN consents c ON c.user_id = ca.patient_id AND c.purpose_code = 'share_doctor' AND c.withdrawn_at IS NULL
          WHERE ca.doctor_id = ? AND ca.ended_at IS NULL", [$u['id']])->fetchAll(PDO::FETCH_COLUMN)
    : q("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code = 'patient' AND u.is_active = 1")->fetchAll(PDO::FETCH_COLUMN);
$ids = array_map('intval', $ids) ?: [0];
$in = implode(',', $ids);   // integers only: safe to inline

// Metric averages: last 30 days vs the 30 days before (improving or worsening)
$compare = q("SELECT mt.code, mt.name_th, mt.unit, mt.normal_min, mt.normal_max,
                     AVG(CASE WHEN r.recorded_at >= NOW() - INTERVAL 30 DAY THEN v.value END) now_avg,
                     AVG(CASE WHEN r.recorded_at < NOW() - INTERVAL 30 DAY THEN v.value END) prev_avg,
                     ROUND(100 * AVG(CASE WHEN r.recorded_at >= NOW() - INTERVAL 30 DAY THEN v.value BETWEEN mt.normal_min AND mt.normal_max END)) pct_ok
                FROM health_record_values v JOIN health_records r ON r.id = v.record_id JOIN metric_types mt ON mt.id = v.metric_type_id
               WHERE r.patient_id IN ($in) AND r.recorded_at >= NOW() - INTERVAL 60 DAY AND mt.normal_min IS NOT NULL
               GROUP BY mt.id ORDER BY mt.sort_order")->fetchAll();

$riskDist = q("SELECT rm.name_th, SUM(ra.risk_level = 'high') high, SUM(ra.risk_level = 'low') low FROM risk_assessments ra JOIN risk_models rm ON rm.id = ra.model_id
                WHERE ra.patient_id IN ($in) AND ra.assessed_at = (SELECT MAX(x.assessed_at) FROM risk_assessments x WHERE x.patient_id = ra.patient_id AND x.model_id = ra.model_id)
                GROUP BY rm.id")->fetchAll();

$weekly = q("SELECT YEARWEEK(recorded_at, 1) wk, MIN(DATE(recorded_at)) d, COUNT(*) n FROM health_records
              WHERE patient_id IN ($in) AND recorded_at >= CURDATE() - INTERVAL 12 WEEK GROUP BY wk ORDER BY wk")->fetchAll();
$weeklySeries = array_map(fn($w) => [strtotime($w['d']) * 1000, (int)$w['n']], $weekly);

// Who needs attention: high risk, low adherence, or not recording
$attention = [];
foreach ($ids as $pid) {
    if (!$pid) continue;
    $reasons = [];
    foreach (latest_risks($pid) as $rk) if ($rk['risk_level'] === 'high') $reasons[] = $rk['name_th'] . 'สูง';
    $adh = adherence($pid);
    if ($adh !== null && $adh < 70) $reasons[] = "กินยาตามสั่ง $adh%";
    $last = q('SELECT MAX(recorded_at) FROM health_records WHERE patient_id = ?', [$pid])->fetchColumn();
    if (!$last || strtotime($last) < strtotime('-7 days')) $reasons[] = 'ไม่ได้บันทึกค่าเกิน 7 วัน';
    if ($reasons) $attention[] = ['id' => $pid, 'name' => q("SELECT CONCAT(first_name, ' ', last_name) FROM users WHERE id = ?", [$pid])->fetchColumn(), 'reasons' => $reasons];
}
usort($attention, fn($a, $b) => count($b['reasons']) <=> count($a['reasons']));

$appts = q("SELECT CONCAT(YEAR(starts_at), '-Q', QUARTER(starts_at)) q, SUM(status = 'completed') done, SUM(status = 'no_show') noshow, SUM(status = 'cancelled') cancelled
              FROM appointments WHERE patient_id IN ($in) AND starts_at < NOW()" . ($isDoctor ? ' AND doctor_id = ' . (int)$u['id'] : '') . ' GROUP BY q ORDER BY q')->fetchAll();

layout_start($isDoctor ? 'สถิติผู้ป่วยของฉัน' : 'สถิติการดูแลผู้ป่วย', 'doctor/report.php', ['charts' => true]);
?>
<div class="kpis">
  <div class="kpi"><span>ผู้ป่วยในรายงาน</span><b class="reading-value"><?= count(array_filter($ids)) ?></b></div>
  <div class="kpi"><span>ต้องติดตามใกล้ชิด</span><b class="reading-value" style="color:var(--risk)"><?= count($attention) ?></b></div>
  <div class="kpi"><span>บันทึกค่าสุขภาพ 7 วัน</span><b class="reading-value"><?= (int)q("SELECT COUNT(*) FROM health_records WHERE patient_id IN ($in) AND recorded_at >= NOW() - INTERVAL 7 DAY")->fetchColumn() ?></b></div>
  <div class="kpi"><span>ผลประเมินความเสี่ยงสูง</span><b class="reading-value"><?= array_sum(array_column($riskDist, 'high')) ?></b></div>
</div>

<div class="grid-2">
  <section class="panel">
    <h2>ผู้ป่วยที่ควรติดตาม</h2>
    <?php if (!$attention): ?><p class="muted">ไม่มีผู้ป่วยที่เข้าเกณฑ์ต้องติดตาม</p><?php else: ?>
    <ul class="notes"><?php foreach (array_slice($attention, 0, 8) as $a): ?>
      <li><a href="<?= url('doctor/patient.php?id=' . $a['id']) ?>"><strong><?= e($a['name']) ?></strong></a><br><small class="muted"><?= e(implode(' · ', $a['reasons'])) ?></small></li>
    <?php endforeach; ?></ul><?php endif; ?>
  </section>
  <section class="panel">
    <h2>การบันทึกค่าสุขภาพรายสัปดาห์</h2>
    <div id="weekly" class="chart-sm" role="img" aria-label="กราฟจำนวนการบันทึกรายสัปดาห์"></div>
    <script>document.addEventListener('DOMContentLoaded', () => trendChart('weekly', {name: 'จำนวนบันทึก', unit: 'ครั้ง', min: null, max: null, data: <?= json_encode($weeklySeries) ?>}));</script>
  </section>
</div>

<section class="panel">
  <h2>ค่าสุขภาพเฉลี่ย 30 วันล่าสุด เทียบ 30 วันก่อนหน้า</h2>
  <div class="table-wrap"><table>
    <thead><tr><th>ค่าสุขภาพ</th><th class="num">30 วันก่อนหน้า</th><th class="num">30 วันล่าสุด</th><th>แนวโน้ม</th><th class="num">อยู่ในเกณฑ์</th></tr></thead>
    <tbody><?php foreach ($compare as $c):
        $mid = ((float)$c['normal_min'] + (float)$c['normal_max']) / 2;
        $better = $c['prev_avg'] !== null && abs($c['now_avg'] - $mid) < abs($c['prev_avg'] - $mid);
        $same = $c['prev_avg'] === null || abs($c['now_avg'] - $c['prev_avg']) < 0.02 * max(1, abs((float)$c['prev_avg'])); ?>
      <tr><td><?= e($c['name_th']) ?> <small class="muted"><?= e($c['unit']) ?></small></td>
        <td class="num"><?= $c['prev_avg'] === null ? '—' : fmt_num((float)$c['prev_avg']) ?></td><td class="num"><b><?= fmt_num((float)$c['now_avg']) ?></b></td>
        <td><?= $same ? '<span class="tag tag-none">คงที่</span>' : ($better ? '<span class="tag tag-normal">ดีขึ้น</span>' : '<span class="tag tag-low">แย่ลง</span>') ?></td>
        <td class="num"><?= (int)$c['pct_ok'] ?>%</td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <p class="muted" style="margin-top:.75rem"><small>“ดีขึ้น” คือค่าเฉลี่ยเข้าใกล้กึ่งกลางช่วงปกติมากขึ้น</small></p>
</section>

<div class="grid-2">
  <section class="panel">
    <h2>ผลประเมินความเสี่ยงล่าสุดของแต่ละคน</h2>
    <div class="stack"><?php foreach ($riskDist as $r): $t = $r['high'] + $r['low']; ?>
      <div><strong><?= e($r['name_th']) ?></strong>
        <div class="bar bar-risk"><span style="width:<?= $t ? round($r['high'] / $t * 100) : 0 ?>%"></span></div>
        <small class="muted">สูง <?= (int)$r['high'] ?> คน · ต่ำ <?= (int)$r['low'] ?> คน</small></div>
    <?php endforeach; ?><?php if (!$riskDist): ?><p class="muted">ยังไม่มีผลประเมิน</p><?php endif; ?></div>
  </section>
  <section class="panel">
    <h2>นัดหมายรายไตรมาส</h2>
    <?php if (!$appts): ?><p class="muted">ยังไม่มีข้อมูล</p><?php else: ?>
    <div class="table-wrap"><table><thead><tr><th>ไตรมาส</th><th class="num">พบแล้ว</th><th class="num">ไม่มา</th><th class="num">ยกเลิก</th></tr></thead>
      <tbody><?php foreach ($appts as $a): ?><tr><td><?= e($a['q']) ?></td><td class="num"><?= (int)$a['done'] ?></td><td class="num"><?= (int)$a['noshow'] ?></td><td class="num"><?= (int)$a['cancelled'] ?></td></tr><?php endforeach; ?></tbody>
    </table></div><?php endif; ?>
  </section>
</div>
<?php layout_end();
