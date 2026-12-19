<?php
// Generates database/seed.sql (demo data). Run: php database/make_seed.php
// Every demo account uses the password: demo1234  (change it before real use)
mt_srand(2026);
$hash = password_hash('demo1234', PASSWORD_DEFAULT);
$q = fn($s) => $s === null ? 'NULL' : "'" . str_replace("'", "''", (string)$s) . "'";
$r = fn(float $a, float $b) => $a + mt_rand() / mt_getrandmax() * ($b - $a);   // uniform float
$days = fn(int $d, int $h = 9, int $m = 0) => "DATE_SUB(CURDATE(), INTERVAL $d DAY) + INTERVAL " . ($h * 60 + $m) . " MINUTE";
$fdays = fn(int $d, int $h = 9, int $m = 0) => "DATE_ADD(CURDATE(), INTERVAL $d DAY) + INTERVAL " . ($h * 60 + $m) . " MINUTE";
$out = ["SET NAMES utf8mb4;"];
$insert = function (string $table, array $cols, array $rows) use (&$out) {
    foreach (array_chunk($rows, 300) as $chunk) {
        $out[] = "INSERT INTO $table (" . implode(',', $cols) . ") VALUES\n" . implode(",\n", array_map(fn($r) => '(' . implode(',', $r) . ')', $chunk)) . ';';
    }
};

// ---------- Master data ----------
$out[] = "INSERT INTO roles VALUES (1,'patient','ผู้ใช้งาน'),(2,'doctor','แพทย์'),(3,'admin','ผู้ดูแลระบบ');";
$insert('organizations', ['id', 'name', 'type'], [
    [1, $q('Portfolio Health (แพลตฟอร์ม)'), "'platform'"],
    [2, $q('คลินิกเวชศาสตร์ป้องกัน สามย่าน'), "'clinic'"],
    [3, $q('โรงพยาบาลจุฬาฯ แผนกอายุรกรรม'), "'hospital'"],
    [4, $q('คลินิกเบาหวานและต่อมไร้ท่อ บางรัก'), "'clinic'"],
]);

$metrics = [ // code, name, unit, normal min/max, input min/max, derived
    ['weight', 'น้ำหนัก', 'กก.', null, null, 20, 300, 0],
    ['height', 'ส่วนสูง', 'ซม.', null, null, 80, 230, 0],
    ['bmi', 'ดัชนีมวลกาย (BMI)', 'กก./ม²', 18.5, 22.9, 10, 70, 1],
    ['systolic', 'ความดันตัวบน', 'มม.ปรอท', 90, 120, 60, 260, 0],
    ['diastolic', 'ความดันตัวล่าง', 'มม.ปรอท', 60, 80, 30, 160, 0],
    ['heart_rate', 'อัตราการเต้นหัวใจ', 'ครั้ง/นาที', 60, 100, 30, 220, 0],
    ['sleep_hours', 'ชั่วโมงการนอน', 'ชม.', 7, 9, 0, 24, 0],
    ['exercise_min', 'เวลาออกกำลังกาย', 'นาที', 30, 120, 0, 600, 0],
    ['blood_sugar', 'ระดับน้ำตาลในเลือด', 'มก./ดล.', 70, 100, 20, 600, 0],
    ['steps', 'จำนวนก้าวเดิน', 'ก้าว', 7000, 15000, 0, 80000, 0],
    ['water_l', 'ปริมาณน้ำดื่ม', 'ลิตร', 1.5, 3.5, 0, 10, 0],
    ['stress', 'ระดับความเครียด (1–10)', 'คะแนน', 1, 4, 1, 10, 0],
];
$rows = [];
foreach ($metrics as $i => $m) {
    $rows[] = [$i + 1, $q($m[0]), $q($m[1]), $q($m[2]), $m[3] ?? 'NULL', $m[4] ?? 'NULL', $m[5], $m[6], $m[7], $i + 1];
}
$insert('metric_types', ['id', 'code', 'name_th', 'unit', 'normal_min', 'normal_max', 'input_min', 'input_max', 'is_derived', 'sort_order'], $rows);
$mid = array_combine(array_column($metrics, 0), range(1, count($metrics)));

$labTests = [ // code, name, unit, min, max
    ['hba1c', 'น้ำตาลสะสม (HbA1c)', '%', 4.0, 5.6],
    ['fbs', 'น้ำตาลขณะอดอาหาร (FBS)', 'มก./ดล.', 70, 99],
    ['chol', 'คอเลสเตอรอลรวม', 'มก./ดล.', 0, 200],
    ['ldl', 'ไขมันเลว (LDL)', 'มก./ดล.', 0, 130],
    ['hdl', 'ไขมันดี (HDL)', 'มก./ดล.', 40, 100],
    ['tg', 'ไตรกลีเซอไรด์', 'มก./ดล.', 0, 150],
    ['creatinine', 'ครีเอตินิน (การทำงานของไต)', 'มก./ดล.', 0.6, 1.2],
    ['alt', 'เอนไซม์ตับ (ALT)', 'U/L', 7, 40],
];
$insert('lab_tests', ['id', 'code', 'name_th', 'unit', 'normal_min', 'normal_max'],
    array_map(fn($t, $i) => [$i + 1, $q($t[0]), $q($t[1]), $q($t[2]), $t[3], $t[4]], $labTests, array_keys($labTests)));
