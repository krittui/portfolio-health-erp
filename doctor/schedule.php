<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_role('doctor', 'admin');
$isDoctor = $u['role'] === 'doctor';
$VIEWS = ['today' => 'วันนี้', 'week' => '7 วันข้างหน้า', 'requested' => 'รอยืนยัน', 'past' => 'ย้อนหลัง 30 วัน'];
$view = isset($VIEWS[$_GET['view'] ?? '']) ? $_GET['view'] : 'week';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isDoctor) {
    csrf_check();
    $aid = (int)($_POST['appointment_id'] ?? 0);
    $to = $_POST['status'] ?? '';
    $allowed = ['confirmed' => ['requested'], 'cancelled' => ['requested', 'confirmed'], 'completed' => ['confirmed'], 'no_show' => ['confirmed']];
    if (isset($allowed[$to])) {
        $in = implode(',', array_map(fn($s) => "'$s'", $allowed[$to]));
        q("UPDATE appointments SET status = ?, doctor_note = COALESCE(NULLIF(?, ''), doctor_note) WHERE id = ? AND doctor_id = ? AND status IN ($in)",
          [$to, mb_substr(trim((string)($_POST['doctor_note'] ?? '')), 0, 1000), $aid, $u['id']]);
        audit('appointment_' . $to, 'appointment', $aid);
        flash('ok', 'อัปเดตนัดหมายเป็น “' . APPT_STATUS[$to] . '” แล้ว');
    }
    redirect('doctor/schedule.php?view=' . $view);
}

$where = match ($view) {
    'today' => "DATE(a.starts_at) = CURDATE() AND a.status <> 'cancelled'",
    'week' => "a.starts_at >= CURDATE() AND a.starts_at < CURDATE() + INTERVAL 8 DAY AND a.status IN ('requested','confirmed')",
    'requested' => "a.status = 'requested'",
    'past' => "a.starts_at < NOW() AND a.starts_at >= NOW() - INTERVAL 30 DAY",
};
$rows = q("SELECT a.*, CONCAT(p.first_name, ' ', p.last_name) patient, CONCAT(d.first_name, ' ', d.last_name) doctor, o.name org
             FROM appointments a JOIN users p ON p.id = a.patient_id JOIN users d ON d.id = a.doctor_id LEFT JOIN organizations o ON o.id = a.organization_id
            WHERE $where" . ($isDoctor ? ' AND a.doctor_id = ?' : '') . ' ORDER BY a.starts_at' . ($view === 'past' ? ' DESC' : ''),
          $isDoctor ? [$u['id']] : [])->fetchAll();
$byDay = [];
foreach ($rows as $r) $byDay[substr($r['starts_at'], 0, 10)][] = $r;
$stats = q("SELECT SUM(status='completed') done, SUM(status='no_show') noshow, COUNT(*) total FROM appointments
             WHERE starts_at BETWEEN NOW() - INTERVAL 90 DAY AND NOW()" . ($isDoctor ? ' AND doctor_id = ?' : ''), $isDoctor ? [$u['id']] : [])->fetch();

layout_start($isDoctor ? 'ตารางนัดหมาย' : 'นัดหมายทั้งหมด', 'doctor/schedule.php');
?>
<div class="kpis">
  <div class="kpi"><span>ในมุมมองนี้</span><b class="reading-value"><?= count($rows) ?></b></div>
  <div class="kpi"><span>พบแพทย์แล้ว (90 วัน)</span><b class="reading-value"><?= (int)$stats['done'] ?></b></div>
  <div class="kpi"><span>ไม่มาตามนัด (90 วัน)</span><b class="reading-value"><?= (int)$stats['noshow'] ?></b></div>
  <div class="kpi"><span>อัตราการมาตามนัด</span><b class="reading-value"><?= $stats['done'] + $stats['noshow'] ? round($stats['done'] / ($stats['done'] + $stats['noshow']) * 100) : 0 ?>%</b></div>
</div>
<div class="toolbar"><div class="segmented">
  <?php foreach ($VIEWS as $k => $l): ?><a href="?view=<?= $k ?>"<?= $k === $view ? ' aria-current="true"' : '' ?>><?= $l ?></a><?php endforeach; ?>
</div></div>

<?php if (!$byDay): ?><div class="panel empty"><p>ไม่มีนัดหมายในมุมมองนี้</p></div><?php endif; ?>
<?php foreach ($byDay as $day => $list): ?>
<section class="panel">
  <h2><?= thai_date($day) ?><?= $day === date('Y-m-d') ? ' (วันนี้)' : '' ?> <small class="muted"><?= count($list) ?> นัด</small></h2>
  <div class="table-wrap"><table>
    <thead><tr><th>เวลา</th><th>ผู้ป่วย</th><?php if (!$isDoctor): ?><th>แพทย์</th><?php endif; ?><th>เรื่อง</th><th>ช่องทาง</th><th>สถานะ</th><th></th></tr></thead>
    <tbody><?php foreach ($list as $a): ?>
      <tr>
        <td class="nowrap"><b><?= date('H:i', strtotime($a['starts_at'])) ?></b></td>
        <td><?= $isDoctor ? '<a href="' . url('doctor/patient.php?id=' . $a['patient_id'] . '&tab=appts') . '">' . e($a['patient']) . '</a>' : e($a['patient']) ?></td>
        <?php if (!$isDoctor): ?><td><?= e($a['doctor']) ?></td><?php endif; ?>
        <td><?= e($a['reason']) ?><?php if ($a['doctor_note']): ?><br><small class="muted"><?= e($a['doctor_note']) ?></small><?php endif; ?></td>
        <td><?= CHANNEL_TH[$a['channel']] ?></td>
        <td><span class="tag tag-<?= APPT_TAG[$a['status']] ?>"><?= APPT_STATUS[$a['status']] ?></span></td>
        <td><?php if ($isDoctor): ?><div class="row-actions">
          <?php $btn = fn($to, $label, $cls = 'btn-quiet', $confirm = '') => '<form method="post"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field()
              . '<input type="hidden" name="appointment_id" value="' . $a['id'] . '"><input type="hidden" name="status" value="' . $to . '">'
              . '<button class="btn btn-sm ' . $cls . '" type="submit">' . $label . '</button></form>'; ?>
          <?php if ($a['status'] === 'requested'): ?><?= $btn('confirmed', 'ยืนยัน', '') ?><?= $btn('cancelled', 'ปฏิเสธ', 'btn-danger', 'ปฏิเสธคำขอนัดนี้หรือไม่') ?><?php endif; ?>
          <?php if ($a['status'] === 'confirmed' && strtotime($a['starts_at']) <= time() + 3600): ?><?= $btn('completed', 'พบแล้ว') ?><?= $btn('no_show', 'ไม่มา', 'btn-danger', 'บันทึกว่าผู้ป่วยไม่มาตามนัดหรือไม่') ?><?php endif; ?>
          <?php if ($a['status'] === 'confirmed' && strtotime($a['starts_at']) > time() + 3600): ?><?= $btn('cancelled', 'ยกเลิก', 'btn-danger', 'ยกเลิกนัดนี้หรือไม่ ผู้ป่วยจะเห็นสถานะยกเลิก') ?><?php endif; ?>
        </div><?php endif; ?></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
</section>
<?php endforeach; ?>
<?php layout_end();
