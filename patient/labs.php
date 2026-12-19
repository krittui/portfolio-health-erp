<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_role('patient', 'doctor', 'admin');
// Patients see their own; doctors/admin reuse this page with ?id= (subject to can_view_patient)
$pid = $u['role'] === 'patient' ? $u['id'] : (int)($_GET['id'] ?? 0);
if (!can_view_patient($u, $pid)) { flash('error', 'คุณไม่มีสิทธิ์ดูผลตรวจของผู้ป่วยรายนี้'); redirect(HOME_BY_ROLE[$u['role']]); }

$orders = lab_history($pid);
$done = array_values(array_filter($orders, fn($o) => $o['status'] === 'resulted'));
$pending = array_filter($orders, fn($o) => $o['status'] === 'ordered');
$tests = q('SELECT * FROM lab_tests WHERE is_active = 1 ORDER BY id')->fetchAll();

layout_start('ผลตรวจทางห้องแล็บ', 'patient/labs.php');
?>
<?php foreach ($pending as $o): ?>
  <div class="flash flash-info">มีคำสั่งตรวจเลือดรอผล สั่งเมื่อ <?= thai_date($o['ordered_at']) ?> โดย <?= e($o['doctor'] ?? '—') ?><?= $o['note'] ? ' · ' . e($o['note']) : '' ?></div>
<?php endforeach; ?>

<?php if (!$done): ?>
  <div class="panel empty"><p>ยังไม่มีผลตรวจ เมื่อแพทย์บันทึกผลตรวจเลือด จะแสดงที่นี่พร้อมเทียบกับค่าปกติ</p></div>
<?php else: $latest = $done[0]; $prev = $done[1] ?? null; ?>
<section class="panel">
  <div class="panel-head"><h2>ผลล่าสุด <?= thai_date($latest['collected_at']) ?></h2>
    <span class="muted"><?= e($latest['org'] ?? '') ?> · สั่งตรวจโดย <?= e($latest['doctor'] ?? '—') ?></span></div>
  <div class="table-wrap"><table>
    <thead><tr><th>รายการ</th><th class="num">ผล</th><th>ค่าปกติ</th><th>สถานะ</th><th class="num">ครั้งก่อน</th><th class="num">เปลี่ยนแปลง</th></tr></thead>
    <tbody><?php foreach ($tests as $t): $it = $latest['items'][$t['code']] ?? null; if (!$it) continue;
        $pv = $prev['items'][$t['code']]['value'] ?? null; $diff = $pv !== null ? (float)$it['value'] - (float)$pv : null; ?>
      <tr>
        <td><?= e($t['name_th']) ?></td>
        <td class="num"><b><?= fmt_num((float)$it['value']) ?></b> <small class="muted"><?= e($t['unit']) ?></small></td>
        <td class="nowrap"><?= $t['normal_min'] !== null && (float)$t['normal_min'] > 0 ? fmt_num((float)$t['normal_min']) . '–' : 'ไม่เกิน ' ?><?= fmt_num((float)$t['normal_max']) ?></td>
        <td><span class="tag tag-<?= $it['flag'] ?>"><?= STATUS_TH[$it['flag']] ?></span></td>
        <td class="num"><?= $pv !== null ? fmt_num((float)$pv) : '—' ?></td>
        <td class="num"><?= $diff === null ? '—' : ($diff > 0 ? '▲ ' : ($diff < 0 ? '▼ ' : '')) . fmt_num(abs($diff)) ?></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
</section>

<section class="panel">
  <h2>ประวัติผลตรวจ</h2>
  <div class="table-wrap"><table>
    <thead><tr><th>รายการ</th><?php foreach (array_reverse($done) as $o): ?><th class="num"><?= thai_date($o['collected_at']) ?></th><?php endforeach; ?></tr></thead>
    <tbody><?php foreach ($tests as $t): ?>
      <tr><td><?= e($t['name_th']) ?></td>
        <?php foreach (array_reverse($done) as $o): $it = $o['items'][$t['code']] ?? null; ?>
          <td class="num"<?= $it && $it['flag'] !== 'normal' ? ' style="color:var(--watch);font-weight:600"' : '' ?>><?= $it ? fmt_num((float)$it['value']) : '—' ?></td>
        <?php endforeach; ?></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <p class="muted" style="margin-top:.75rem"><small>ตัวเลขสีส้มคือค่าที่อยู่นอกช่วงปกติ ควรปรึกษาแพทย์เพื่อแปลผลร่วมกับอาการ</small></p>
</section>
<?php endif; ?>
<?php layout_end();