$lid = array_combine(array_column($labTests, 0), range(1, count($labTests)));

$meds = [ // name, strength, form, purpose
    ['Metformin', '500 mg', 'tablet', 'ลดระดับน้ำตาลในเลือด'],
    ['Glipizide', '5 mg', 'tablet', 'กระตุ้นการหลั่งอินซูลิน'],
    ['Amlodipine', '5 mg', 'tablet', 'ลดความดันโลหิต'],
    ['Losartan', '50 mg', 'tablet', 'ลดความดันโลหิต ปกป้องไต'],
    ['Atorvastatin', '20 mg', 'tablet', 'ลดไขมันในเลือด'],
    ['Simvastatin', '20 mg', 'tablet', 'ลดไขมันในเลือด'],
    ['Aspirin', '81 mg', 'tablet', 'ป้องกันลิ่มเลือด'],
    ['Insulin glargine', '100 U/mL', 'injection', 'อินซูลินออกฤทธิ์ยาว'],
    ['Vitamin D3', '1000 IU', 'capsule', 'เสริมวิตามินดี'],
    ['Melatonin', '3 mg', 'tablet', 'ช่วยการนอนหลับ'],
];
$insert('medications', ['id', 'name', 'strength', 'form', 'purpose_th'],
    array_map(fn($m, $i) => [$i + 1, $q($m[0]), $q($m[1]), $q($m[2]), $q($m[3])], $meds, array_keys($meds)));
$medId = array_combine(array_column($meds, 0), range(1, count($meds)));

$out[] = "INSERT INTO risk_models (id,code,name_th,version,intercept,threshold) VALUES
(1,'diabetes','ความเสี่ยงโรคเบาหวาน','LR-2026.1',-2.717346825,0),
(2,'cardio','ความเสี่ยงโรคหัวใจและหลอดเลือด','LR-2026.1',-1.174050009,0);";
$coef = [
    1 => ['age' => [0.002671055, null], 'hypertension' => [0.190247991, null], 'heart_disease' => [0.233167359, null],
          'bmi' => [0.008294436, null], 'hba1c' => [0.162392957, 5.527507], 'glucose' => [0.004542953, 138.05806],
          'is_female' => [-0.027236264, null], 'smoke_never' => [0.020288568, null], 'smoke_ever' => [0.038175838, null],
          'smoke_current' => [0.020171556, null]],
    2 => ['age_days' => [0.0000805506, null], 'height' => [-0.004566885, null], 'weight' => [0.010624988, null],
          'ap_hi' => [0.00026585, 128.8172857], 'ap_lo' => [0.00027126, 96.63041429], 'smoke' => [-0.044497736, null],
          'alco' => [-0.057488336, null], 'active' => [-0.082227334, null], 'is_men' => [-0.040271705, null],
          'chol_normal' => [-0.484294266, null], 'chol_above' => [-0.229735341, null]],
];
$intercept = [1 => -2.717346825, 2 => -1.174050009];
$rows = [];
foreach ($coef as $model => $fs) foreach ($fs as $f => [$c, $d]) $rows[] = [$model, $q($f), $c, $d ?? 'NULL'];
$insert('risk_model_coefficients', ['model_id', 'feature', 'coefficient', 'default_value'], $rows);
$predict = function (int $model, array $x) use ($coef, $intercept) {
    $y = $intercept[$model];
    foreach ($coef[$model] as $f => [$c, $d]) $y += $c * ($x[$f] ?? $d ?? 0);
    return $y;
};

$out[] = "INSERT INTO consent_purposes (code,name_th,description,is_required,version) VALUES
('service','เก็บและประมวลผลข้อมูลสุขภาพเพื่อให้บริการ','เก็บค่าสุขภาพที่คุณบันทึก แสดงกราฟ และคำนวณความเสี่ยงให้คุณ จำเป็นต่อการใช้งานบัญชี',1,'1.0'),
('share_doctor','เปิดเผยข้อมูลสุขภาพให้แพทย์ผู้ดูแล','แพทย์ที่ได้รับมอบหมายให้ดูแลคุณจะเห็นค่าสุขภาพ ผลตรวจ ยา และนัดหมาย และส่งข้อความถึงคุณได้ ถอนได้ทุกเมื่อ',0,'1.0'),
('research','ใช้ข้อมูลแบบไม่ระบุตัวตนเพื่อสถิติภาพรวม','ข้อมูลของคุณถูกรวมเป็นตัวเลขสถิติโดยไม่มีชื่อหรือข้อมูลที่ระบุตัวคุณได้ ถอนได้ทุกเมื่อ',0,'1.0');";

