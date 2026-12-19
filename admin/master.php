<?php
// One editor for all master-data tables. Rows are never deleted (other records point at them);
// tables with is_active are retired instead.
require __DIR__ . '/../inc/bootstrap.php';
require_role('admin');

$T = [
    'organizations' => ['สถานพยาบาล', 'name', [
        'name' => ['ชื่อ', 'text', true], 'type' => ['ประเภท', ['platform' => 'แพลตฟอร์ม', 'hospital' => 'โรงพยาบาล', 'clinic' => 'คลินิก'], true]]],
    'metric_types' => ['ค่าสุขภาพและเกณฑ์ปกติ', 'sort_order', [
        'code' => ['รหัส', 'text', true], 'name_th' => ['ชื่อ', 'text', true], 'unit' => ['หน่วย', 'text', true],
        'normal_min' => ['ปกติตั้งแต่', 'number', false], 'normal_max' => ['ปกติไม่เกิน', 'number', false],
        'input_min' => ['กรอกได้ต่ำสุด', 'number', true], 'input_max' => ['กรอกได้สูงสุด', 'number', true], 'sort_order' => ['ลำดับ', 'number', true]]],
    'lab_tests' => ['รายการตรวจแล็บ', 'id', [
        'code' => ['รหัส', 'text', true], 'name_th' => ['ชื่อ', 'text', true], 'unit' => ['หน่วย', 'text', true],
        'normal_min' => ['ปกติตั้งแต่', 'number', false], 'normal_max' => ['ปกติไม่เกิน', 'number', false]]],
    'medications' => ['รายการยา', 'name', [
        'name' => ['ชื่อยา', 'text', true], 'strength' => ['ความแรง', 'text', true],
        'form' => ['รูปแบบ', ['tablet' => 'เม็ด', 'capsule' => 'แคปซูล', 'injection' => 'ฉีด', 'syrup' => 'น้ำ', 'other' => 'อื่น ๆ'], true],
        'purpose_th' => ['ใช้สำหรับ', 'text', true]]],
];
$t = isset($T[$_GET['t'] ?? '']) ? $_GET['t'] : 'organizations';
[$title, $order, $cols] = $T[$t];
$hasActive = in_array($t, ['lab_tests', 'medications'], true);
$self = 'admin/master.php?t=' . $t;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    if (($_POST['action'] ?? '') === 'toggle' && $hasActive) {
        q("UPDATE $t SET is_active = 1 - is_active WHERE id = ?", [$id]);
        audit('master_toggle', $t, $id);
        flash('ok', 'เปลี่ยนสถานะแล้ว');
        redirect($self);
    }
    $vals = []; $err = '';
    foreach ($cols as $c => [$label, $type, $req]) {
        $v = trim((string)($_POST[$c] ?? ''));
        if ($v === '' && $req) $err = 'กรุณากรอก' . $label;
        elseif ($type === 'number' && $v !== '' && !is_numeric($v)) $err = $label . 'ต้องเป็นตัวเลข';
        elseif (is_array($type) && !isset($type[$v])) $err = 'เลือก' . $label;
        $vals[$c] = $v === '' ? null : $v;
    }
    if ($t === 'metric_types' && $vals['normal_min'] !== null && $vals['normal_max'] !== null && $vals['normal_min'] > $vals['normal_max']) $err = 'ค่าปกติต่ำสุดต้องไม่เกินค่าสูงสุด';
    if ($err) flash('error', $err);
    else {
        try {
            if ($id) q("UPDATE $t SET " . implode(', ', array_map(fn($c) => "$c = ?", array_keys($vals))) . ' WHERE id = ?', [...array_values($vals), $id]);
            else { q("INSERT INTO $t (" . implode(',', array_keys($vals)) . ') VALUES (' . implode(',', array_fill(0, count($vals), '?')) . ')', array_values($vals)); $id = (int)db()->lastInsertId(); }
            audit('master_save', $t, $id);
            flash('ok', 'บันทึกแล้ว');
        } catch (PDOException $e) {
            flash('error', $e->getCode() === '23000' ? 'มีรายการที่ใช้รหัส/ชื่อนี้อยู่แล้ว' : 'บันทึกไม่สำเร็จ');
        }
    }
    redirect($self);
}

