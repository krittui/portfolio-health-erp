<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_role('doctor', 'admin');
$pid = (int)($_GET['id'] ?? 0);
$p = patient_or_404($pid);
if (!can_view_patient($u, $pid)) {
    flash('error', 'คุณไม่มีสิทธิ์ดูข้อมูลผู้ป่วยรายนี้ หรือผู้ป่วยถอนความยินยอมแล้ว');
    redirect('doctor/patients.php');
}
$TABS = ['overview' => 'ภาพรวม', 'labs' => 'ผลแล็บ', 'meds' => 'ยา', 'appts' => 'นัดหมาย', 'goals' => 'เป้าหมาย', 'advice' => 'คำแนะนำ'];
$tab = isset($TABS[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'overview';
$isDoctor = $u['role'] === 'doctor';
$back = 'doctor/patient.php?id=' . $pid . '&tab=' . $tab;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isDoctor) {
    csrf_check();
    $a = $_POST['action'] ?? '';
    $org = q('SELECT organization_id FROM users WHERE id = ?', [$u['id']])->fetchColumn() ?: null;
    if ($a === 'ack') {
        q("UPDATE alerts SET status = 'acknowledged', acknowledged_at = NOW() WHERE patient_id = ? AND doctor_id = ? AND status = 'open'", [$pid, $u['id']]);
        flash('ok', 'รับทราบการแจ้งเตือนของผู้ป่วยรายนี้แล้ว');
    }
    if ($a === 'order_lab') {
        q("INSERT INTO lab_orders (patient_id, doctor_id, organization_id, ordered_at, note) VALUES (?,?,?,NOW(),?)",
          [$pid, $u['id'], $org, mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255) ?: null]);
        flash('ok', 'สั่งตรวจแล้ว บันทึกผลได้เมื่อได้รับผล');
    }
    if ($a === 'result_lab') {
        $oid = (int)($_POST['order_id'] ?? 0);
        if (q("SELECT 1 FROM lab_orders WHERE id = ? AND patient_id = ? AND status = 'ordered'", [$oid, $pid])->fetchColumn()) {
            $n = 0;
            foreach ((array)($_POST['v'] ?? []) as $tid => $val) {
                if ($val === '' || !is_numeric($val)) continue;
                q('INSERT INTO lab_results (order_id, lab_test_id, value) VALUES (?,?,?)', [$oid, (int)$tid, $val]); $n++;
            }
            if ($n) { q("UPDATE lab_orders SET status = 'resulted', collected_at = NOW() WHERE id = ?", [$oid]); flash('ok', "บันทึกผลแล็บ $n รายการแล้ว"); }
            else flash('error', 'กรอกผลอย่างน้อย 1 รายการ');
        }
    }
    if ($a === 'prescribe') {
        $med = (int)($_POST['medication_id'] ?? 0); $tpd = max(1, min(6, (int)($_POST['times_per_day'] ?? 1)));
        $dose = trim((string)($_POST['dose'] ?? ''));
        if (!q('SELECT 1 FROM medications WHERE id = ? AND is_active = 1', [$med])->fetchColumn() || $dose === '') flash('error', 'เลือกยาและระบุขนาดยา');
        else {
            q('INSERT INTO prescriptions (patient_id, doctor_id, medication_id, dose, times_per_day, instructions, start_date) VALUES (?,?,?,?,?,?,CURDATE())',
              [$pid, $u['id'], $med, mb_substr($dose, 0, 60), $tpd, mb_substr(trim((string)($_POST['instructions'] ?? '')), 0, 255) ?: null]);
            flash('ok', 'สั่งยาแล้ว ผู้ป่วยจะเห็นในหน้า “ยาของฉัน”');
        }
    }
    if ($a === 'stop_rx') {
        q("UPDATE prescriptions SET status = 'stopped', end_date = CURDATE() WHERE id = ? AND patient_id = ?", [(int)$_POST['rx'], $pid]);
        flash('ok', 'หยุดยาแล้ว');
    }
    if ($a === 'schedule') {
        $at = strtotime(($_POST['date'] ?? '') . ' ' . ($_POST['time'] ?? ''));
        $channel = in_array($_POST['channel'] ?? '', array_keys(CHANNEL_TH), true) ? $_POST['channel'] : 'clinic';
        if (!$at || $at < time()) flash('error', 'เลือกวันและเวลาในอนาคต');
        else {
            q("INSERT INTO appointments (patient_id, doctor_id, organization_id, starts_at, channel, reason, status, created_by) VALUES (?,?,?,?,?,?, 'confirmed', ?)",
              [$pid, $u['id'], $org, date('Y-m-d H:i:s', $at), $channel, mb_substr(trim((string)($_POST['reason'] ?? 'ติดตามอาการ')), 0, 255) ?: 'ติดตามอาการ', $u['id']]);
            flash('ok', 'สร้างนัดหมายแล้ว');
        }
    }
    if ($a === 'goal') {
        $m = chart_metrics()[$_POST['metric'] ?? ''] ?? null;
        if ($m && is_numeric($_POST['target'] ?? '')) {
            q("UPDATE health_goals SET status = 'dropped', end_date = CURDATE() WHERE patient_id = ? AND metric_type_id = ? AND status = 'active'", [$pid, $m['id']]);
            q('INSERT INTO health_goals (patient_id, metric_type_id, direction, target_value, start_date, set_by) VALUES (?,?,?,?,CURDATE(),?)',
              [$pid, $m['id'], ($_POST['direction'] ?? '') === 'at_most' ? 'at_most' : 'at_least', $_POST['target'], $u['id']]);
            flash('ok', 'ตั้งเป้าหมายให้ผู้ป่วยแล้ว');
        }
    }
    if ($a === 'advise') {
        $body = trim((string)($_POST['body'] ?? ''));
        $topic = isset(ADVICE_TOPIC_TH[$_POST['topic'] ?? '']) ? $_POST['topic'] : 'general';
        if ($body === '') flash('error', 'เขียนคำแนะนำก่อนบันทึก');
        else {
            q('INSERT INTO care_notes (patient_id, doctor_id, topic, body) VALUES (?,?,?,?)', [$pid, $u['id'], $topic, mb_substr($body, 0, 2000)]);
            flash('ok', 'บันทึกคำแนะนำแล้ว ผู้ป่วยจะเห็นในหน้า “คำแนะนำจากแพทย์”');
        }
    }
    audit('doctor_' . $a, 'patient', $pid);
    redirect($back);
}