// ---------- People ----------
$staff = [ // id, role, org, username, first, last, gender, birth
    [1, 3, 1, 'admin', 'ศิริพร', 'ผู้ดูแล', 'female', '1990-05-02'],
    [2, 2, 2, 'dr.anan', 'อนันต์', 'วงศ์แพทย์', 'male', '1982-11-14'],
    [3, 2, 3, 'dr.pim', 'พิมพ์ชนก', 'รักษ์สุข', 'female', '1987-03-09'],
    [4, 2, 4, 'dr.wichai', 'วิชัย', 'ศรีสวัสดิ์', 'male', '1976-06-23'],
    [5, 3, 1, 'admin2', 'ธนพล', 'ระบบดี', 'male', '1994-10-10'],
];
// Lifestyle profiles drive every generated value: base values + daily trend + noise
$P = [ // name => [weight, height, sys, dia, hr, sleep, exercise, sugar, steps, water, stress, trend]
    'healthy'   => [60, 168, 112, 72, 66, 7.6, 50, 88, 9500, 2.4, 3, 0],
    'office'    => [76, 172, 126, 83, 78, 5.8, 15, 102, 4200, 1.4, 6, 0],
    'prediab'   => [82, 165, 132, 86, 80, 6.3, 12, 118, 4800, 1.5, 5, 0],
    'diabetic'  => [88, 166, 138, 88, 84, 6.0, 10, 162, 3800, 1.6, 6, 0],
    'hyperten'  => [84, 170, 152, 96, 86, 6.1, 15, 104, 5200, 1.7, 7, 0],
    'improving' => [92, 174, 140, 90, 84, 6.0, 10, 126, 4000, 1.4, 6, 1],   // drifts toward healthy
    'worsening' => [70, 160, 118, 76, 74, 7.2, 35, 96, 7800, 2.2, 4, -1],   // drifts toward risky
    'athlete'   => [64, 178, 110, 68, 56, 8.0, 90, 84, 14000, 3.0, 2, 0],
    'elderly'   => [66, 158, 144, 84, 76, 6.6, 25, 112, 5200, 1.5, 4, 0],
];
$patients = [ // id, username, first, last, gender, birth, profile, doctors[], smoking, alco, chol, ht, hd, recordsPerWeek
    [10, 'somchai', 'สมชาย', 'ใจดี', 'male', '1993-07-21', 'office', [2], 'never', 1, 'above_normal', 0, 0, 6],
    [11, 'somsri', 'สมศรี', 'มีสุข', 'female', '1981-01-30', 'prediab', [2, 4], 'never', 0, 'above_normal', 0, 0, 5],
    [12, 'krit', 'กฤต', 'สายลม', 'male', '2003-09-12', 'healthy', [3], 'never', 0, 'normal', 0, 0, 4],
    [13, 'nida', 'นิดา', 'แก้วใส', 'female', '1998-12-05', 'athlete', [3], 'never', 0, 'normal', 0, 0, 6],
    [14, 'prasert', 'ประเสริฐ', 'ทองคำ', 'male', '1966-04-18', 'diabetic', [2, 4], 'ever', 1, 'well_above', 1, 0, 6],
    [15, 'mali', 'มะลิ', 'ดอกไม้', 'female', '1975-08-27', 'hyperten', [3], 'never', 0, 'above_normal', 1, 0, 5],
    [16, 'boonmee', 'บุญมี', 'รุ่งเรือง', 'male', '1958-02-11', 'elderly', [2], 'current', 0, 'above_normal', 1, 1, 4],
    [17, 'pranee', 'ปราณี', 'ศรีงาม', 'female', '1962-05-30', 'diabetic', [4], 'never', 0, 'well_above', 1, 0, 6],
    [18, 'tanawat', 'ธนวัฒน์', 'มั่นคง', 'male', '1988-11-02', 'improving', [2], 'ever', 1, 'above_normal', 0, 0, 7],
    [19, 'kanokwan', 'กนกวรรณ', 'พรหมมา', 'female', '1995-03-17', 'worsening', [3], 'never', 0, 'normal', 0, 0, 5],
    [20, 'surachai', 'สุรชัย', 'เพชรรัตน์', 'male', '1979-09-09', 'hyperten', [2, 3], 'current', 1, 'above_normal', 1, 0, 3],
    [21, 'jintana', 'จินตนา', 'บุญส่ง', 'female', '1970-07-14', 'prediab', [4], 'never', 0, 'above_normal', 0, 0, 5],
    [22, 'anucha', 'อนุชา', 'แสงทอง', 'male', '2000-01-25', 'office', [3], 'current', 1, 'normal', 0, 0, 2],
    [23, 'wanida', 'วนิดา', 'ใจงาม', 'female', '1984-06-06', 'healthy', [2], 'never', 0, 'normal', 0, 0, 4],
    [24, 'chatchai', 'ฉัตรชัย', 'วงศ์ใหญ่', 'male', '1968-12-19', 'diabetic', [4], 'ever', 0, 'above_normal', 1, 1, 5],
    [25, 'ratana', 'รัตนา', 'สุขสม', 'female', '1990-04-03', 'improving', [3], 'never', 0, 'above_normal', 0, 0, 6],
    [26, 'kittipong', 'กิตติพงษ์', 'ศักดิ์ดี', 'male', '1985-08-28', 'worsening', [2], 'current', 1, 'above_normal', 0, 0, 4],
    [27, 'supaporn', 'สุภาพร', 'นาคสวัสดิ์', 'female', '1955-10-21', 'elderly', [4], 'never', 0, 'above_normal', 1, 0, 3],
    [28, 'nattapong', 'ณัฐพงศ์', 'อินทร์แก้ว', 'male', '1997-05-15', 'athlete', [3], 'never', 1, 'normal', 0, 0, 7],
    [29, 'orawan', 'อรวรรณ', 'คงเจริญ', 'female', '1978-02-08', 'hyperten', [2], 'never', 0, 'above_normal', 1, 0, 4],
    [30, 'somkiat', 'สมเกียรติ', 'ทวีศักดิ์', 'male', '1972-03-29', 'prediab', [4], 'ever', 1, 'above_normal', 0, 0, 3],
    [31, 'pimchanok', 'พิมพ์ชนก', 'วัฒนา', 'female', '2001-11-11', 'healthy', [], 'never', 0, 'normal', 0, 0, 3],
    [32, 'yuttana', 'ยุทธนา', 'พึ่งบุญ', 'male', '1964-07-07', 'diabetic', [2], 'current', 1, 'well_above', 1, 1, 2],
    [33, 'arisa', 'อริสา', 'ชัยมงคล', 'female', '1992-09-30', 'office', [3], 'never', 0, 'normal', 0, 0, 5],
];
$rows = [];
foreach ($staff as $u) {
    $rows[] = [$u[0], $u[1], $u[2], $q($u[3]), $q($u[3] . '@demo.health'), $q($hash), $q($u[4]), $q($u[5]), $q($u[6]), $q($u[7]), "NOW() - INTERVAL 120 DAY", "NOW() - INTERVAL 120 DAY", "NOW() - INTERVAL " . mt_rand(0, 3) . " DAY"];
}
foreach ($patients as $p) {
    $joined = mt_rand(95, 140);
    $rows[] = [$p[0], 1, 'NULL', $q($p[1]), $q($p[1] . '@demo.health'), $q($hash), $q($p[2]), $q($p[3]), $q($p[4]), $q($p[5]), "NOW() - INTERVAL $joined DAY", "NOW() - INTERVAL $joined DAY", "NOW() - INTERVAL " . mt_rand(0, 9) . " DAY"];
}
$insert('users', ['id', 'role_id', 'organization_id', 'username', 'email', 'password_hash', 'first_name', 'last_name', 'gender', 'birth_date', 'created_at', 'pdpa_consent_at', 'last_login_at'], $rows);

