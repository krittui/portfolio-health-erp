<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_role('patient');
$id = $u['id'];
$code = ($_GET['model'] ?? '') === 'cardio' ? 'cardio' : 'diabetes';
try { $model = risk_model($code); }
catch (RuntimeException $e) { flash('info', 'แบบประเมินนี้ปิดใช้ชั่วคราว'); redirect('patient/home.php'); }
$me = q('SELECT gender, birth_date FROM users WHERE id = ?', [$id])->fetch();
$last = latest_values($id);
$lv = fn($k) => isset($last[$k]) ? fmt_num($last[$k]['value']) : '';
$lab = current(array_filter(lab_history($id, 3), fn($o) => $o['status'] === 'resulted'))['items'] ?? [];
$labv = fn($k) => isset($lab[$k]) ? fmt_num((float)$lab[$k]['value']) : '';

// Number fields: name => [label, unit, min, max, required, prefill, help]
$numbers = $code === 'diabetes' ? [
    'age'     => ['อายุ', 'ปี', 20, 120, true, (string)age_from($me['birth_date']), ''],
    'bmi'     => ['ดัชนีมวลกาย (BMI)', 'กก./ม²', 10, 70, true, $lv('bmi'), 'ดึงจากการบันทึกล่าสุด'],
    'glucose' => ['ระดับน้ำตาลในเลือด', 'มก./ดล.', 20, 600, false, $lv('blood_sugar'), 'ไม่ทราบเว้นว่างได้'],
    'hba1c'   => ['น้ำตาลสะสม (HbA1c)', '%', 3, 20, false, $labv('hba1c'), $lab ? 'ดึงจากผลแล็บล่าสุด' : 'ไม่ทราบเว้นว่างได้ ระบบใช้ค่าเฉลี่ย 5.53%'],
] : [
    'age'    => ['อายุ', 'ปี', 20, 120, true, (string)age_from($me['birth_date']), ''],
    'height' => ['ส่วนสูง', 'ซม.', 80, 230, true, $lv('height'), ''],
    'weight' => ['น้ำหนัก', 'กก.', 20, 300, true, $lv('weight'), ''],
    'ap_hi'  => ['ความดันตัวบน', 'มม.ปรอท', 60, 260, false, $lv('systolic'), 'ไม่ทราบเว้นว่างได้'],
    'ap_lo'  => ['ความดันตัวล่าง', 'มม.ปรอท', 30, 160, false, $lv('diastolic'), 'ไม่ทราบเว้นว่างได้'],
];
$yesno = $code === 'diabetes'
    ? ['hypertension' => 'เคยได้รับการวินิจฉัยว่าเป็นความดันโลหิตสูง', 'heart_disease' => 'เคยได้รับการวินิจฉัยว่าเป็นโรคหัวใจ']
    : ['smoke' => 'สูบบุหรี่', 'alco' => 'ดื่มแอลกอฮอล์เป็นประจำ', 'active' => 'ออกกำลังกายสม่ำเสมอ'];

$chol = isset($lab['chol']) ? ((float)$lab['chol']['value'] >= 240 ? 'well_above' : ((float)$lab['chol']['value'] > 200 ? 'above_normal' : 'normal')) : 'normal';
$in = array_map(fn($f) => $f[5], $numbers) + ['gender' => $me['gender'] ?? '', 'smoking' => '', 'cholesterol' => $chol]
    + array_fill_keys(array_keys($yesno), 'no');
