<?php
require __DIR__ . '/../inc/bootstrap.php';
$u = require_role('patient');
$metrics = chart_metrics();
$code = isset($metrics[$_GET['m'] ?? '']) ? $_GET['m'] : array_key_first($metrics);
$days = (int)($_GET['d'] ?? 30);
if (!in_array($days, [7, 30, 90, 365], true)) $days = 30;
$m = $metrics[$code];
$series = metric_series($u['id'], $code, $days);
$vals = array_column($series, 1);
$inRange = count(array_filter($vals, fn($v) => metric_status($m, $v) === 'normal'));

layout_start('แนวโน้มย้อนหลัง', 'patient/trends.php', ['charts' => true]);
?>
<nav class="tabs" aria-label="เลือกค่าสุขภาพ">
<?php foreach ($metrics as $c => $mm): ?>
  <a href="?m=<?= $c ?>&d=<?= $days ?>"<?= $c === $code ? ' aria-current="page"' : '' ?>><?= e($mm['name_th']) ?></a>
<?php endforeach; ?>
</nav>

<section class="panel">
  <div class="panel-head">
    <h2><?= e($m['name_th']) ?> <small class="muted">(<?= e($m['unit']) ?>)</small></h2>
    <div class="segmented" aria-label="ช่วงเวลา">
      <?php foreach ([7 => '7 วัน', 30 => '30 วัน', 90 => '90 วัน', 365 => '1 ปี'] as $d => $l): ?>
        <a href="?m=<?= $code ?>&d=<?= $d ?>"<?= $d === $days ? ' aria-current="true"' : '' ?>><?= $l ?></a>
      <?php endforeach; ?>
    </div>
  </div>
  <?php if (!$vals): ?>
    <div class="empty"><p>ยังไม่มีข้อมูล<?= e($m['name_th']) ?>ในช่วงนี้</p><a class="btn" href="<?= url('patient/record.php') ?>">บันทึกค่าสุขภาพ</a></div>
  <?php else: ?>
    <div class="kpis" style="margin-bottom:1rem">
      <div class="kpi"><span>ค่าเฉลี่ย</span><b class="reading-value"><?= fmt_num(array_sum($vals) / count($vals)) ?></b></div>
      <div class="kpi"><span>ต่ำสุด – สูงสุด</span><b class="reading-value"><?= fmt_num(min($vals)) ?>–<?= fmt_num(max($vals)) ?></b></div>
      <div class="kpi"><span>อยู่ในช่วงปกติ</span><b class="reading-value"><?= round($inRange / count($vals) * 100) ?>%</b></div>
      <div class="kpi"><span>จำนวนครั้งที่บันทึก</span><b class="reading-value"><?= count($vals) ?></b></div>
    </div>
    <div id="chart" class="chart" role="img" aria-label="กราฟ<?= e($m['name_th']) ?>ย้อนหลัง <?= $days ?> วัน"></div>
    <script>
      document.addEventListener('DOMContentLoaded', () => trendChart('chart', <?= json_encode(['name' => $m['name_th'], 'unit' => $m['unit'], 'min' => (float)$m['normal_min'], 'max' => (float)$m['normal_max'], 'data' => $series], JSON_UNESCAPED_UNICODE) ?>));
    </script>
    <p class="muted" style="margin-top:.75rem"><small>แถบสีเขียวคือช่วงค่าปกติ <?= fmt_num((float)$m['normal_min']) ?>–<?= fmt_num((float)$m['normal_max']) ?> <?= e($m['unit']) ?></small></p>
  <?php endif; ?>
</section>
<?php layout_end();