// Consents: everyone has service; most share with doctor; about half allow research
$rows = [];
$withdrawn = ['anucha', 'pimchanok']; // show the "no consent" state for doctors
foreach ($staff as $u) $rows[] = [$u[0], "'service'", "'1.0'", "NOW() - INTERVAL 120 DAY", 'NULL'];
foreach ($patients as $p) {
    $rows[] = [$p[0], "'service'", "'1.0'", "NOW() - INTERVAL 100 DAY", 'NULL'];
    $rows[] = [$p[0], "'share_doctor'", "'1.0'", "NOW() - INTERVAL 100 DAY", in_array($p[1], $withdrawn, true) ? "NOW() - INTERVAL 12 DAY" : 'NULL'];
    if ($p[0] % 3 !== 0) $rows[] = [$p[0], "'research'", "'1.0'", "NOW() - INTERVAL 100 DAY", 'NULL'];
}
$insert('consents', ['user_id', 'purpose_code', 'version', 'granted_at', 'withdrawn_at'], $rows);

$rows = [];
foreach ($patients as $p) foreach ($p[7] as $d) $rows[] = [$p[0], $d, "NOW() - INTERVAL " . mt_rand(60, 95) . " DAY"];
$insert('care_assignments', ['patient_id', 'doctor_id', 'assigned_at'], $rows);
$orgOf = [2 => 2, 3 => 3, 4 => 4];

