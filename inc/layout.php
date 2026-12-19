<?php
// Page shell: sidebar grouped by module (ERP style), top bar, flash messages.

function nav_for(string $role): array
{
    $u = user();
    $count = fn(string $sql, array $p = []) => (int)q($sql, $p)->fetchColumn();
    return match ($role) {
        'patient' => [
            'สุขภาพของฉัน' => [
                ['patient/home.php', 'ภาพรวมวันนี้', 0],
                ['patient/record.php', 'บันทึกค่าสุขภาพ', 0],
                ['patient/trends.php', 'แนวโน้มย้อนหลัง', 0],
                ['patient/goals.php', 'เป้าหมายของฉัน', 0],
            ],
            'การรักษา' => [
                ['patient/appointments.php', 'นัดหมาย', $count("SELECT COUNT(*) FROM appointments WHERE patient_id = ? AND status = 'confirmed' AND starts_at BETWEEN NOW() AND NOW() + INTERVAL 2 DAY", [$u['id']])],
                ['patient/medications.php', 'ยาของฉัน', 0],
                ['patient/labs.php', 'ผลตรวจทางห้องแล็บ', 0],
                ['patient/advice.php', 'คำแนะนำจากแพทย์', unacknowledged_advice($u['id'])],
            ],
            'ประเมินความเสี่ยง' => [
                ['patient/risk.php?model=diabetes', 'โรคเบาหวาน', 0],
                ['patient/risk.php?model=cardio', 'โรคหัวใจและหลอดเลือด', 0],
            ],
        ],
        'doctor' => [
            'งานดูแลผู้ป่วย' => [
                ['doctor/patients.php', 'ผู้ป่วยในความดูแล', 0],
                ['doctor/alerts.php', 'การแจ้งเตือน', $count("SELECT COUNT(*) FROM alerts WHERE doctor_id = ? AND status = 'open'", [$u['id']])],
                ['doctor/schedule.php', 'ตารางนัดหมาย', $count("SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND status = 'requested'", [$u['id']])],
                ['doctor/labs.php', 'ผลแล็บที่รอผล', $count("SELECT COUNT(*) FROM lab_orders WHERE doctor_id = ? AND status = 'ordered'", [$u['id']])],
            ],
            'รายงาน' => [
                ['doctor/report.php', 'สถิติผู้ป่วยของฉัน', 0],
            ],
        ],
        'admin' => [
            'ระบบ' => [
                ['admin/home.php', 'ภาพรวมระบบ', 0],
                ['admin/users.php', 'ผู้ใช้งานและสิทธิ์', 0],
                ['admin/requests.php', 'คำขอเรื่องข้อมูลส่วนบุคคล', $count("SELECT COUNT(*) FROM data_requests WHERE status = 'pending'")],
                ['admin/audit.php', 'บันทึกการใช้งาน', 0],
            ],
            'ข้อมูลหลัก' => [
                ['admin/master.php?t=organizations', 'สถานพยาบาล', 0],
                ['admin/master.php?t=metric_types', 'ค่าสุขภาพและเกณฑ์ปกติ', 0],
                ['admin/master.php?t=lab_tests', 'รายการตรวจแล็บ', 0],
                ['admin/master.php?t=medications', 'รายการยา', 0],
                ['admin/models.php', 'โมเดลประเมินความเสี่ยง', 0],
            ],
            'ปฏิบัติการ' => [
                ['doctor/schedule.php', 'นัดหมายทั้งหมด', 0],
                ['doctor/patients.php', 'ผู้ป่วยทั้งหมด', 0],
                ['doctor/report.php', 'สถิติการดูแลผู้ป่วย', 0],
            ],
        ],
        default => [],
    } + ['บัญชี' => [['account.php', 'บัญชีและความเป็นส่วนตัว', 0]]];
}

function layout_start(string $title, string $active = '', array $opt = []): void
{
    $u = user();
    $roleTh = ['patient' => 'ผู้ใช้งาน', 'doctor' => 'แพทย์', 'admin' => 'ผู้ดูแลระบบ'][$u['role'] ?? ''] ?? '';
    ?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · Portfolio Health</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= url('assets/app.css') ?>">
<?php if (!empty($opt['charts'])): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/highcharts/11.4.0/highcharts.js" defer></script>
<?php endif; ?>
<script src="<?= url('assets/app.js') ?>" defer></script>
</head>
<body class="app">
<a class="skip" href="#main">ข้ามไปเนื้อหา</a>
<aside class="side" id="side">
  <a class="brand" href="<?= url(HOME_BY_ROLE[$u['role']]) ?>">
    <svg viewBox="0 0 40 16" aria-hidden="true"><polyline points="0,9 10,9 14,2 19,14 23,6 26,9 40,9"/></svg>
    Portfolio Health
  </a>
  <nav aria-label="เมนูหลัก">
  <?php foreach (nav_for($u['role']) as $group => $items): ?>
    <p class="nav-group"><?= e($group) ?></p>
    <ul>
    <?php foreach ($items as [$href, $label, $badge]): ?>
      <li><a href="<?= url($href) ?>"<?= $href === $active ? ' aria-current="page"' : '' ?>>
        <span><?= e($label) ?></span><?php if ($badge): ?><span class="badge"><?= $badge ?></span><?php endif; ?>
      </a></li>
    <?php endforeach; ?>
    </ul>
  <?php endforeach; ?>
  </nav>
  <div class="me">
    <span class="avatar" aria-hidden="true"><?= e(mb_substr($u['first_name'], 0, 1)) ?></span>
    <div><strong><?= e($u['first_name'] . ' ' . $u['last_name']) ?></strong><small><?= e($roleTh) ?></small></div>
    <a class="logout" href="<?= url('logout.php') ?>">ออกจากระบบ</a>
  </div>
</aside>
<div class="shell">
  <header class="top">
    <button class="menu-btn" type="button" aria-controls="side" aria-expanded="false">เมนู</button>
    <div>
      <?php if (!empty($opt['crumb'])): ?><p class="crumb"><?= $opt['crumb'] ?></p><?php endif; ?>
      <h1><?= e($title) ?></h1>
    </div>
    <?php if (!empty($opt['action'])): ?><div class="top-action"><?= $opt['action'] ?></div><?php endif; ?>
  </header>
  <main id="main">
  <?php foreach (take_flashes() as [$type, $msg]): ?>
    <div class="flash flash-<?= e($type) ?>" role="status"><?= e($msg) ?></div>
  <?php endforeach; ?>
<?php
}

function layout_end(): void
{
    ?>
  </main>
</div>
</body>
</html>
<?php
}

/** Minimal shell for public pages (landing, login, register). */
function public_start(string $title): void
{
    ?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · Portfolio Health</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= url('assets/app.css') ?>">
</head>
<body class="public">
<?php
}
