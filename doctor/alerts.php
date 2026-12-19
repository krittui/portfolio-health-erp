<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_role('doctor');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aid = (int)($_POST['alert_id'] ?? 0);
    q("UPDATE alerts SET status = 'acknowledged', acknowledged_at = NOW() WHERE id = ? AND doctor_id = ?", [$aid, $u['id']]);
    audit('ack_alert', 'alert', $aid);
    flash('ok', 'รับทราบการแจ้งเตือนแล้ว');
    redirect('doctor/alerts.php' . (isset($_GET['all']) ? '?all=1' : ''));
}

$showAll = isset($_GET['all']);
$alerts = q("SELECT a.*, CONCAT(p.first_name, ' ', p.last_name) AS patient FROM alerts a JOIN users p ON p.id = a.patient_id
              WHERE a.doctor_id = ?" . ($showAll ? '' : " AND a.status = 'open'") . ' ORDER BY a.status = \'open\' DESC, a.created_at DESC LIMIT 100',
            [$u['id']])->fetchAll();

layout_start('การแจ้งเตือน', 'doctor/alerts.php');
?>
<div class="toolbar">
  <div class="segmented">
    <a href="?"<?= $showAll ? '' : ' aria-current="true"' ?>>ยังไม่ได้ดู</a>
    <a href="?all=1"<?= $showAll ? ' aria-current="true"' : '' ?>>ทั้งหมด</a>
  </div>
</div>
<?php if (!$alerts): ?>
  <div class="panel empty"><p>ไม่มีการแจ้งเตือนที่ต้องดู ระบบจะแจ้งที่นี่เมื่อผู้ป่วยในความดูแลมีผลประเมินความเสี่ยงสูง</p></div>
<?php else: ?>
<div class="table-wrap"><table>
  <thead><tr><th>เวลา</th><th>ผู้ป่วย</th><th>เรื่อง</th><th>สถานะ</th><th></th></tr></thead>
  <tbody><?php foreach ($alerts as $a): ?>
    <tr>
      <td class="nowrap"><?= thai_date($a['created_at'], true) ?></td>
      <td><a href="<?= url('doctor/patient.php?id=' . $a['patient_id']) ?>"><?= e($a['patient']) ?></a></td>
      <td><?= e($a['message']) ?></td>
      <td><?= $a['status'] === 'open' ? '<span class="tag tag-critical">ยังไม่ได้ดู</span>' : '<span class="tag tag-none">รับทราบ ' . thai_date($a['acknowledged_at']) . '</span>' ?></td>
      <td class="num"><?php if ($a['status'] === 'open'): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="alert_id" value="<?= (int)$a['id'] ?>"><button class="btn btn-sm btn-quiet" type="submit">รับทราบ</button></form>
      <?php endif; ?></td>
    </tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php layout_end();