// ---------- Health records: 90 days ----------
$recRows = []; $valRows = []; $recId = 0; $latest = [];
foreach ($patients as $p) {
    [$w, $h, $sys, $dia, $hr, $sl, $ex, $su, $st, $wa, $sr, $trend] = $P[$p[6]];
    $age = (int)date('Y') - (int)substr($p[5], 0, 4);
    for ($d = 89; $d >= 0; $d--) {
        if (mt_rand(1, 7) > $p[13] && $d > 0) continue;
        $recId++;
        $t = (89 - $d) / 89 * $trend;   // -1..1 over 90 days
        $recRows[] = [$recId, $p[0], $days($d, mt_rand(6, 22), mt_rand(0, 59)), mt_rand(1, 10) > 8 ? "'device'" : "'manual'", $p[0]];
        $weight = round($w - $t * 6 + $r(-0.6, 0.6), 1);
        $weekend = in_array(date('N', strtotime("-$d day")), ['6', '7'], true);
        $v = [
            'weight' => $weight, 'height' => $h, 'bmi' => round($weight / (($h / 100) ** 2), 2),
            'systolic' => round($sys - $t * 14 + $r(-7, 7)), 'diastolic' => round($dia - $t * 8 + $r(-5, 5)),
            'heart_rate' => round($hr - $t * 6 + $r(-6, 6)),
            'sleep_hours' => round(max(3, min(11, $sl + $t * 1.2 + ($weekend ? 0.8 : 0) + $r(-1, 1))), 1),
            'exercise_min' => max(0, round($ex + $t * 25 + ($weekend ? 15 : 0) + $r(-15, 20))),
            'blood_sugar' => round($su - $t * 18 + $r(-10, 12)),
            'steps' => max(300, round($st + $t * 3000 + ($weekend ? 1500 : 0) + $r(-1800, 1800), -1)),
            'water_l' => round(max(0.4, $wa + $r(-0.5, 0.5)), 1),
            'stress' => max(1, min(10, round($sr - $t * 2 + ($weekend ? -1 : 0) + $r(-1.4, 1.4)))),
        ];
        if (mt_rand(1, 10) > 7) unset($v['blood_sugar']);          // not everyone checks sugar daily
        if (mt_rand(1, 10) > 8) unset($v['water_l'], $v['stress']);
        foreach ($v as $code => $val) $valRows[] = [$recId, $mid[$code], $val];
        $latest[$p[0]] = $v + ($latest[$p[0]] ?? []) + ['age' => $age];
    }
}
$insert('health_records', ['id', 'patient_id', 'recorded_at', 'source', 'created_by'], $recRows);
$insert('health_record_values', ['record_id', 'metric_type_id', 'value'], $valRows);

// ---------- Labs: an order every ~30 days for patients under care ----------
$orderRows = []; $resRows = []; $oid = 0; $lastLab = [];
foreach ($patients as $p) {
    if (!$p[7]) continue;
    $base = $P[$p[6]];
    $hba = ['healthy' => 5.2, 'athlete' => 5.0, 'office' => 5.6, 'prediab' => 6.1, 'diabetic' => 7.8, 'hyperten' => 5.7, 'improving' => 6.4, 'worsening' => 5.5, 'elderly' => 6.0][$p[6]];
    $cholBase = ['normal' => 175, 'above_normal' => 225, 'well_above' => 265][$p[10]];
    foreach ([84, 54, 24] as $k => $d) {
        if (mt_rand(1, 10) > 8 && $d !== 24) continue;
        $oid++;
        $doc = $p[7][0];
        $orderRows[] = [$oid, $p[0], $doc, $orgOf[$doc], $days($d + 2, 10), $days($d, 8, 30), "'resulted'", 'NULL'];
        $tr = $base[11] * $k * 0.5;
        $vals = [
            'hba1c' => round($hba - $tr * 0.4 + $r(-0.2, 0.2), 1), 'fbs' => round($base[7] - 4 - $tr * 8 + $r(-6, 6)),
            'chol' => round($cholBase - $tr * 12 + $r(-10, 10)), 'ldl' => round($cholBase * 0.62 - $tr * 10 + $r(-8, 8)),
            'hdl' => round(($p[4] === 'female' ? 55 : 45) + $r(-6, 6)), 'tg' => round($cholBase * 0.7 + $r(-20, 30)),
            'creatinine' => round(($p[4] === 'female' ? 0.8 : 1.0) + ($p[6] === 'diabetic' ? 0.25 : 0) + $r(-0.1, 0.1), 2),
            'alt' => round(24 + ($base[0] > 80 ? 14 : 0) + $r(-6, 8)),
        ];
        foreach ($vals as $c => $v) $resRows[] = [$oid, $lid[$c], $v];
        $lastLab[$p[0]] = $vals;
    }
    if (mt_rand(1, 3) === 1) { // a pending order
        $oid++;
        $orderRows[] = [$oid, $p[0], $p[7][0], $orgOf[$p[7][0]], $days(2, 11), 'NULL', "'ordered'", $q('นัดเจาะเลือดตอนเช้า งดอาหาร 8 ชั่วโมง')];
    }
}
$insert('lab_orders', ['id', 'patient_id', 'doctor_id', 'organization_id', 'ordered_at', 'collected_at', 'status', 'note'], $orderRows);
$insert('lab_results', ['order_id', 'lab_test_id', 'value'], $resRows);

