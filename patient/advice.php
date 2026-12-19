<?php
// One-way advice from the care team. Patients acknowledge it; there is deliberately no reply/chat.
require __DIR__ . '/../inc/bootstrap.php';
$u = require_role('patient');
$id = (int)$u['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $nid = $_POST['note_id'] ?? 'all';
    if ($nid === 'all') q('UPDATE care_notes SET acknowledged_at = NOW() WHERE patient_id = ? AND acknowledged_at IS NULL', [$id]);
    else q('UPDATE care_notes SET acknowledged_at = NOW() WHERE id = ? AND patient_id = ? AND acknowledged_at IS NULL', [(int)$nid, $id]);
    flash('ok', 'รับทราบคำแนะนำแล้ว');
    redirect('patient/advice.php');
}

$topic = isset(ADVICE_TOPIC_TH[$_GET['topic'] ?? '']) ? $_GET['topic'] : '';
$notes = q("SELECT n.*, CONCAT(d.first_name, ' ', d.last_name) doctor FROM care_notes n JOIN users d ON d.id = n.doctor_id
             WHERE n.patient_id = ?" . ($topic ? ' AND n.topic = ?' : '') . ' ORDER BY n.acknowledged_at IS NULL DESC, n.created_at DESC',
           $topic ? [$id, $topic] : [$id])->fetchAll();
$pending = unacknowledged_advice($id);

layout_start('คำแนะนำจากแพทย์', 'patient/advice.php', [
    'action' => $pending ? '<form method="post">' . csrf_field() . '<button class="btn btn-quiet" type="submit">รับทราบทั้งหมด (' . $pending . ')</button></form>' : '',
]);
?>
<?php if (!has_consent($id, 'share_doctor')): ?>
  <div class="flash flash-info">คุณถอนความยินยอมให้แพทย์เห็นข้อมูลแล้ว แพทย์จะเขียนคำแนะนำใหม่ไม่ได้ เปิดใหม่ได้ที่ <a href="<?= url('account.php') ?>">บัญชีและความเป็นส่วนตัว</a></div>
<?php endif; ?>

<nav class="segmented" aria-label="กรองตามหัวข้อ">
  <a href="?"<?= $topic === '' ? ' aria-current="true"' : '' ?>>ทั้งหมด</a>
  <?php foreach (ADVICE_TOPIC_TH as $k => $l): ?><a href="?topic=<?= $k ?>"<?= $topic === $k ? ' aria-current="true"' : '' ?>><?= $l ?></a><?php endforeach; ?>
</nav>

<section class="panel" style="margin-top:1rem">
  <?php if (!$notes): ?>
    <p class="muted">ยังไม่มีคำแนะนำ<?= $topic ? 'ในหัวข้อนี้' : '' ?> แพทย์ผู้ดูแลจะเขียนให้หลังดูข้อมูลสุขภาพหรือหลังพบแพทย์</p>
  <?php else: ?>
  <ul class="notes"><?php foreach ($notes as $n): ?>
    <li class="<?= $n['acknowledged_at'] ? '' : 'unread' ?>">
      <span class="tag tag-none"><?= ADVICE_TOPIC_TH[$n['topic']] ?></span> <?= nl2br(e($n['body'])) ?><br>
      <small class="muted"><?= e($n['doctor']) ?> · <?= thai_date($n['created_at'], true) ?>
        <?= $n['acknowledged_at'] ? ' · รับทราบแล้ว' : '' ?></small>
      <?php if (!$n['acknowledged_at']): ?>
        <form method="post" style="margin-top:.5rem"><?= csrf_field() ?><input type="hidden" name="note_id" value="<?= $n['id'] ?>">
          <button class="btn btn-sm" type="submit">รับทราบ</button></form>
      <?php endif; ?>
    </li>
  <?php endforeach; ?></ul>
  <?php endif; ?>
</section>

<p class="muted"><small>หน้านี้ใช้รับคำแนะนำอย่างเดียว ตอบกลับไม่ได้ ถ้ามีคำถาม <a href="<?= url('patient/appointments.php') ?>">ขอนัดแพทย์</a> แล้วเขียนคำถามไว้ในช่องเหตุผล
  · อาการฉุกเฉินโทร 1669</small></p>
<?php layout_end();
