<?php
require __DIR__ . '/../inc/bootstrap.php';
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['model_id'] ?? 0);
    if (($_POST['action'] ?? '') === 'toggle') {
        q('UPDATE risk_models SET is_active = 1 - is_active WHERE id = ?', [$id]);
        audit('model_toggle', 'risk_model', $id);
        flash('ok', 'เปลี่ยนสถานะโมเดลแล้ว');
    }
    redirect('admin/models.php');
}

$models = q("SELECT m.*, (SELECT COUNT(*) FROM risk_assessments a WHERE a.model_id = m.id) uses,
                    (SELECT ROUND(100 * AVG(a.risk_level = 'high')) FROM risk_assessments a WHERE a.model_id = m.id) pct_high
               FROM risk_models m ORDER BY m.id")->fetchAll();
$FEATURE_TH = ['age' => 'อายุ (ปี)', 'age_days' => 'อายุ (วัน)', 'hypertension' => 'มีความดันโลหิตสูง', 'heart_disease' => 'มีโรคหัวใจ', 'bmi' => 'BMI',
    'hba1c' => 'HbA1c', 'glucose' => 'น้ำตาลในเลือด', 'is_female' => 'เพศหญิง', 'is_men' => 'เพศชาย', 'smoke_never' => 'ไม่เคยสูบบุหรี่',
    'smoke_ever' => 'เคยสูบบุหรี่', 'smoke_current' => 'สูบบุหรี่อยู่', 'height' => 'ส่วนสูง', 'weight' => 'น้ำหนัก', 'ap_hi' => 'ความดันตัวบน',
    'ap_lo' => 'ความดันตัวล่าง', 'smoke' => 'สูบบุหรี่', 'alco' => 'ดื่มแอลกอฮอล์', 'active' => 'ออกกำลังกาย', 'chol_normal' => 'คอเลสเตอรอลปกติ',
    'chol_above' => 'คอเลสเตอรอลสูงกว่าปกติ'];

layout_start('โมเดลประเมินความเสี่ยง', 'admin/models.php', ['crumb' => 'ข้อมูลหลัก']);
?>
<p class="muted prose">สมการถดถอยเชิงเส้น Y = ค่าคงที่ + Σ(สัมประสิทธิ์ × ตัวแปร) ถ้า Y มากกว่าเกณฑ์ถือว่าความเสี่ยงสูง ค่าสัมประสิทธิ์เก็บในฐานข้อมูล
  จึงออกโมเดลเวอร์ชันใหม่ได้โดยไม่ต้องแก้โค้ด ช่อง “ค่าเริ่มต้น” คือค่าที่ใช้เมื่อผู้ใช้ไม่ทราบค่านั้น</p>
<div>
<?php foreach ($models as $m): $coef = q('SELECT * FROM risk_model_coefficients WHERE model_id = ? ORDER BY ABS(coefficient) DESC', [$m['id']])->fetchAll(); ?>
  <section class="panel">
    <div class="panel-head"><h2><?= e($m['name_th']) ?></h2>
      <span class="tag tag-<?= $m['is_active'] ? 'normal' : 'none' ?>"><?= $m['is_active'] ? 'ใช้งาน' : 'ปิดใช้' ?></span></div>
    <dl class="meta" style="margin-bottom:1rem">
      <dt>เวอร์ชัน</dt><dd><?= e($m['version']) ?></dd>
      <dt>ค่าคงที่</dt><dd class="num"><?= rtrim(rtrim(number_format((float)$m['intercept'], 6), '0'), '.') ?></dd>
      <dt>เกณฑ์</dt><dd>Y &gt; <?= fmt_num((float)$m['threshold']) ?> = ความเสี่ยงสูง</dd>
      <dt>ถูกใช้ประเมิน</dt><dd><?= number_format((int)$m['uses']) ?> ครั้ง · ผลสูง <?= (int)$m['pct_high'] ?>%</dd>
    </dl>
    <div class="table-wrap"><table><thead><tr><th>ตัวแปร</th><th class="num">สัมประสิทธิ์</th><th class="num">ค่าเริ่มต้น</th></tr></thead>
      <tbody><?php foreach ($coef as $c): ?><tr><td><?= e($FEATURE_TH[$c['feature']] ?? $c['feature']) ?> <small class="muted"><?= e($c['feature']) ?></small></td>
        <td class="num"><?= rtrim(rtrim(number_format((float)$c['coefficient'], 8), '0'), '.') ?></td>
        <td class="num"><?= $c['default_value'] !== null ? fmt_num((float)$c['default_value']) : '—' ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
    <form method="post" style="margin-top:1rem" data-confirm="<?= $m['is_active'] ? 'ปิดใช้โมเดลนี้หรือไม่ ผู้ใช้จะประเมินด้วยโมเดลนี้ไม่ได้จนกว่าจะเปิดใหม่' : 'เปิดใช้โมเดลนี้หรือไม่' ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="model_id" value="<?= $m['id'] ?>">
      <button class="btn btn-sm <?= $m['is_active'] ? 'btn-danger' : 'btn-quiet' ?>" type="submit"><?= $m['is_active'] ? 'ปิดใช้โมเดล' : 'เปิดใช้โมเดล' ?></button></form>
  </section>
<?php endforeach; ?>
</div>
<?php layout_end();
