<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $rid = (int)$_POST['request_id'];
    $status = $_POST['status'] === 'rejected' ? 'rejected' : 'done';
    q("UPDATE data_requests SET status = ?, resolved_at = NOW(), resolved_by = ? WHERE id = ? AND status = 'pending'", [$status, $u['id'], $rid]);
    audit('resolve_request', 'data_request', $rid, $status);
    flash('ok', 'อัปเดตคำขอแล้ว');
    redirect('admin/requests.php');
}

$rows = q("SELECT d.*, CONCAT(x.first_name, ' ', x.last_name) AS resolver FROM data_requests d LEFT JOIN users x ON x.id = d.resolved_by
            ORDER BY d.status = 'pending' DESC, d.created_at DESC LIMIT 200")->fetchAll();
$typeTh = ['delete' => 'ลบบัญชีและข้อมูล', 'correct' => 'แก้ไขข้อมูล', 'other' => 'อื่น ๆ'];

layout_start('คำขอเรื่องข้อมูลส่วนบุคคล', 'admin/requests.php');
?>
<p class="muted prose">คำขอจากเจ้าของข้อมูลตามสิทธิ์ใน พ.ร.บ.คุ้มครองข้อมูลส่วนบุคคล ต้องดำเนินการภายใน 30 วันนับจากวันที่ได้รับคำขอ (มาตรา 30)
  คำขอลบข้อมูลให้เปิดบัญชีนั้นแล้วใช้ “ลบบัญชีถาวร” ระบบจะปิดคำขอให้อัตโนมัติ</p>
<?php if (!$rows): ?><div class="panel empty"><p>ยังไม่มีคำขอ</p></div><?php else: ?>
<div class="table-wrap"><table>
  <thead><tr><th>วันที่ขอ</th><th>ผู้ขอ</th><th>ประเภท</th><th>รายละเอียด</th><th>กำหนด</th><th>สถานะ</th><th></th></tr></thead>
  <tbody><?php foreach ($rows as $r): $due = strtotime($r['created_at'] . ' +30 days'); $late = $r['status'] === 'pending' && $due < time(); ?>
    <tr>
      <td class="nowrap"><?= thai_date($r['created_at'], true) ?></td>
      <td><?= $r['user_id'] ? '<a href="' . url('admin/user_edit.php?id=' . $r['user_id']) . '">' . e($r['username']) . '</a>' : e($r['username']) . ' <small class="muted">(ลบแล้ว)</small>' ?></td>
      <td><?= e($typeTh[$r['type']]) ?></td>
      <td><?= e($r['detail'] ?? '—') ?></td>
      <td<?= $late ? ' style="color:var(--risk);font-weight:600"' : '' ?>><?= thai_date(date('Y-m-d', $due)) ?></td>
      <td><?= ['pending' => '<span class="tag tag-low">รอดำเนินการ</span>', 'done' => '<span class="tag tag-normal">ดำเนินการแล้ว</span>', 'rejected' => '<span class="tag tag-none">ไม่อนุมัติ</span>'][$r['status']] ?>
        <?php if ($r['resolver']): ?><br><small class="muted"><?= e($r['resolver']) ?></small><?php endif; ?></td>
      <td><?php if ($r['status'] === 'pending'): ?><div class="row-actions">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="request_id" value="<?= $r['id'] ?>"><input type="hidden" name="status" value="done"><button class="btn btn-sm btn-quiet" type="submit">ดำเนินการแล้ว</button></form>
        <form method="post" data-confirm="ไม่อนุมัติคำขอนี้หรือไม่ ควรแจ้งเหตุผลให้เจ้าของข้อมูลทราบ"><?= csrf_field() ?><input type="hidden" name="request_id" value="<?= $r['id'] ?>"><input type="hidden" name="status" value="rejected"><button class="btn btn-sm btn-danger" type="submit">ไม่อนุมัติ</button></form>
      </div><?php endif; ?></td>
    </tr>
  <?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php layout_end();
