<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_role('patient');
$id = $u['id'];
$metrics = chart_metrics();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        $m = $metrics[$_POST['metric'] ?? ''] ?? null;
        $dir = ($_POST['direction'] ?? '') === 'at_most' ? 'at_most' : 'at_least';
        $target = $_POST['target'] ?? '';
        if (!$m || !is_numeric($target) || $target < $m['input_min'] || $target > $m['input_max']) flash('error', 'กรอกเป้าหมายเป็นตัวเลขในช่วงที่วัดได้จริง');
        elseif (q("SELECT 1 FROM health_goals WHERE patient_id = ? AND metric_type_id = ? AND status = 'active'", [$id, $m['id']])->fetchColumn())
            flash('error', 'มีเป้าหมายของ' . $m['name_th'] . 'อยู่แล้ว ยกเลิกเป้าหมายเดิมก่อน');
        else {
            q('INSERT INTO health_goals (patient_id, metric_type_id, direction, target_value, start_date, set_by) VALUES (?,?,?,?,CURDATE(),?)', [$id, $m['id'], $dir, $target, $id]);
            flash('ok', 'ตั้งเป้าหมายแล้ว ระบบวัดจากค่าเฉลี่ย 7 วันล่าสุด');
        }
    } elseif (in_array($action, ['achieved', 'dropped'], true)) {
        q("UPDATE health_goals SET status = ?, end_date = CURDATE() WHERE id = ? AND patient_id = ? AND status = 'active'", [$action, (int)$_POST['goal_id'], $id]);
        flash('ok', $action === 'achieved' ? 'ยินดีด้วย บันทึกว่าบรรลุเป้าหมายแล้ว' : 'ยกเลิกเป้าหมายแล้ว');
    }
    redirect('patient/goals.php');
}

$goals = q("SELECT g.*, mt.name_th, mt.unit, mt.code, CONCAT(s.first_name, ' ', s.last_name) setter, s.id setter_id
              FROM health_goals g JOIN metric_types mt ON mt.id = g.metric_type_id LEFT JOIN users s ON s.id = g.set_by
             WHERE g.patient_id = ? ORDER BY g.status = 'active' DESC, g.start_date DESC", [$id])->fetchAll();

layout_start('เป้าหมายของฉัน', 'patient/goals.php');
?>
<div class="grid-2" style="grid-template-columns: 1.6fr 1fr">
  <section class="panel">
    <h2>เป้าหมายที่กำลังทำ</h2>
    <?php $active = array_filter($goals, fn($g) => $g['status'] === 'active'); ?>
    <?php if (!$active): ?><p class="muted">ยังไม่มีเป้าหมาย ลองเริ่มจากเรื่องเดียว เช่น นอนอย่างน้อย 7 ชั่วโมง</p><?php endif; ?>
    <div class="stack">
    <?php foreach ($active as $g): $pr = goal_progress($g, $id); ?>
      <div class="goal">
        <div class="goal-head">
          <strong><?= e($g['name_th']) ?> <?= GOAL_DIR_TH[$g['direction']] ?> <?= fmt_num((float)$g['target_value']) ?> <?= e($g['unit']) ?></strong>
          <?= $pr['met'] ? '<span class="tag tag-normal">ทำได้แล้ว</span>' : '<span class="tag tag-low">ยังไม่ถึง</span>' ?>
        </div>
        <div class="bar" role="progressbar" aria-valuenow="<?= $pr['pct'] ?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?= $pr['pct'] ?>%"></span></div>
        <small class="muted">ค่าเฉลี่ย 7 วัน: <?= $pr['avg'] === null ? 'ยังไม่มีข้อมูล' : fmt_num($pr['avg']) . ' ' . e($g['unit']) ?> ·
          เริ่ม <?= thai_date($g['start_date']) ?> · ตั้งโดย <?= $g['setter_id'] === $id ? 'คุณ' : 'แพทย์ ' . e($g['setter']) ?></small>
        <div class="row-actions" style="justify-content:flex-start;margin-top:.5rem">
          <form method="post"><?= csrf_field() ?><input type="hidden" name="goal_id" value="<?= $g['id'] ?>"><input type="hidden" name="action" value="achieved">
            <button class="btn btn-sm btn-quiet" type="submit">บรรลุแล้ว</button></form>
          <form method="post" data-confirm="ยกเลิกเป้าหมายนี้หรือไม่"><?= csrf_field() ?><input type="hidden" name="goal_id" value="<?= $g['id'] ?>"><input type="hidden" name="action" value="dropped">
            <button class="btn btn-sm btn-danger" type="submit">ยกเลิก</button></form>
        </div>
      </div>
    <?php endforeach; ?>
    </div>
  </section>

  <section class="panel">
    <h2>ตั้งเป้าหมายใหม่</h2>
    <form method="post" class="stack">
      <?= csrf_field() ?><input type="hidden" name="action" value="create">
      <div class="field"><label for="metric">ค่าสุขภาพ</label><select id="metric" name="metric">
        <?php foreach ($metrics as $c => $m): ?><option value="<?= $c ?>"><?= e($m['name_th']) ?> (<?= e($m['unit']) ?>)</option><?php endforeach; ?></select></div>
      <div class="field"><label for="direction">เงื่อนไข</label><select id="direction" name="direction">
        <?php foreach (GOAL_DIR_TH as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="target">ค่าเป้าหมาย</label><input id="target" name="target" type="number" step="any" required></div>
      <button class="btn" type="submit">ตั้งเป้าหมาย</button>
    </form>
  </section>
</div>

<?php $old = array_filter($goals, fn($g) => $g['status'] !== 'active'); if ($old): ?>
<section class="panel">
  <h2>เป้าหมายที่ผ่านมา</h2>
  <ul class="notes"><?php foreach ($old as $g): ?>
    <li><?= e($g['name_th']) ?> <?= GOAL_DIR_TH[$g['direction']] ?> <?= fmt_num((float)$g['target_value']) ?> <?= e($g['unit']) ?>
      <span class="tag tag-<?= $g['status'] === 'achieved' ? 'normal' : 'none' ?>"><?= $g['status'] === 'achieved' ? 'บรรลุ' : 'ยกเลิก' ?></span>
      <small class="muted"><?= thai_date($g['start_date']) ?> – <?= thai_date($g['end_date']) ?></small></li>
  <?php endforeach; ?></ul>
</section>
<?php endif; ?>
<?php layout_end();