// PDPA: every view of a patient's health data by someone else is logged and shown to the patient
audit('view_patient', 'patient', $pid, $tab);
$alerts = q("SELECT * FROM alerts WHERE patient_id = ? AND status = 'open'" . ($isDoctor ? ' AND doctor_id = ' . (int)$u['id'] : ''), [$pid])->fetchAll();
$adh = adherence($pid);
$risks = latest_risks($pid);

layout_start($p['first_name'] . ' ' . $p['last_name'], 'doctor/patients.php', [
    'charts' => $tab === 'overview',
    'crumb' => '<a href="' . url('doctor/patients.php') . '">' . ($isDoctor ? 'ผู้ป่วยในความดูแล' : 'ผู้ป่วยทั้งหมด') . '</a>',
    'action' => $isDoctor ? '<a class="btn btn-quiet" href="' . url('doctor/patient.php?id=' . $pid . '&tab=advice') . '">เขียนคำแนะนำ</a>' : '',
]);
?>
<?php if ($alerts): ?>
  <div class="result result-high">
    <h2>การแจ้งเตือนที่ยังไม่ได้ดู (<?= count($alerts) ?>)</h2>
    <ul style="margin:.25rem 0 1rem"><?php foreach ($alerts as $al): ?><li><?= e($al['message']) ?> · <small><?= thai_date($al['created_at'], true) ?></small></li><?php endforeach; ?></ul>
    <?php if ($isDoctor): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="ack"><button class="btn btn-quiet btn-sm" type="submit">รับทราบทั้งหมด</button></form><?php endif; ?>
  </div>
<?php endif; ?>

