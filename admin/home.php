<?php
require __DIR__ . '/../inc/bootstrap.php';
require_role('admin');

$k = q("SELECT
    (SELECT COUNT(*) FROM users WHERE is_active = 1) AS users,
    (SELECT COUNT(*) FROM users WHERE last_login_at >= NOW() - INTERVAL 7 DAY) AS active7,
    (SELECT COUNT(*) FROM health_records WHERE recorded_at >= NOW() - INTERVAL 30 DAY) AS records30,
    (SELECT COUNT(*) FROM data_requests WHERE status = 'pending') AS pending")->fetch();
$byRole = q('SELECT r.name_th, COUNT(u.id) n FROM roles r LEFT JOIN users u ON u.role_id = r.id AND u.is_active = 1 GROUP BY r.id ORDER BY r.id')->fetchAll();
$visits = q('SELECT visit_date, total FROM site_visits WHERE visit_date >= CURDATE() - INTERVAL 29 DAY ORDER BY visit_date')->fetchAll();
$visitSeries = array_map(fn($v) => [strtotime($v['visit_date']) * 1000, (int)$v['total']], $visits);

// Population view: only patients who consented to anonymous statistics, aggregated, no names
$cohort = (int)q("SELECT COUNT(DISTINCT user_id) FROM consents WHERE purpose_code = 'research' AND withdrawn_at IS NULL")->fetchColumn();
$pop = q("SELECT mt.code, mt.name_th, mt.unit, mt.normal_min, mt.normal_max, ROUND(AVG(v.value), 1) avg_v,
                 ROUND(100 * AVG(v.value BETWEEN mt.normal_min AND mt.normal_max)) pct_normal
            FROM health_record_values v
            JOIN health_records r ON r.id = v.record_id AND r.recorded_at >= NOW() - INTERVAL 30 DAY
            JOIN metric_types mt ON mt.id = v.metric_type_id AND mt.normal_min IS NOT NULL
            JOIN consents c ON c.user_id = r.patient_id AND c.purpose_code = 'research' AND c.withdrawn_at IS NULL
           GROUP BY mt.id ORDER BY mt.sort_order")->fetchAll();
$riskDist = q("SELECT rm.name_th, SUM(ra.risk_level = 'high') high, COUNT(*) total FROM risk_assessments ra
                JOIN risk_models rm ON rm.id = ra.model_id
                JOIN consents c ON c.user_id = ra.patient_id AND c.purpose_code = 'research' AND c.withdrawn_at IS NULL
               WHERE ra.assessed_at = (SELECT MAX(assessed_at) FROM risk_assessments x WHERE x.patient_id = ra.patient_id AND x.model_id = ra.model_id)
               GROUP BY rm.id")->fetchAll();

layout_start('ภาพรวมระบบ', 'admin/home.php', ['charts' => true]);
?>
<div class="kpis">
  <div class="kpi"><span>บัญชีที่ใช้งานอยู่</span><b class="reading-value"><?= (int)$k['users'] ?></b>
    <small class="muted"><?= e(implode(' · ', array_map(fn($r) => $r['name_th'] . ' ' . $r['n'], $byRole))) ?></small></div>
  <div class="kpi"><span>เข้าใช้ใน 7 วัน</span><b class="reading-value"><?= (int)$k['active7'] ?></b></div>
  <div class="kpi"><span>บันทึกค่าสุขภาพ 30 วัน</span><b class="reading-value"><?= number_format((int)$k['records30']) ?></b></div>
  <div class="kpi"><span>คำขอ PDPA รอดำเนินการ</span><b class="reading-value" <?= $k['pending'] ? 'style="color:var(--risk)"' : '' ?>><?= (int)$k['pending'] ?></b>
    <?php if ($k['pending']): ?><a href="<?= url('admin/requests.php') ?>"><small>ดำเนินการ</small></a><?php endif; ?></div>
</div>

<section class="panel">
  <div class="panel-head"><h2>จำนวนการเข้าชมรายวัน (30 วัน)</h2><span class="muted">รวม <?= number_format(array_sum(array_column($visits, 'total'))) ?> ครั้ง</span></div>
  <div id="visits" class="chart-sm" role="img" aria-label="กราฟจำนวนการเข้าชมรายวัน"></div>
  <script>document.addEventListener('DOMContentLoaded', () => trendChart('visits', {name: 'การเข้าชม', unit: 'ครั้ง', min: null, max: null, data: <?= json_encode($visitSeries) ?>}));</script>
</section>

<section class="panel">
  <div class="panel-head">
    <h2>สุขภาพภาพรวมของประชากรในระบบ (30 วัน)</h2>
    <span class="muted">จากผู้ใช้ <?= $cohort ?> คนที่ยินยอมให้ใช้ข้อมูลแบบไม่ระบุตัวตน</span>
  </div>
  <?php if ($cohort < 3): ?>
    <p class="muted">ต้องมีผู้ยินยอมอย่างน้อย 3 คนจึงจะแสดงสถิติ เพื่อไม่ให้ย้อนกลับไประบุตัวบุคคลได้</p>
  <?php else: ?>
  <div class="grid-2">
    <div class="table-wrap"><table>
      <thead><tr><th>ค่าสุขภาพ</th><th class="num">ค่าเฉลี่ย</th><th class="num">อยู่ในเกณฑ์</th></tr></thead>
      <tbody><?php foreach ($pop as $p): ?>
        <tr><td><?= e($p['name_th']) ?></td><td class="num"><?= fmt_num((float)$p['avg_v']) ?> <small class="muted"><?= e($p['unit']) ?></small></td><td class="num"><?= (int)$p['pct_normal'] ?>%</td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <div class="stack">
      <?php foreach ($riskDist as $r): $pct = $r['total'] ? round($r['high'] / $r['total'] * 100) : 0; ?>
        <div class="risk-card"><h3><?= e($r['name_th']) ?></h3>
          <p style="margin:0"><b class="reading-value"><?= $pct ?>%</b> <span class="muted">มีผลประเมินล่าสุดเป็นความเสี่ยงสูง (<?= (int)$r['high'] ?> จาก <?= (int)$r['total'] ?> คน)</span></p></div>
      <?php endforeach; ?>
      <?php if (!$riskDist): ?><p class="muted">ยังไม่มีผลประเมินในกลุ่มนี้</p><?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</section>
<?php layout_end();