// ---------- Prescriptions + intake log (adherence 60–98%) ----------
$plan = [
    'diabetic' => [['Metformin', '1 เม็ด', 2, 'หลังอาหารเช้าและเย็น'], ['Atorvastatin', '1 เม็ด', 1, 'ก่อนนอน'], ['Glipizide', '1 เม็ด', 1, 'ก่อนอาหารเช้า 30 นาที']],
    'hyperten' => [['Amlodipine', '1 เม็ด', 1, 'หลังอาหารเช้า'], ['Losartan', '1 เม็ด', 1, 'หลังอาหารเช้า']],
    'prediab' => [['Metformin', '1 เม็ด', 1, 'หลังอาหารเย็น']],
    'elderly' => [['Amlodipine', '1 เม็ด', 1, 'หลังอาหารเช้า'], ['Aspirin', '1 เม็ด', 1, 'หลังอาหารเช้า'], ['Vitamin D3', '1 เม็ด', 1, 'หลังอาหารเช้า']],
    'improving' => [['Simvastatin', '1 เม็ด', 1, 'ก่อนนอน']],
    'office' => [['Melatonin', '1 เม็ด', 1, 'ก่อนนอน 30 นาที ใช้เมื่อนอนไม่หลับ']],
];
$rxRows = []; $inRows = []; $rxId = 0;
foreach ($patients as $p) {
    if (!$p[7] || !isset($plan[$p[6]])) continue;
    $adh = $r(0.6, 0.98);
    foreach ($plan[$p[6]] as $i => [$med, $dose, $tpd, $ins]) {
        if ($p[6] === 'office' && mt_rand(0, 1)) continue;
        $rxId++;
        $start = mt_rand(40, 85);
        $stopped = $i === 2 && mt_rand(0, 1);
        $rxRows[] = [$rxId, $p[0], $p[7][0], $medId[$med], $q($dose), $tpd, $q($ins), "DATE_SUB(CURDATE(), INTERVAL $start DAY)",
                     $stopped ? "DATE_SUB(CURDATE(), INTERVAL 10 DAY)" : 'NULL', $stopped ? "'stopped'" : "'active'"];
        for ($d = $start; $d >= ($stopped ? 10 : 1); $d--) {
            if ($r(0, 1) < $adh) $inRows[] = [$rxId, "DATE_SUB(CURDATE(), INTERVAL $d DAY)", $r(0, 1) < 0.9 ? $tpd : 1];
        }
    }
}
$insert('prescriptions', ['id', 'patient_id', 'doctor_id', 'medication_id', 'dose', 'times_per_day', 'instructions', 'start_date', 'end_date', 'status'], $rxRows);
$insert('medication_intakes', ['prescription_id', 'taken_on', 'doses_taken'], $inRows);

// ---------- Appointments: history + upcoming ----------
$reasons = ['ติดตามผลระดับน้ำตาล', 'ติดตามความดันโลหิต', 'ฟังผลตรวจเลือด', 'ปรึกษาเรื่องการนอนหลับ', 'ตรวจสุขภาพประจำปี', 'ปรับยา', 'ปรึกษาโภชนาการและการออกกำลังกาย'];
$notes = ['ค่าดีขึ้น ให้ทำต่อเนื่อง', 'ปรับขนาดยาเล็กน้อย นัดติดตาม 1 เดือน', 'แนะนำลดอาหารหวานและเค็ม', 'ผลแล็บอยู่ในเกณฑ์', 'ให้วัดความดันที่บ้านเช้า-เย็น'];
$apRows = [];
foreach ($patients as $p) {
    foreach ($p[7] as $doc) {
        foreach ([75, 45, 15] as $d) {
            if (mt_rand(1, 10) > 6) continue;
            $status = mt_rand(1, 10) > 8 ? (mt_rand(0, 1) ? "'no_show'" : "'cancelled'") : "'completed'";
            $apRows[] = [$p[0], $doc, $orgOf[$doc], $days($d + mt_rand(0, 5), mt_rand(9, 15), [0, 20, 40][mt_rand(0, 2)]), 20,
                         ["'clinic'", "'video'", "'phone'"][mt_rand(0, 2)], $q($reasons[array_rand($reasons)]), $status,
                         $status === "'completed'" ? $q($notes[array_rand($notes)]) : 'NULL', $p[0]];
        }
        if (mt_rand(1, 10) > 4) {
            $f = mt_rand(0, 20);
            $apRows[] = [$p[0], $doc, $orgOf[$doc], $fdays($f, mt_rand(9, 15), [0, 20, 40][mt_rand(0, 2)]), 20,
                         ["'clinic'", "'video'"][mt_rand(0, 1)], $q($reasons[array_rand($reasons)]), $f < 3 && mt_rand(0, 1) ? "'requested'" : "'confirmed'", 'NULL', $p[0]];
        }
    }
}
$insert('appointments', ['patient_id', 'doctor_id', 'organization_id', 'starts_at', 'duration_min', 'channel', 'reason', 'status', 'doctor_note', 'created_by'], $apRows);