<section class="panel">
  <div class="facts">
    <div><span>อายุ / เพศ</span><b><?= age_from($p['birth_date']) ?? '—' ?> ปี · <?= ['male' => 'ชาย', 'female' => 'หญิง', 'other' => 'ไม่ระบุ'][$p['gender']] ?? '—' ?></b></div>
    <?php foreach (['diabetes' => 'ความเสี่ยงเบาหวาน', 'cardio' => 'ความเสี่ยงโรคหัวใจ'] as $c => $l): $rk = $risks[$c] ?? null; ?>
      <div><span><?= $l ?></span><b><?= $rk ? '<span class="tag tag-' . $rk['risk_level'] . '-risk">' . ($rk['risk_level'] === 'high' ? 'สูง' : 'ต่ำ') . '</span>' : 'ยังไม่ประเมิน' ?></b></div>
    <?php endforeach; ?>
    <div><span>กินยาตามสั่ง (30 วัน)</span><b><?= $adh === null ? 'ไม่มียา' : $adh . '%' ?></b></div>
    <div><span>ชื่อผู้ใช้</span><b><?= e($p['username']) ?></b></div>
  </div>
  <p class="muted" style="margin:.75rem 0 0"><small>การเปิดดูหน้านี้ถูกบันทึกไว้ และผู้ป่วยเห็นได้ในหน้าความเป็นส่วนตัวของตน</small></p>
</section>

<nav class="tabs" aria-label="ส่วนข้อมูลผู้ป่วย">
  <?php foreach ($TABS as $k => $l): ?><a href="?id=<?= $pid ?>&tab=<?= $k ?>"<?= $k === $tab ? ' aria-current="page"' : '' ?>><?= $l ?></a><?php endforeach; ?>
</nav>

<?php if ($tab === 'overview'):
    $latest = latest_values($pid);
    $assess = q('SELECT ra.*, rm.name_th FROM risk_assessments ra JOIN risk_models rm ON rm.id = ra.model_id WHERE ra.patient_id = ? ORDER BY ra.assessed_at DESC LIMIT 8', [$pid])->fetchAll();
    $charts = [];
    foreach (chart_metrics() as $c => $m) $charts[$c] = ['name' => $m['name_th'], 'unit' => $m['unit'], 'min' => (float)$m['normal_min'], 'max' => (float)$m['normal_max'], 'data' => metric_series($pid, $c, 90)];
?>
<section class="vitals">
  <?php foreach (chart_metrics() as $c => $m): $v = $latest[$c]['value'] ?? null; $st = metric_status($m, $v); ?>
    <div class="vital" data-status="<?= $st ?>">
      <span class="vital-name"><?= e($m['name_th']) ?><small><?= isset($latest[$c]) ? thai_date($latest[$c]['at']) : 'ไม่มีข้อมูล' ?></small></span>
      <span><span class="reading-value"><?= fmt_num($v) ?></span><span class="reading-unit"><?= e($m['unit']) ?></span></span>
      <?= sparkline(metric_series($pid, $c, 30), $m) ?>
      <span class="tag tag-<?= $st ?>"><?= STATUS_TH[$st] ?></span>
    </div>
  <?php endforeach; ?>
</section>
<section class="panel">
  <h2>แนวโน้ม 90 วัน</h2>
  <div class="grid-2">
    <?php foreach ($charts as $c => $cfg): ?><div><h3><?= e($cfg['name']) ?></h3><div id="ch-<?= $c ?>" class="chart-sm" role="img" aria-label="กราฟ<?= e($cfg['name']) ?>"></div></div><?php endforeach; ?>
  </div>
  <script>document.addEventListener('DOMContentLoaded', () => { for (const [c, cfg] of Object.entries(<?= json_encode($charts, JSON_UNESCAPED_UNICODE) ?>)) trendChart('ch-' + c, cfg); });</script>
</section>
<section class="panel">
  <h2>ผลประเมินความเสี่ยง</h2>
  <?php if (!$assess): ?><p class="muted">ผู้ป่วยยังไม่เคยประเมิน</p><?php else: ?>
  <div class="table-wrap"><table><thead><tr><th>วันที่</th><th>แบบประเมิน</th><th>ผล</th><th class="num">Y</th></tr></thead>
    <tbody><?php foreach ($assess as $a): ?><tr><td class="nowrap"><?= thai_date($a['assessed_at']) ?></td><td><?= e($a['name_th']) ?></td>
      <td><span class="tag tag-<?= $a['risk_level'] ?>-risk"><?= $a['risk_level'] === 'high' ? 'สูง' : 'ต่ำ' ?></span></td><td class="num"><?= number_format((float)$a['y_value'], 3) ?></td></tr><?php endforeach; ?></tbody>
  </table></div><?php endif; ?>
</section>

