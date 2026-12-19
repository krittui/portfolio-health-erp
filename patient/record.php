<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_role('patient');
$id = $u['id'];
$mt = metric_types();
$groups = [
    'ร่างกาย' => ['weight', 'height'],
    'หัวใจและความดัน' => ['systolic', 'diastolic', 'heart_rate'],
    'กิจวัตรประจำวัน' => ['sleep_hours', 'exercise_min'],
    'เลือด' => ['blood_sugar'],
    'ไลฟ์สไตล์' => ['steps', 'water_l', 'stress'],
];
$errors = []; $vals = [];
$date = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if (($_POST['action'] ?? '') === 'delete') {
        $rid = (int)$_POST['record_id'];
        q('DELETE FROM health_records WHERE id = ? AND patient_id = ?', [$rid, $id]);
        audit('delete_record', 'health_record', $rid);
        flash('ok', 'ลบรายการบันทึกแล้ว');
        redirect('patient/record.php');
    }

    $date = (string)($_POST['date'] ?? date('Y-m-d'));
    if (!strtotime($date) || $date > date('Y-m-d') || $date < date('Y-m-d', strtotime('-30 days'))) {
        $errors['date'] = 'เลือกวันที่ย้อนหลังได้ไม่เกิน 30 วัน และไม่เกินวันนี้';
    }
    foreach ($groups as $codes) foreach ($codes as $c) {
        $raw = trim((string)($_POST[$c] ?? ''));
        if ($raw === '') continue;
        $vals[$c] = $raw;
        if (!is_numeric($raw) || $raw < $mt[$c]['input_min'] || $raw > $mt[$c]['input_max']) {
            $errors[$c] = 'ค่าที่รับได้ ' . fmt_num((float)$mt[$c]['input_min']) . '–' . fmt_num((float)$mt[$c]['input_max']);
        }
    }
    if (isset($vals['systolic']) xor isset($vals['diastolic'])) $errors['diastolic'] = 'กรอกความดันทั้งตัวบนและตัวล่าง';
    if (!$vals) $errors['form'] = 'กรอกอย่างน้อย 1 ค่า';

    if (!$errors) {
        if (isset($vals['weight'])) {
            $h = $vals['height'] ?? (latest_values($id)['height']['value'] ?? null);
            if ($h) $vals['bmi'] = round((float)$vals['weight'] / (((float)$h / 100) ** 2), 2);
        }
        $at = $date === date('Y-m-d') ? date('Y-m-d H:i:s') : $date . ' 12:00:00';
        db()->beginTransaction();
        q("INSERT INTO health_records (patient_id, recorded_at, source, created_by) VALUES (?, ?, 'manual', ?)", [$id, $at, $id]);
        $rid = (int)db()->lastInsertId();
        $ins = db()->prepare('INSERT INTO health_record_values (record_id, metric_type_id, value) VALUES (?,?,?)');
        foreach ($vals as $c => $v) $ins->execute([$rid, $mt[$c]['id'], $v]);
        db()->commit();
        audit('create_record', 'health_record', $rid, implode(',', array_keys($vals)));
        flash('ok', 'บันทึกค่าสุขภาพแล้ว' . (isset($vals['bmi']) ? ' · BMI ของคุณคือ ' . fmt_num($vals['bmi']) : ''));
        redirect('patient/home.php');
    }
}

