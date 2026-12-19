<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_role('doctor', 'admin');
$search = trim((string)($_GET['q'] ?? ''));
$risk = in_array($_GET['risk'] ?? '', ['high', 'low', 'none'], true) ? $_GET['risk'] : 'all';

$sql = "SELECT u.id, u.username, u.first_name, u.last_name, u.gender, u.birth_date,
               EXISTS(SELECT 1 FROM consents c WHERE c.user_id = u.id AND c.purpose_code = 'share_doctor' AND c.withdrawn_at IS NULL) AS shares,
               (SELECT MAX(recorded_at) FROM health_records r WHERE r.patient_id = u.id) AS last_record,
               (SELECT COUNT(*) FROM alerts a WHERE a.patient_id = u.id AND a.status = 'open'" . ($u['role'] === 'doctor' ? ' AND a.doctor_id = :me2' : '') . ") AS open_alerts
          FROM users u JOIN roles ro ON ro.id = u.role_id
         WHERE ro.code = 'patient' AND u.is_active = 1";
$params = [];
if ($u['role'] === 'doctor') {
    $sql .= ' AND u.id IN (SELECT patient_id FROM care_assignments WHERE doctor_id = :me AND ended_at IS NULL)';
    $params['me'] = $params['me2'] = $u['id'];
}
if ($search !== '') {
    $sql .= " AND (CONCAT(u.first_name, ' ', u.last_name) LIKE :s OR u.username LIKE :s2 OR u.email LIKE :s3)";
    $params['s'] = $params['s2'] = $params['s3'] = "%$search%";
}
$rows = q($sql . ' ORDER BY open_alerts DESC, u.first_name', $params)->fetchAll();

$list = $scored = [];
foreach ($rows as $r) {
    $r['risks'] = $r['shares'] || $u['role'] === 'admin' ? latest_risks((int)$r['id']) : [];
    $r['latest'] = $r['shares'] || $u['role'] === 'admin' ? latest_values((int)$r['id']) : [];
    $levels = array_column($r['risks'], 'risk_level');
    $r['overall'] = in_array('high', $levels, true) ? 'high' : ($levels ? 'low' : 'none');
    $scored[] = $r;
    if ($risk === 'all' || $risk === $r['overall']) $list[] = $r;
}
$all = count($rows);
$highCount = count(array_filter($scored, fn($r) => $r['overall'] === 'high'));
$stale = count(array_filter($rows, fn($r) => !$r['last_record'] || strtotime($r['last_record']) < strtotime('-7 days')));
$alertsOpen = array_sum(array_column($rows, 'open_alerts'));

layout_start($u['role'] === 'admin' ? 'ผู้ป่วยทั้งหมด' : 'ผู้ป่วยในความดูแล', 'doctor/patients.php');
?>
<div class="kpis">
  <div class="kpi"><span>ผู้ป่วย</span><b class="reading-value"><?= $all ?></b></div>
  <div class="kpi"><span>ความเสี่ยงสูง</span><b class="reading-value" style="color:var(--risk)"><?= $highCount ?></b></div>
  <div class="kpi"><span>การแจ้งเตือนที่ยังไม่ได้ดู</span><b class="reading-value"><?= $alertsOpen ?></b></div>
  <div class="kpi"><span>ไม่ได้บันทึกเกิน 7 วัน</span><b class="reading-value"><?= $stale ?></b></div>
</div>

<form class="toolbar" method="get" role="search">
  <div class="field"><label for="q">ค้นหาผู้ป่วย</label>
    <input id="q" name="q" type="search" placeholder="ชื่อ นามสกุล ชื่อผู้ใช้ หรืออีเมล" value="<?= e($search) ?>"></div>
  <input type="hidden" name="risk" value="<?= e($risk) ?>">
  <button class="btn" type="submit">ค้นหา</button>
  <div class="segmented" aria-label="กรองตามความเสี่ยง" style="margin-left:auto">
    <?php foreach (['all' => 'ทั้งหมด', 'high' => 'เสี่ยงสูง', 'low' => 'เสี่ยงต่ำ', 'none' => 'ยังไม่ประเมิน'] as $k => $l): ?>
      <a href="?q=<?= urlencode($search) ?>&risk=<?= $k ?>"<?= $k === $risk ? ' aria-current="true"' : '' ?>><?= $l ?></a>
    <?php endforeach; ?>
  </div>
</form>

<?php if (!$list): ?>
  <div class="panel empty"><p><?= $search !== '' ? 'ไม่พบผู้ป่วยที่ตรงกับ “' . e($search) . '”' : 'ไม่มีผู้ป่วยในกลุ่มนี้' ?></p></div>
<?php else: ?>
<div class="table-wrap">
<table>
  <thead><tr><th>ผู้ป่วย</th><th>อายุ</th><th class="num">BMI</th><th class="num">ความดัน</th><th class="num">น้ำตาล</th><th>เบาหวาน</th><th>หัวใจ</th><th>บันทึกล่าสุด</th></tr></thead>
  <tbody>
  <?php foreach ($list as $r): $mt = metric_types(); $l = $r['latest'];
      $cell = function (string $c) use ($l, $mt) {
          if (!isset($l[$c])) return '—';
          $st = metric_status($mt[$c], $l[$c]['value']);
          return '<span' . ($st !== 'normal' ? ' style="color:var(--watch);font-weight:600"' : '') . '>' . fmt_num($l[$c]['value']) . '</span>';
      };
      $rk = fn($c) => isset($r['risks'][$c]) ? '<span class="tag tag-' . $r['risks'][$c]['risk_level'] . '-risk">' . ($r['risks'][$c]['risk_level'] === 'high' ? 'สูง' : 'ต่ำ') . '</span>' : '<span class="muted">—</span>'; ?>
    <tr>
      <td><?php if ($r['shares'] || $u['role'] === 'admin'): ?><a href="<?= url('doctor/patient.php?id=' . $r['id']) ?>"><strong><?= e($r['first_name'] . ' ' . $r['last_name']) ?></strong></a>
        <?php else: ?><strong><?= e($r['first_name'] . ' ' . $r['last_name']) ?></strong><?php endif; ?>
        <?php if ($r['open_alerts']): ?> <span class="tag tag-critical"><?= (int)$r['open_alerts'] ?> แจ้งเตือน</span><?php endif; ?>
        <br><small class="muted"><?= e($r['username']) ?></small></td>
      <td><?= age_from($r['birth_date']) ?? '—' ?></td>
      <?php if (!$r['shares'] && $u['role'] === 'doctor'): ?>
        <td colspan="6" class="muted">ผู้ป่วยยังไม่ยินยอมให้แพทย์ดูข้อมูล</td>
      <?php else: ?>
        <td class="num"><?= $cell('bmi') ?></td>
        <td class="num"><?= isset($l['systolic']) ? $cell('systolic') . '/' . $cell('diastolic') : '—' ?></td>
        <td class="num"><?= $cell('blood_sugar') ?></td>
        <td><?= $rk('diabetes') ?></td><td><?= $rk('cardio') ?></td>
        <td class="nowrap"><?= thai_date($r['last_record']) ?></td>
      <?php endif; ?>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
<?php layout_end();