<?php elseif ($tab === 'labs'):
    $orders = lab_history($pid, 20);
    $tests = q('SELECT * FROM lab_tests WHERE is_active = 1 ORDER BY id')->fetchAll();
    $done = array_values(array_filter($orders, fn($o) => $o['status'] === 'resulted'));
?>
<?php foreach (array_filter($orders, fn($o) => $o['status'] === 'ordered') as $o): ?>
<section class="panel">
  <h2>บันทึกผลตรวจ (สั่งเมื่อ <?= thai_date($o['ordered_at']) ?>)</h2>
  <?php if ($o['note']): ?><p class="muted"><?= e($o['note']) ?></p><?php endif; ?>
  <?php if ($isDoctor): ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="result_lab"><input type="hidden" name="order_id" value="<?= $o['id'] ?>">
    <div class="form-grid"><?php foreach ($tests as $t): ?>
      <div class="field"><label for="v<?= $t['id'] ?>"><?= e($t['name_th']) ?></label>
        <div class="input-unit"><input id="v<?= $t['id'] ?>" name="v[<?= $t['id'] ?>]" type="number" step="any"><span><?= e($t['unit']) ?></span></div></div>
    <?php endforeach; ?></div>
    <div class="form-actions"><button class="btn" type="submit">บันทึกผล</button></div>
  </form>
  <?php else: ?><p class="muted">รอแพทย์บันทึกผล</p><?php endif; ?>
</section>
<?php endforeach; ?>
<section class="panel">
  <div class="panel-head"><h2>ผลตรวจย้อนหลัง</h2>
    <?php if ($isDoctor): ?><form method="post" class="toolbar" style="margin:0"><?= csrf_field() ?><input type="hidden" name="action" value="order_lab">
      <input name="note" type="text" placeholder="หมายเหตุ เช่น งดอาหาร 8 ชม." aria-label="หมายเหตุคำสั่งตรวจ" style="width:260px">
      <button class="btn btn-sm" type="submit">สั่งตรวจเลือด</button></form><?php endif; ?></div>
  <?php if (!$done): ?><p class="muted">ยังไม่มีผลตรวจ</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>รายการ</th><th>ค่าปกติ</th><?php foreach (array_reverse($done) as $o): ?><th class="num"><?= thai_date($o['collected_at']) ?></th><?php endforeach; ?></tr></thead>
    <tbody><?php foreach ($tests as $t): ?><tr><td><?= e($t['name_th']) ?> <small class="muted"><?= e($t['unit']) ?></small></td>
      <td class="nowrap"><?= (float)$t['normal_min'] > 0 ? fmt_num((float)$t['normal_min']) . '–' : '≤ ' ?><?= fmt_num((float)$t['normal_max']) ?></td>
      <?php foreach (array_reverse($done) as $o): $it = $o['items'][$t['code']] ?? null; ?>
        <td class="num"<?= $it && $it['flag'] !== 'normal' ? ' style="color:var(--watch);font-weight:600"' : '' ?>><?= $it ? fmt_num((float)$it['value']) : '—' ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
  </table></div><?php endif; ?>
</section>