$last = latest_values($id);
$history = q("SELECT r.id, r.recorded_at, GROUP_CONCAT(CONCAT(mt.code, '=', v.value) ORDER BY mt.sort_order) AS vals
                FROM health_records r JOIN health_record_values v ON v.record_id = r.id JOIN metric_types mt ON mt.id = v.metric_type_id
               WHERE r.patient_id = ? GROUP BY r.id ORDER BY r.recorded_at DESC LIMIT 7", [$id])->fetchAll();

layout_start('บันทึกค่าสุขภาพ', 'patient/record.php', ['crumb' => '<a href="' . url('patient/home.php') . '">ภาพรวมวันนี้</a>']);
?>
<form method="post" class="panel" novalidate>
  <?= csrf_field() ?>
  <p class="muted">กรอกเฉพาะค่าที่วัดได้ ช่องที่ไม่มีข้อมูลเว้นว่างได้ ระบบคำนวณ BMI จากน้ำหนักและส่วนสูงให้เอง</p>
  <?php if (isset($errors['form'])): ?><div class="flash flash-error" role="alert"><?= e($errors['form']) ?></div><?php endif; ?>

  <div class="field" style="max-width:220px;margin-bottom:1.25rem">
    <label for="date">วันที่วัด</label>
    <input id="date" name="date" type="date" value="<?= e($date) ?>" max="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d', strtotime('-30 days')) ?>">
    <?php if (isset($errors['date'])): ?><span class="err"><?= e($errors['date']) ?></span><?php endif; ?>
  </div>

  <?php foreach ($groups as $legend => $codes): ?>
  <fieldset>
    <legend><?= e($legend) ?></legend>
    <div class="form-grid">
    <?php foreach ($codes as $c): $m = $mt[$c];
        $prefill = $vals[$c] ?? ($c === 'height' && isset($last['height']) ? fmt_num($last['height']['value']) : ''); ?>
      <div class="field">
        <label for="<?= $c ?>"><?= e($m['name_th']) ?></label>
        <div class="input-unit">
          <input id="<?= $c ?>" name="<?= $c ?>" type="number" inputmode="decimal" step="any"
                 min="<?= (float)$m['input_min'] ?>" max="<?= (float)$m['input_max'] ?>" value="<?= e($prefill) ?>"
                 <?= isset($errors[$c]) ? 'aria-invalid="true"' : '' ?>>
          <span><?= e($m['unit']) ?></span>
        </div>
        <?php if (isset($errors[$c])): ?><span class="err"><?= e($errors[$c]) ?></span>
        <?php elseif ($m['normal_min'] !== null): ?><small>ปกติ <?= fmt_num((float)$m['normal_min']) ?>–<?= fmt_num((float)$m['normal_max']) ?></small>
        <?php elseif (isset($last[$c])): ?><small>ครั้งก่อน <?= fmt_num($last[$c]['value']) ?></small><?php endif; ?>
      </div>
    <?php endforeach; ?>
    </div>
  </fieldset>
  <?php endforeach; ?>

  <div class="form-actions sticky-actions">
    <button class="btn" type="submit">บันทึกค่าสุขภาพ</button>
    <a class="btn btn-quiet" href="<?= url('patient/home.php') ?>">ยกเลิก</a>
  </div>
</form>

<section class="panel">
  <h2>รายการล่าสุด</h2>
  <?php if (!$history): ?><p class="muted">ยังไม่มีรายการ</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>วันที่</th><th class="num">BMI</th><th class="num">ความดัน</th><th class="num">หัวใจ</th><th class="num">นอน</th><th class="num">ออกกำลัง</th><th class="num">น้ำตาล</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($history as $h): parse_str(str_replace(',', '&', $h['vals']), $v); $f = fn($k) => isset($v[$k]) ? fmt_num((float)$v[$k]) : '—'; ?>
      <tr>
        <td><?= thai_date($h['recorded_at'], true) ?></td>
        <td class="num"><?= $f('bmi') ?></td>
        <td class="num"><?= isset($v['systolic']) ? $f('systolic') . '/' . $f('diastolic') : '—' ?></td>
        <td class="num"><?= $f('heart_rate') ?></td><td class="num"><?= $f('sleep_hours') ?></td>
        <td class="num"><?= $f('exercise_min') ?></td><td class="num"><?= $f('blood_sugar') ?></td>
        <td class="num"><form method="post" data-confirm="ลบรายการบันทึกวันที่ <?= e(thai_date($h['recorded_at'], true)) ?> หรือไม่ ลบแล้วกู้คืนไม่ได้">
          <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="record_id" value="<?= (int)$h['id'] ?>">
          <button class="btn btn-sm btn-danger" type="submit">ลบ</button></form></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php layout_end();