if ($code === 'cardio') $in['active'] = ($last['exercise_min']['value'] ?? 0) >= 30 ? 'yes' : 'no';
$errors = []; $result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($in as $k => $_) $in[$k] = trim((string)($_POST[$k] ?? ''));
    foreach ($numbers as $k => [$label, , $min, $max, $req]) {
        if ($in[$k] === '') { if ($req) $errors[$k] = 'กรุณากรอก' . $label; continue; }
        if (!is_numeric($in[$k]) || $in[$k] < $min || $in[$k] > $max) $errors[$k] = "ค่าที่รับได้ $min–$max";
    }
    if (!in_array($in['gender'], ['male', 'female', 'other'], true)) $errors['gender'] = 'กรุณาเลือกเพศ';

    if (!$errors) {
        $n = fn($k) => $in[$k] === '' ? null : (float)$in[$k];
        $yes = fn($k) => $in[$k] === 'yes' ? 1 : 0;
        $features = $code === 'diabetes' ? [
            'age' => $n('age'), 'bmi' => $n('bmi'), 'glucose' => $n('glucose'), 'hba1c' => $n('hba1c'),
            'hypertension' => $yes('hypertension'), 'heart_disease' => $yes('heart_disease'),
            'is_female' => $in['gender'] === 'female' ? 1 : 0,
            'smoke_never' => $in['smoking'] === 'never' ? 1 : 0, 'smoke_ever' => $in['smoking'] === 'ever' ? 1 : 0,
            'smoke_current' => $in['smoking'] === 'current' ? 1 : 0,
        ] : [
            'age_days' => $n('age') * 365, 'height' => $n('height'), 'weight' => $n('weight'),
            'ap_hi' => $n('ap_hi'), 'ap_lo' => $n('ap_lo'),
            'smoke' => $yes('smoke'), 'alco' => $yes('alco'), 'active' => $yes('active'),
            'is_men' => $in['gender'] === 'male' ? 1 : 0,
            'chol_normal' => $in['cholesterol'] === 'normal' ? 1 : 0, 'chol_above' => $in['cholesterol'] === 'above_normal' ? 1 : 0,
        ];
        $result = risk_compute($model, $features);

        db()->beginTransaction();
        q('INSERT INTO risk_assessments (patient_id, model_id, assessed_at, y_value, risk_level, inputs_json, assessed_by) VALUES (?,?,NOW(),?,?,?,?)',
          [$id, $model['id'], round($result['y'], 6), $result['level'], json_encode($result['inputs']), $id]);
        $raId = (int)db()->lastInsertId();
        if ($result['level'] === 'high' && has_consent($id, 'share_doctor')) {
            // Notify every doctor currently caring for this patient
            q("INSERT INTO alerts (patient_id, doctor_id, assessment_id, severity, message)
               SELECT ?, doctor_id, ?, 'critical', ? FROM care_assignments WHERE patient_id = ? AND ended_at IS NULL",
              [$id, $raId, 'ผลประเมิน' . $model['name_th'] . ': สูง', $id]);
        }
        db()->commit();
        audit('risk_assessment', 'risk_assessment', $raId, $code . ':' . $result['level']);
    }
}

$history = q('SELECT assessed_at, y_value, risk_level FROM risk_assessments WHERE patient_id = ? AND model_id = ? ORDER BY assessed_at DESC LIMIT 5',
             [$id, $model['id']])->fetchAll();

layout_start('ประเมิน' . $model['name_th'], 'patient/risk.php?model=' . $code);
?>
<?php if ($result): $high = $result['level'] === 'high'; ?>
  <section class="result result-<?= $result['level'] ?>" role="status" tabindex="-1" id="result">
    <h2><?= $high ? 'ผลประเมิน: ความเสี่ยงสูง' : 'ผลประเมิน: ความเสี่ยงต่ำ' ?></h2>
    <p><?= $high
        ? 'ปัจจัยของคุณใกล้เคียงกับกลุ่มที่พบ' . e(str_replace('ความเสี่ยง', '', $model['name_th'])) . 'ในข้อมูลที่ใช้สร้างแบบจำลอง ควรปรึกษาแพทย์เพื่อตรวจเพิ่มเติม'
          . (has_consent($id, 'share_doctor') ? ' ระบบแจ้งแพทย์ผู้ดูแลของคุณแล้ว' : '')
        : 'ปัจจัยของคุณอยู่ในกลุ่มความเสี่ยงต่ำ ดูแลพฤติกรรมสุขภาพแบบนี้ต่อไป และประเมินซ้ำเมื่อค่าสุขภาพเปลี่ยน' ?></p>
    <p class="muted" style="margin:0"><small>ค่าคะแนนจากแบบจำลอง (Y) = <?= number_format($result['y'], 4) ?> · เกณฑ์: Y มากกว่า 0 คือความเสี่ยงสูง · แบบจำลอง <?= e($model['version']) ?></small></p>
  </section>
  <script>document.getElementById('result').focus();</script>
<?php endif; ?>