<?php elseif ($tab === 'meds'):
    $rxs = q("SELECT p.*, m.name, m.strength, m.purpose_th, CONCAT(d.first_name, ' ', d.last_name) doctor,
                     (SELECT COUNT(*) FROM medication_intakes i WHERE i.prescription_id = p.id AND i.taken_on >= CURDATE() - INTERVAL 13 DAY) days_taken
                FROM prescriptions p JOIN medications m ON m.id = p.medication_id LEFT JOIN users d ON d.id = p.doctor_id
               WHERE p.patient_id = ? ORDER BY p.status, p.start_date DESC", [$pid])->fetchAll();
    $catalog = q('SELECT * FROM medications WHERE is_active = 1 ORDER BY name')->fetchAll();
?>
<div class="grid-side">
<section class="panel">
  <h2>รายการยา</h2>
  <?php if (!$rxs): ?><p class="muted">ยังไม่มียา</p><?php else: ?>
  <div class="table-wrap"><table><thead><tr><th>ยา</th><th>วิธีใช้</th><th class="num">กินใน 14 วัน</th><th>สถานะ</th><th></th></tr></thead>
    <tbody><?php foreach ($rxs as $r): ?><tr>
      <td><strong><?= e($r['name'] . ' ' . $r['strength']) ?></strong><br><small class="muted">เริ่ม <?= thai_date($r['start_date']) ?> · <?= e($r['doctor'] ?? '') ?></small></td>
      <td><?= e($r['dose']) ?> × <?= (int)$r['times_per_day'] ?>/วัน<br><small class="muted"><?= e($r['instructions'] ?? '') ?></small></td>
      <td class="num"><?= $r['status'] === 'active' ? (int)$r['days_taken'] . '/14' : '—' ?></td>
      <td><span class="tag tag-<?= $r['status'] === 'active' ? 'normal' : 'none' ?>"><?= $r['status'] === 'active' ? 'ใช้อยู่' : 'หยุดแล้ว' ?></span></td>
      <td><?php if ($isDoctor && $r['status'] === 'active'): ?><form method="post" data-confirm="หยุดยา <?= e($r['name']) ?> หรือไม่"><?= csrf_field() ?>
        <input type="hidden" name="action" value="stop_rx"><input type="hidden" name="rx" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-danger" type="submit">หยุดยา</button></form><?php endif; ?></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php if ($isDoctor): ?>
<section class="panel">
  <h2>สั่งยา</h2>
  <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="prescribe">
    <div class="field"><label for="med">ยา</label><select id="med" name="medication_id">
      <?php foreach ($catalog as $m): ?><option value="<?= $m['id'] ?>"><?= e($m['name'] . ' ' . $m['strength'] . ' — ' . $m['purpose_th']) ?></option><?php endforeach; ?></select></div>
    <div class="form-grid form-grid-tight">
      <div class="field"><label for="dose">ขนาด</label><input id="dose" name="dose" type="text" value="1 เม็ด" required></div>
      <div class="field"><label for="tpd">ครั้งต่อวัน</label><input id="tpd" name="times_per_day" type="number" min="1" max="6" value="1"></div>
    </div>
    <div class="field"><label for="ins">วิธีใช้</label><input id="ins" name="instructions" type="text" placeholder="เช่น หลังอาหารเช้า"></div>
    <button class="btn" type="submit">สั่งยา</button></form>
</section>
<?php endif; ?>
</div>

<?php elseif ($tab === 'appts'): $appts = array_reverse(appointments_for('patient_id', $pid)); ?>
<div class="grid-side">
<section class="panel">
  <h2>นัดหมายทั้งหมด</h2>
  <?php if (!$appts): ?><p class="muted">ยังไม่มีนัดหมาย</p><?php else: ?>
  <div class="table-wrap"><table><thead><tr><th>วันเวลา</th><th>เรื่อง</th><th>แพทย์</th><th>สถานะ</th></tr></thead>
    <tbody><?php foreach ($appts as $a): ?><tr><td class="nowrap"><?= thai_date($a['starts_at'], true) ?></td><td><?= e($a['reason']) ?><?php if ($a['doctor_note']): ?><br><small class="muted"><?= e($a['doctor_note']) ?></small><?php endif; ?></td>
      <td><?= e($a['doctor']) ?></td><td><span class="tag tag-<?= APPT_TAG[$a['status']] ?>"><?= APPT_STATUS[$a['status']] ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php if ($isDoctor): ?>
<section class="panel">
  <h2>นัดผู้ป่วย</h2>
  <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="schedule">
    <div class="form-grid form-grid-tight">
      <div class="field"><label for="d">วันที่</label><input id="d" name="date" type="date" required min="<?= date('Y-m-d') ?>"></div>
      <div class="field"><label for="t">เวลา</label><input id="t" name="time" type="time" value="10:00" required></div>
    </div>
    <div class="field"><label for="ch">ช่องทาง</label><select id="ch" name="channel"><?php foreach (CHANNEL_TH as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="rs">เรื่อง</label><input id="rs" name="reason" type="text" value="ติดตามอาการ"></div>
    <button class="btn" type="submit">สร้างนัดหมาย</button></form>
</section>
<?php endif; ?>
</div>

<?php elseif ($tab === 'goals'):
    $goals = q("SELECT g.*, mt.name_th, mt.unit FROM health_goals g JOIN metric_types mt ON mt.id = g.metric_type_id
                 WHERE g.patient_id = ? ORDER BY g.status = 'active' DESC, g.start_date DESC", [$pid])->fetchAll(); ?>
<div class="grid-side">
<section class="panel">
  <h2>เป้าหมายของผู้ป่วย</h2>
  <?php if (!$goals): ?><p class="muted">ยังไม่มีเป้าหมาย</p><?php endif; ?>
  <div class="stack"><?php foreach ($goals as $g): $pr = goal_progress($g, $pid); ?>
    <div class="goal"><div class="goal-head"><strong><?= e($g['name_th']) ?> <?= GOAL_DIR_TH[$g['direction']] ?> <?= fmt_num((float)$g['target_value']) ?> <?= e($g['unit']) ?></strong>
      <?= $g['status'] !== 'active' ? '<span class="tag tag-none">' . ($g['status'] === 'achieved' ? 'บรรลุแล้ว' : 'ยกเลิก') . '</span>' : ($pr['met'] ? '<span class="tag tag-normal">ทำได้</span>' : '<span class="tag tag-low">ยังไม่ถึง</span>') ?></div>
      <?php if ($g['status'] === 'active'): ?><div class="bar"><span style="width:<?= $pr['pct'] ?>%"></span></div>
      <small class="muted">ค่าเฉลี่ย 7 วัน <?= $pr['avg'] === null ? '—' : fmt_num($pr['avg']) ?> <?= e($g['unit']) ?></small><?php endif; ?></div>
  <?php endforeach; ?></div>
</section>
<?php if ($isDoctor): ?>
<section class="panel">
  <h2>ตั้งเป้าหมายให้ผู้ป่วย</h2>
  <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="goal">
    <div class="field"><label for="gm">ค่าสุขภาพ</label><select id="gm" name="metric"><?php foreach (chart_metrics() as $c => $m): ?><option value="<?= $c ?>"><?= e($m['name_th']) ?></option><?php endforeach; ?></select></div>
    <div class="form-grid form-grid-tight">
      <div class="field"><label for="gd">เงื่อนไข</label><select id="gd" name="direction"><?php foreach (GOAL_DIR_TH as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="gt">ค่าเป้าหมาย</label><input id="gt" name="target" type="number" step="any" required></div>
    </div>
    <button class="btn" type="submit">ตั้งเป้าหมาย</button></form>
</section>
<?php endif; ?>
</div>
<?php elseif ($tab === 'advice'):
    $advice = q("SELECT n.*, CONCAT(d.first_name, ' ', d.last_name) doctor FROM care_notes n JOIN users d ON d.id = n.doctor_id
                  WHERE n.patient_id = ? ORDER BY n.created_at DESC", [$pid])->fetchAll(); ?>
<div class="grid-side">
<section class="panel">
  <h2>คำแนะนำที่ให้ไว้</h2>
  <?php if (!$advice): ?><p class="muted">ยังไม่มีคำแนะนำ</p><?php else: ?>
  <ul class="notes"><?php foreach ($advice as $n): ?>
    <li class="<?= $n['acknowledged_at'] ? '' : 'unread' ?>"><span class="tag tag-none"><?= ADVICE_TOPIC_TH[$n['topic']] ?></span> <?= nl2br(e($n['body'])) ?><br>
      <small class="muted"><?= e($n['doctor']) ?> · <?= thai_date($n['created_at'], true) ?> ·
        <?= $n['acknowledged_at'] ? 'ผู้ป่วยรับทราบ ' . thai_date($n['acknowledged_at'], true) : 'ผู้ป่วยยังไม่รับทราบ' ?></small></li>
  <?php endforeach; ?></ul><?php endif; ?>
</section>
<?php if ($isDoctor): ?>
<section class="panel">
  <h2>เขียนคำแนะนำ</h2>
  <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="advise">
    <div class="field"><label for="at">หัวข้อ</label><select id="at" name="topic"><?php foreach (ADVICE_TOPIC_TH as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="ab">คำแนะนำ</label><textarea id="ab" name="body" rows="5" maxlength="2000" required></textarea></div>
    <p class="muted"><small>ผู้ป่วยอ่านและกดรับทราบได้ แต่ตอบกลับไม่ได้ ถ้าต้องคุยกัน ให้สร้างนัดหมายในแท็บนัดหมาย</small></p>
    <button class="btn" type="submit">บันทึกคำแนะนำ</button></form>
</section>
<?php endif; ?>
</div>
<?php endif; ?>
<?php layout_end();
