<?php
require __DIR__ . '/inc/bootstrap.php';
if ($u = user()) redirect(HOME_BY_ROLE[$u['role']]);

$purposes = q('SELECT * FROM consent_purposes ORDER BY is_required DESC, code')->fetchAll();
$f = ['username' => '', 'email' => '', 'first_name' => '', 'last_name' => '', 'gender' => '', 'birth_date' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($f as $k => $_) $f[$k] = trim((string)($_POST[$k] ?? ''));
    $pw = (string)($_POST['password'] ?? '');
    $consent = (array)($_POST['consent'] ?? []);

    if (!preg_match('/^[a-z0-9._-]{3,50}$/i', $f['username'])) $errors['username'] = 'ใช้ตัวอักษรอังกฤษ ตัวเลข . _ - ได้ 3–50 ตัว';
    if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'รูปแบบอีเมลไม่ถูกต้อง';
    if ($f['first_name'] === '') $errors['first_name'] = 'กรุณากรอกชื่อ';
    if ($f['last_name'] === '') $errors['last_name'] = 'กรุณากรอกนามสกุล';
    if (!in_array($f['gender'], ['male', 'female', 'other'], true)) $errors['gender'] = 'กรุณาเลือกเพศ';
    $age = $f['birth_date'] && strtotime($f['birth_date']) ? age_from($f['birth_date']) : null;
    if ($age === null || strtotime($f['birth_date']) > time()) $errors['birth_date'] = 'กรุณากรอกวันเกิด';
    // PDPA s.20: minors need a guardian's consent, which this web form cannot verify
    elseif ($age < 20) $errors['birth_date'] = 'ผู้ที่อายุต่ำกว่า 20 ปีต้องได้รับความยินยอมจากผู้ปกครอง กรุณาติดต่อผู้ดูแลระบบเพื่อลงทะเบียน';
    if (strlen($pw) < 8) $errors['password'] = 'รหัสผ่านต้องยาวอย่างน้อย 8 ตัวอักษร';
    foreach ($purposes as $p) {
        if ($p['is_required'] && !in_array($p['code'], $consent, true)) $errors['consent'] = 'ต้องยินยอมข้อที่จำเป็นก่อนจึงจะสร้างบัญชีได้';
    }
    if (!$errors) {
        $dup = q('SELECT username = ? AS same_user FROM users WHERE username = ? OR email = ? LIMIT 1',
                 [$f['username'], $f['username'], $f['email']])->fetch();
        if ($dup) $errors[$dup['same_user'] ? 'username' : 'email'] = $dup['same_user'] ? 'ชื่อผู้ใช้นี้ถูกใช้แล้ว' : 'อีเมลนี้ถูกใช้แล้ว';
    }
    if (!$errors) {
        db()->beginTransaction();
        q("INSERT INTO users (role_id, username, email, password_hash, first_name, last_name, gender, birth_date, pdpa_consent_at)
           VALUES ((SELECT id FROM roles WHERE code='patient'), ?, ?, ?, ?, ?, ?, ?, NOW())",
          [$f['username'], $f['email'], password_hash($pw, PASSWORD_DEFAULT), $f['first_name'], $f['last_name'], $f['gender'], $f['birth_date']]);
        $id = (int)db()->lastInsertId();
        foreach ($purposes as $p) if (in_array($p['code'], $consent, true)) grant_consent($id, $p['code']);
        db()->commit();
        $_SESSION['user'] = ['id' => $id, 'role' => 'patient', 'username' => $f['username'], 'first_name' => $f['first_name'], 'last_name' => $f['last_name']];
        session_regenerate_id(true);
        audit('register', 'user', $id, 'consents: ' . implode(',', $consent));
        flash('ok', 'สร้างบัญชีแล้ว เริ่มจากบันทึกค่าสุขภาพครั้งแรกของคุณ');
        redirect('patient/record.php');
    }
}

function err(array $errors, string $k): string { return isset($errors[$k]) ? '<span class="err">' . e($errors[$k]) . '</span>' : ''; }

public_start('สร้างบัญชี');
?>
<header class="pub-top">
  <a class="brand" href="<?= url() ?>"><svg viewBox="0 0 40 16" aria-hidden="true"><polyline points="0,9 10,9 14,2 19,14 23,6 26,9 40,9"/></svg>Portfolio Health</a>
