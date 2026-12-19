<?php
require __DIR__ . '/../inc/bootstrap.php';
require_role('admin');
$action = (string)($_GET['action'] ?? '');
$actions = q('SELECT DISTINCT action FROM audit_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
$rows = q("SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) who, u.username,
                  CASE WHEN a.entity = 'patient' THEN (SELECT CONCAT(p.first_name, ' ', p.last_name) FROM users p WHERE p.id = a.entity_id) END AS patient
             FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id"
          . ($action !== '' ? ' WHERE a.action = ?' : '') . ' ORDER BY a.id DESC LIMIT 300', $action !== '' ? [$action] : [])->fetchAll();

layout_start('บันทึกการใช้งาน', 'admin/audit.php');
?>
<form class="toolbar" method="get">
  <div class="field" style="flex:0 1 260px"><label for="action">การกระทำ</label>
    <select id="action" name="action"><option value="">ทั้งหมด</option>
      <?php foreach ($actions as $a): ?><option <?= $a === $action ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?></select></div>
  <button class="btn" type="submit">กรอง</button>
  <p class="muted" style="margin:0 0 .5rem auto"><small>แสดง 300 รายการล่าสุด · เก็บไว้ไม่เกิน 1 ปีตามประกาศความเป็นส่วนตัว</small></p>
</form>
<?php if (!$rows): ?><div class="panel empty"><p>ยังไม่มีบันทึก</p></div><?php else: ?>
<div class="table-wrap"><table>
  <thead><tr><th>เวลา</th><th>ผู้ใช้</th><th>การกระทำ</th><th>รายการ</th><th>รายละเอียด</th><th>IP</th></tr></thead>
  <tbody><?php foreach ($rows as $r): ?>
    <tr><td class="nowrap"><?= thai_date($r['created_at'], true) ?></td>
      <td><?= $r['who'] ? e($r['who']) : '<span class="muted">—</span>' ?></td>
      <td><code><?= e($r['action']) ?></code></td>
      <td><?= $r['patient'] ? 'ผู้ป่วย ' . e($r['patient']) : e(trim(($r['entity'] ?? '') . ' ' . ($r['entity_id'] ?? ''))) ?></td>
      <td><?= e($r['detail'] ?? '') ?></td><td><small class="muted"><?= e($r['ip']) ?></small></td></tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php layout_end();