<div class="grid-2" style="grid-template-columns: 1.6fr 1fr">
<form method="post" class="panel" novalidate>
  <?= csrf_field() ?>
  <p class="muted">ระบบเติมค่าจากการบันทึกล่าสุดให้แล้ว ตรวจสอบแล้วแก้ไขได้</p>
  <div class="form-grid">
    <?php foreach ($numbers as $k => [$label, $unit, $min, $max, $req, , $help]): ?>
    <div class="field">
      <label for="<?= $k ?>"><?= e($label) ?><?= $req ? '' : ' <small class="muted">(ไม่บังคับ)</small>' ?></label>
      <div class="input-unit"><input id="<?= $k ?>" name="<?= $k ?>" type="number" step="any" inputmode="decimal" min="<?= $min ?>" max="<?= $max ?>" value="<?= e($in[$k]) ?>" <?= $req ? 'required' : '' ?>><span><?= e($unit) ?></span></div>
      <?php if (isset($errors[$k])): ?><span class="err"><?= e($errors[$k]) ?></span><?php elseif ($help): ?><small><?= e($help) ?></small><?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>

  <fieldset style="margin-top:1.25rem"><legend>เพศ</legend>
    <div class="choice"><?php foreach (['male' => 'ชาย', 'female' => 'หญิง', 'other' => 'ไม่ระบุ'] as $v => $l): ?>
      <label><input type="radio" name="gender" value="<?= $v ?>" <?= $in['gender'] === $v ? 'checked' : '' ?>> <?= $l ?></label><?php endforeach; ?></div>
    <?php if (isset($errors['gender'])): ?><span class="err"><?= e($errors['gender']) ?></span><?php endif; ?>
  </fieldset>

  <?php foreach ($yesno as $k => $label): ?>
  <fieldset><legend><?= e($label) ?></legend>
    <div class="choice"><?php foreach (['yes' => 'ใช่', 'no' => 'ไม่ใช่'] as $v => $l): ?>
      <label><input type="radio" name="<?= $k ?>" value="<?= $v ?>" <?= $in[$k] === $v ? 'checked' : '' ?>> <?= $l ?></label><?php endforeach; ?></div>
  </fieldset>
  <?php endforeach; ?>

  <?php if ($code === 'diabetes'): ?>
  <fieldset><legend>ประวัติการสูบบุหรี่</legend>
    <div class="choice"><?php foreach (['never' => 'ไม่เคยสูบ', 'ever' => 'เคยสูบแต่เลิกแล้ว', 'current' => 'สูบอยู่', '' => 'ไม่ระบุ'] as $v => $l): ?>
      <label><input type="radio" name="smoking" value="<?= $v ?>" <?= $in['smoking'] === $v ? 'checked' : '' ?>> <?= $l ?></label><?php endforeach; ?></div>
  </fieldset>
  <?php else: ?>
  <fieldset><legend>ระดับคอเลสเตอรอล (จากผลตรวจเลือดล่าสุด)</legend>
    <div class="choice"><?php foreach (['normal' => 'ปกติ', 'above_normal' => 'สูงกว่าปกติ', 'well_above' => 'สูงกว่าปกติมาก'] as $v => $l): ?>
      <label><input type="radio" name="cholesterol" value="<?= $v ?>" <?= $in['cholesterol'] === $v ? 'checked' : '' ?>> <?= $l ?></label><?php endforeach; ?></div>
  </fieldset>
  <?php endif; ?>

  <div class="form-actions"><button class="btn" type="submit">ประเมินความเสี่ยง</button></div>
</form>

<aside>
  <section class="panel">
    <h2>ผลประเมินที่ผ่านมา</h2>
    <?php if (!$history): ?><p class="muted">ยังไม่เคยประเมิน</p><?php else: ?>
      <ul class="notes"><?php foreach ($history as $h): ?>
        <li><span class="tag tag-<?= $h['risk_level'] ?>-risk"><?= $h['risk_level'] === 'high' ? 'สูง' : 'ต่ำ' ?></span>
          <small class="muted"><?= thai_date($h['assessed_at'], true) ?> · Y = <?= number_format((float)$h['y_value'], 3) ?></small></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>
  </section>
  <p class="disclaimer">ผลนี้คำนวณจากสมการถดถอยเชิงเส้น ใช้เพื่อสร้างความตระหนักเท่านั้น ไม่ใช่การวินิจฉัยโรค
    และไม่ใช้แทนคำแนะนำของแพทย์ หากมีอาการผิดปกติหรือฉุกเฉิน โทร 1669</p>
</aside>
</div>
<?php layout_end();