</header>
<div class="auth" style="max-width:640px">
  <div class="panel">
    <h1>สร้างบัญชีผู้ใช้งาน</h1>
    <p class="muted">บัญชีแพทย์และผู้ดูแลระบบสร้างโดยผู้ดูแลระบบเท่านั้น</p>
    <?php if ($errors): ?><div class="flash flash-error" role="alert">กรุณาแก้ไขช่องที่มีข้อความสีแดง</div><?php endif; ?>
    <form method="post" novalidate>
      <?= csrf_field() ?>
      <div class="form-grid">
        <div class="field"><label for="first_name">ชื่อ</label><input id="first_name" name="first_name" type="text" required value="<?= e($f['first_name']) ?>"><?= err($errors, 'first_name') ?></div>
        <div class="field"><label for="last_name">นามสกุล</label><input id="last_name" name="last_name" type="text" required value="<?= e($f['last_name']) ?>"><?= err($errors, 'last_name') ?></div>
        <div class="field"><label for="username">ชื่อผู้ใช้</label><input id="username" name="username" type="text" autocomplete="username" required value="<?= e($f['username']) ?>"><?= err($errors, 'username') ?></div>
        <div class="field"><label for="email">อีเมล</label><input id="email" name="email" type="email" autocomplete="email" required value="<?= e($f['email']) ?>"><?= err($errors, 'email') ?></div>
        <div class="field"><label for="birth_date">วันเกิด</label><input id="birth_date" name="birth_date" type="date" required value="<?= e($f['birth_date']) ?>"><small>ใช้คำนวณอายุในการประเมินความเสี่ยง</small><?= err($errors, 'birth_date') ?></div>
        <div class="field"><span class="label" id="g">เพศ</span>
          <div class="choice" role="radiogroup" aria-labelledby="g">
            <?php foreach (['male' => 'ชาย', 'female' => 'หญิง', 'other' => 'ไม่ระบุ'] as $v => $l): ?>
              <label><input type="radio" name="gender" value="<?= $v ?>" <?= $f['gender'] === $v ? 'checked' : '' ?>> <?= $l ?></label>
            <?php endforeach; ?>
          </div><?= err($errors, 'gender') ?>
        </div>
        <div class="field"><label for="password">รหัสผ่าน</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required><small>อย่างน้อย 8 ตัวอักษร</small><?= err($errors, 'password') ?></div>
      </div>

      <fieldset style="margin-top:1.5rem">
        <legend>ความยินยอมในการใช้ข้อมูลสุขภาพ</legend>
        <p class="muted"><small>ข้อมูลสุขภาพเป็นข้อมูลส่วนบุคคลที่มีความอ่อนไหวตาม พ.ร.บ.คุ้มครองข้อมูลส่วนบุคคล พ.ศ. 2562
          เราจะใช้ข้อมูลเฉพาะตามข้อที่คุณเลือก และคุณถอนความยินยอมได้ทุกเมื่อในหน้า “บัญชีและความเป็นส่วนตัว”
          อ่าน<a href="<?= url('privacy.php') ?>" target="_blank">ประกาศความเป็นส่วนตัว</a>ฉบับเต็ม</small></p>
        <div class="stack">
        <?php foreach ($purposes as $p): $checked = in_array($p['code'], (array)($_POST['consent'] ?? []), true); ?>
          <label class="consent">
            <input type="checkbox" name="consent[]" value="<?= e($p['code']) ?>" <?= $checked ? 'checked' : '' ?>>
            <strong><?= e($p['name_th']) ?><?= $p['is_required'] ? ' (จำเป็น)' : ' (ไม่บังคับ)' ?></strong>
            <p><?= e($p['description']) ?></p>
          </label>
        <?php endforeach; ?>
        </div>
        <?= err($errors, 'consent') ?>
      </fieldset>
      <button class="btn" type="submit">สร้างบัญชี</button>
      <p style="margin-top:1rem">มีบัญชีแล้ว? <a href="<?= url('login.php') ?>">เข้าสู่ระบบ</a></p>
    </form>
  </div>
</div>
</body>
</html>
