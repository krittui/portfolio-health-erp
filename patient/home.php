<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_role('patient');
$id = $u['id'];

$latest = latest_values($id);
$risks = latest_risks($id);
$notes = q("SELECT n.*, CONCAT(d.first_name, ' ', d.last_name) AS doctor FROM care_notes n JOIN users d ON d.id = n.doctor_id
             WHERE n.patient_id = ? ORDER BY n.created_at DESC LIMIT 3", [$id])->fetchAll();
$nextAppt = appointments_for('patient_id', $id, "a.starts_at >= NOW() AND a.status IN ('requested','confirmed')")[0] ?? null;
$meds = q("SELECT m.name, m.strength, p.times_per_day,
                  COALESCE((SELECT doses_taken FROM medication_intakes WHERE prescription_id = p.id AND taken_on = CURDATE()), 0) today
             FROM prescriptions p JOIN medications m ON m.id = p.medication_id WHERE p.patient_id = ? AND p.status = 'active'", [$id])->fetchAll();
$doctors = q("SELECT CONCAT(d.first_name, ' ', d.last_name) AS name FROM care_assignments ca JOIN users d ON d.id = ca.doctor_id
               WHERE ca.patient_id = ? AND ca.ended_at IS NULL", [$id])->fetchAll(PDO::FETCH_COLUMN);
$shares = has_consent($id, 'share_doctor');
$lastAt = $latest ? max(array_column($latest, 'at')) : null;
$recordedToday = $lastAt && date('Y-m-d', strtotime($lastAt)) === date('Y-m-d');

layout_start('สวัสดี คุณ' . $u['first_name'], 'patient/home.php', [
    'action' => '<a class="btn" href="' . url('patient/record.php') . '">' . ($recordedToday ? 'บันทึกเพิ่ม' : 'บันทึกค่าวันนี้') . '</a>',
]);
?>
<p class="muted" style="margin-top:-.5rem">
  <?= $lastAt ? 'บันทึกล่าสุด ' . thai_date($lastAt, true) : 'ยังไม่มีการบันทึก' ?>
  <?php if ($doctors && $shares): ?> · แพทย์ผู้ดูแล: <?= e(implode(', ', $doctors)) ?><?php endif; ?>
</p>

<?php if ($doctors && !$shares): ?>
  <div class="flash flash-info">คุณยังไม่ได้ยินยอมให้แพทย์ผู้ดูแลเห็นข้อมูล แพทย์จึงยังดูค่าสุขภาพของคุณไม่ได้ · <a href="<?= url('account.php') ?>">จัดการความยินยอม</a></div>
<?php endif; ?>

<?php if (!$latest): ?>
  <div class="panel empty">
    <h2>เริ่มจากบันทึกค่าสุขภาพครั้งแรก</h2>
    <p>ใช้เวลาประมาณ 1 นาที กรอกเฉพาะค่าที่คุณวัดได้วันนี้ ช่องที่ไม่มีข้อมูลเว้นว่างได้</p>
    <a class="btn" href="<?= url('patient/record.php') ?>">บันทึกค่าสุขภาพ</a>
  </div>
<?php else: ?>
  <section class="vitals" aria-label="ค่าสุขภาพล่าสุดเทียบช่วงปกติ">
  <?php foreach (chart_metrics() as $code => $m):
      $v = $latest[$code]['value'] ?? null; $st = metric_status($m, $v); $value = fmt_num($v); ?>
    <a class="vital" data-status="<?= $st ?>" href="<?= url('patient/trends.php?m=' . $code) ?>">
      <span class="vital-name"><?= e($m['name_th']) ?><small>ช่วงปกติ <?= fmt_num((float)$m['normal_min']) ?>–<?= fmt_num((float)$m['normal_max']) ?> <?= e($m['unit']) ?></small></span>
      <span><span class="reading-value"><?= $value ?></span><span class="reading-unit"><?= e($m['unit']) ?></span></span>
      <?= sparkline(metric_series($id, $code, 30), $m) ?>
      <span class="tag tag-<?= $st ?>"><?= STATUS_TH[$st] ?></span>
    </a>
  <?php endforeach; ?>
  </section>
<?php endif; ?>

<div class="grid-2">
  <section class="panel">
    <div class="panel-head"><h2>นัดหมายถัดไป</h2><a href="<?= url('patient/appointments.php') ?>">ดูทั้งหมด</a></div>
    <?php if ($nextAppt): ?>
      <p style="margin:0"><strong><?= thai_date($nextAppt['starts_at'], true) ?> น.</strong> <span class="tag tag-<?= APPT_TAG[$nextAppt['status']] ?>"><?= APPT_STATUS[$nextAppt['status']] ?></span><br>
        <?= e($nextAppt['reason']) ?> · <?= e($nextAppt['doctor']) ?> · <?= CHANNEL_TH[$nextAppt['channel']] ?></p>
    <?php else: ?><p class="muted" style="margin:0">ไม่มีนัดหมาย · <a href="<?= url('patient/appointments.php') ?>">ขอนัดแพทย์</a></p><?php endif; ?>
  </section>
  <section class="panel">
    <div class="panel-head"><h2>ยาวันนี้</h2><a href="<?= url('patient/medications.php') ?>">บันทึกการกินยา</a></div>
    <?php if (!$meds): ?><p class="muted" style="margin:0">ไม่มียาที่ต้องกิน</p><?php else: ?>
      <ul class="notes"><?php foreach ($meds as $m): ?>
        <li><?= e($m['name'] . ' ' . $m['strength']) ?> <span class="tag tag-<?= $m['today'] >= $m['times_per_day'] ? 'normal' : 'low' ?>"><?= (int)$m['today'] ?>/<?= (int)$m['times_per_day'] ?></span></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>
  </section>
</div>

<div class="grid-2">
  <section class="panel">
    <div class="panel-head"><h2>ความเสี่ยงล่าสุด</h2></div>
    <div class="stack">
    <?php foreach (['diabetes' => 'โรคเบาหวาน', 'cardio' => 'โรคหัวใจและหลอดเลือด'] as $code => $name): $r = $risks[$code] ?? null; ?>
      <div class="risk-card" data-level="<?= $r['risk_level'] ?? 'none' ?>">
        <h3><?= $name ?></h3>
        <?php if ($r): ?>
          <p style="margin:0">ผล: <span class="tag tag-<?= $r['risk_level'] ?>-risk"><?= $r['risk_level'] === 'high' ? 'ความเสี่ยงสูง' : 'ความเสี่ยงต่ำ' ?></span>
            <small class="muted">ประเมินเมื่อ <?= thai_date($r['assessed_at']) ?></small></p>
        <?php else: ?><p class="muted" style="margin:0">ยังไม่เคยประเมิน</p><?php endif; ?>
        <a href="<?= url('patient/risk.php?model=' . $code) ?>"><?= $r ? 'ประเมินอีกครั้ง' : 'เริ่มประเมิน' ?></a>
      </div>
    <?php endforeach; ?>
    </div>
  </section>

  <section class="panel">
    <div class="panel-head"><h2>คำแนะนำล่าสุดจากแพทย์</h2><a href="<?= url('patient/advice.php') ?>">ดูทั้งหมด</a></div>
    <?php if (!$notes): ?>
      <p class="muted">ยังไม่มีคำแนะนำ เมื่อแพทย์ผู้ดูแลเขียนคำแนะนำให้คุณ จะแสดงที่นี่</p>
    <?php else: ?>
      <ul class="notes"><?php foreach ($notes as $n): ?>
        <li class="<?= $n['acknowledged_at'] ? '' : 'unread' ?>"><?= nl2br(e($n['body'])) ?><br>
          <small class="muted"><?= ADVICE_TOPIC_TH[$n['topic']] ?> · <?= e($n['doctor']) ?> · <?= thai_date($n['created_at'], true) ?><?= $n['acknowledged_at'] ? '' : ' · ยังไม่รับทราบ' ?></small></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>
  </section>
</div>
<?php layout_end();