// ---------- Goals ----------
$goalRows = [];
foreach ($patients as $p) {
    $gs = match ($p[6]) {
        'office', 'worsening' => [['sleep_hours', 'at_least', 7], ['steps', 'at_least', 7000]],
        'diabetic', 'prediab' => [['blood_sugar', 'at_most', 110], ['exercise_min', 'at_least', 30]],
        'hyperten', 'elderly' => [['systolic', 'at_most', 130], ['stress', 'at_most', 4]],
        'improving' => [['bmi', 'at_most', 27], ['exercise_min', 'at_least', 40]],
        default => [['steps', 'at_least', 10000]],
    };
    foreach ($gs as [$m, $dir, $t]) $goalRows[] = [$p[0], $mid[$m], $q($dir), $t, "DATE_SUB(CURDATE(), INTERVAL " . mt_rand(10, 60) . " DAY)", 'NULL', $p[7] ? $p[7][0] : $p[0], "'active'"];
}
$goalRows[] = [18, $mid['sleep_hours'], "'at_least'", 7, "DATE_SUB(CURDATE(), INTERVAL 80 DAY)", "DATE_SUB(CURDATE(), INTERVAL 20 DAY)", 18, "'achieved'"];
$insert('health_goals', ['patient_id', 'metric_type_id', 'direction', 'target_value', 'start_date', 'end_date', 'set_by', 'status'], $goalRows);

// ---------- Risk assessments computed with the real model ----------
$raRows = []; $alertRows = []; $raId = 0;
foreach ($patients as $p) {
    $l = $latest[$p[0]] ?? null;
    if (!$l || mt_rand(1, 10) > 8) continue;
    $lab = $lastLab[$p[0]] ?? [];
    foreach ([[1, 9], [2, 4]] as [$model, $when]) {
        if ($model === 2 && mt_rand(0, 2) === 0) continue;
        $x = $model === 1 ? [
            'age' => $l['age'], 'hypertension' => $p[11], 'heart_disease' => $p[12], 'bmi' => $l['bmi'],
            'hba1c' => $lab['hba1c'] ?? null, 'glucose' => $l['blood_sugar'] ?? null, 'is_female' => $p[4] === 'female' ? 1 : 0,
            'smoke_never' => $p[8] === 'never' ? 1 : 0, 'smoke_ever' => $p[8] === 'ever' ? 1 : 0, 'smoke_current' => $p[8] === 'current' ? 1 : 0,
        ] : [
            'age_days' => $l['age'] * 365, 'height' => $l['height'], 'weight' => $l['weight'], 'ap_hi' => $l['systolic'], 'ap_lo' => $l['diastolic'],
            'smoke' => $p[8] === 'current' ? 1 : 0, 'alco' => $p[9], 'active' => $l['exercise_min'] >= 30 ? 1 : 0, 'is_men' => $p[4] === 'male' ? 1 : 0,
            'chol_normal' => $p[10] === 'normal' ? 1 : 0, 'chol_above' => $p[10] === 'above_normal' ? 1 : 0,
        ];
        $y = $predict($model, $x);
        $raId++;
        $d = mt_rand(1, $when + 10);
        $raRows[] = [$raId, $p[0], $model, $days($d, mt_rand(8, 21)), round($y, 6), $y > 0 ? "'high'" : "'low'", $q(json_encode($x)), $p[0]];
        if ($y > 0 && !in_array($p[1], $withdrawn, true)) {
            foreach ($p[7] as $doc) {
                $alertRows[] = [$p[0], $doc, $raId, "'critical'", $q('ผลประเมิน' . ($model === 1 ? 'ความเสี่ยงโรคเบาหวาน' : 'ความเสี่ยงโรคหัวใจและหลอดเลือด') . ': สูง'),
                                $d > 6 ? "'acknowledged'" : "'open'", $days($d, 21), $d > 6 ? $days($d - 1, 9) : 'NULL'];
            }
        }
    }
}
$insert('risk_assessments', ['id', 'patient_id', 'model_id', 'assessed_at', 'y_value', 'risk_level', 'inputs_json', 'assessed_by'], $raRows);
foreach ($patients as $p) { // out-of-range warnings, e.g. very high blood pressure
    if (($latest[$p[0]]['systolic'] ?? 0) >= 150 && $p[7] && !in_array($p[1], $withdrawn, true)) {
        $alertRows[] = [$p[0], $p[7][0], 'NULL', "'warning'", $q('ความดันตัวบนล่าสุด ' . $latest[$p[0]]['systolic'] . ' มม.ปรอท สูงกว่าเกณฑ์'), "'open'", $days(0, 8), 'NULL'];
    }
}
$insert('alerts', ['patient_id', 'doctor_id', 'assessment_id', 'severity', 'message', 'status', 'created_at', 'acknowledged_at'], $alertRows);