$rows = q("SELECT * FROM $t ORDER BY $order")->fetchAll();
$edit = isset($_GET['edit']) ? current(array_filter($rows, fn($r) => (int)$r['id'] === (int)$_GET['edit'])) : null;
$usage = match ($t) {
    'organizations' => 'SELECT COUNT(*) FROM users WHERE organization_id = ?',
    'metric_types' => 'SELECT COUNT(*) FROM health_record_values WHERE metric_type_id = ?',
    'lab_tests' => 'SELECT COUNT(*) FROM lab_results WHERE lab_test_id = ?',
    'medications' => 'SELECT COUNT(*) FROM prescriptions WHERE medication_id = ?',
};
$showVal = fn($c, $v) => is_array($cols[$c][1]) ? ($cols[$c][1][$v] ?? $v) : ($cols[$c][1] === 'number' && $v !== null ? fmt_num((float)$v) : ($v ?? '—'));

layout_start($title, $self, ['crumb' => 'ข้อมูลหลัก']);
?>
<div class="grid-side">
  <div class="table-wrap" style="align-self:start"><table>
    <thead><tr><?php foreach ($cols as $c => [$label]): ?><th><?= e($label) ?></th><?php endforeach; ?><th class="num">ใช้งานอยู่ใน</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
      <tr<?= $hasActive && !$r['is_active'] ? ' class="muted"' : '' ?>>
        <?php foreach ($cols as $c => $_): ?><td><?= e($showVal($c, $r[$c])) ?></td><?php endforeach; ?>
        <td class="num"><?= number_format((int)q($usage, [$r['id']])->fetchColumn()) ?></td>
        <td><div class="row-actions">
          <a class="btn btn-sm btn-quiet" href="?t=<?= $t ?>&edit=<?= $r['id'] ?>#form">แก้ไข</a>
          <?php if ($hasActive): ?><form method="post" <?= $r['is_active'] ? 'data-confirm="เลิกใช้รายการนี้หรือไม่ ข้อมูลเก่ายังอยู่ แต่จะเลือกใช้ใหม่ไม่ได้"' : '' ?>><?= csrf_field() ?>
            <input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $r['id'] ?>">
            <button class="btn btn-sm <?= $r['is_active'] ? 'btn-danger' : 'btn-quiet' ?>" type="submit"><?= $r['is_active'] ? 'เลิกใช้' : 'ใช้งาน' ?></button></form><?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>

  <section class="panel" id="form">
    <h2><?= $edit ? 'แก้ไขรายการ' : 'เพิ่มรายการ' ?></h2>
    <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $edit['id'] ?? 0 ?>">
      <?php foreach ($cols as $c => [$label, $type, $req]): $v = $edit[$c] ?? ''; ?>
        <div class="field"><label for="f_<?= $c ?>"><?= e($label) ?><?= $req ? '' : ' <small class="muted">(ไม่บังคับ)</small>' ?></label>
          <?php if (is_array($type)): ?><select id="f_<?= $c ?>" name="<?= $c ?>"><?php foreach ($type as $k => $l): ?><option value="<?= e($k) ?>" <?= (string)$v === (string)$k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
          <?php else: ?><input id="f_<?= $c ?>" name="<?= $c ?>" type="<?= $type === 'number' ? 'number' : 'text' ?>" step="any" value="<?= e($type === 'number' && $v !== '' && $v !== null ? fmt_num((float)$v) : $v) ?>" <?= $req ? 'required' : '' ?>><?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if ($t === 'metric_types' && $edit): ?><p class="muted"><small>การเปลี่ยนเกณฑ์ปกติมีผลกับกราฟ สถานะ และรายงานของทุกคนทันที</small></p><?php endif; ?>
      <div class="form-actions"><button class="btn" type="submit"><?= $edit ? 'บันทึกการแก้ไข' : 'เพิ่มรายการ' ?></button>
        <?php if ($edit): ?><a class="btn btn-quiet" href="?t=<?= $t ?>">ยกเลิก</a><?php endif; ?></div>
    </form>
  </section>
</div>
<?php layout_end();