// ---------- Doctor advice (one-way, patient acknowledges) ----------
$advice = [ // [patient, doctor, topic, body, days ago, acknowledged?]
    [10, 2, 'sleep', 'ช่วงนี้นอนเฉลี่ยไม่ถึง 6 ชั่วโมง ลองเข้านอนให้เร็วขึ้น 30 นาทีต่อสัปดาห์ และงดใช้มือถือ 1 ชั่วโมงก่อนนอน', 6, true],
    [10, 2, 'exercise', 'ก้าวเดินเฉลี่ยวันละ 3,000 ก้าว ตั้งเป้าเพิ่มเป็น 6,000 ก้าว เช่น ลงรถไฟฟ้าก่อนหนึ่งสถานี', 2, false],
    [14, 2, 'follow_up', 'ความดันและน้ำตาลสูงต่อเนื่อง 2 สัปดาห์ นัดตรวจที่คลินิกแล้ว กรุณางดอาหารหลังเที่ยงคืนก่อนวันนัด', 3, true],
    [14, 2, 'medication', 'กินยา Metformin หลังอาหารทันทีเพื่อลดอาการท้องอืด ถ้าลืมมื้อใดไม่ต้องกินเพิ่มในมื้อถัดไป', 1, false],
    [11, 4, 'diet', 'HbA1c 6.1 อยู่ในช่วงเสี่ยง ลดข้าวขาวเหลือมื้อละ 1 ทัพพี เลี่ยงน้ำหวานและผลไม้รสหวานจัด', 8, true],
    [18, 2, 'general', 'น้ำหนักลดลงต่อเนื่อง 5 กก. ใน 3 เดือน ทำได้ดีมาก รักษาแนวทางนี้ต่อไป', 4, true],
    [19, 3, 'sleep', 'น้ำหนักเพิ่มขึ้นและนอนน้อยลงในเดือนนี้ ลองบันทึกระดับความเครียดทุกวันเพื่อหาสาเหตุร่วมกันในนัดครั้งหน้า', 2, false],
    [15, 3, 'medication', 'ยาความดันอาจทำให้เวียนหัวตอนลุกเร็ว ให้ลุกจากเตียงช้า ๆ ถ้ายังเป็นต่อเนื่องให้ขอนัดก่อนกำหนด', 1, false],
];
$noteRows = [];
foreach ($advice as [$pid, $doc, $topic, $body, $d, $ack]) {
    $noteRows[] = [$pid, $doc, $q($topic), $q($body), $days($d, 10, 15), $ack ? $days(max(0, $d - 1), 19) : 'NULL'];
}
$insert('care_notes', ['patient_id', 'doctor_id', 'topic', 'body', 'created_at', 'acknowledged_at'], $noteRows);

$insert('data_requests', ['user_id', 'username', 'type', 'detail', 'created_at', 'status', 'resolved_at', 'resolved_by'], [
    [15, "'mali'", "'correct'", $q('วันเกิดในระบบไม่ถูกต้อง ที่ถูกคือ 27 ส.ค. 2518'), 'NOW() - INTERVAL 1 DAY', "'pending'", 'NULL', 'NULL'],
    [22, "'anucha'", "'other'", $q('ขอทราบว่าใครเคยดูข้อมูลของผมบ้าง'), 'NOW() - INTERVAL 14 DAY', "'done'", 'NOW() - INTERVAL 12 DAY', 1],
    ['NULL', "'former_user'", "'delete'", $q('ขอลบบัญชีและข้อมูลทั้งหมด'), 'NOW() - INTERVAL 40 DAY', "'done'", 'NOW() - INTERVAL 38 DAY', 1],
    [27, "'supaporn'", "'delete'", $q('ย้ายไปรักษาที่อื่นแล้ว ขอลบข้อมูล'), 'NOW() - INTERVAL 33 DAY', "'pending'", 'NULL', 'NULL'],
]);

// Audit history so the log and "who viewed my data" are not empty
$auditRows = [];
foreach ($patients as $p) foreach ($p[7] as $doc) for ($i = 0; $i < mt_rand(1, 4); $i++) {
    $auditRows[] = [$doc, "'view_patient'", "'patient'", $p[0], 'NULL', "'10.0.0." . mt_rand(2, 250) . "'", $days(mt_rand(1, 60), mt_rand(8, 18), mt_rand(0, 59))];
}
$auditRows[] = [1, "'delete_user'", "'user'", 'NULL', "'erased former_user'", "'10.0.0.5'", $days(38, 14)];
$auditRows[] = [22, "'consent_withdraw'", "'consent'", 22, "'share_doctor'", "'10.0.0.77'", $days(12, 20)];
$auditRows[] = [31, "'consent_withdraw'", "'consent'", 31, "'share_doctor'", "'10.0.0.78'", $days(12, 21)];
$insert('audit_logs', ['user_id', 'action', 'entity', 'entity_id', 'detail', 'ip', 'created_at'], $auditRows);

$v = [];
for ($d = 89; $d >= 0; $d--) $v[] = ["DATE_SUB(CURDATE(), INTERVAL $d DAY)", round(60 + (89 - $d) * 0.9 + mt_rand(-25, 35))];
$insert('site_visits', ['visit_date', 'total'], $v);

file_put_contents(__DIR__ . '/seed.sql', implode("\n\n", $out) . "\n");
printf("seed.sql: %d patients, %d records, %d lab orders, %d prescriptions, %d appointments, %d assessments\n",
    count($patients), $recId, $oid, $rxId, count($apRows), $raId);
