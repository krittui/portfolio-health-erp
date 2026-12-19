<?php
require __DIR__ . '/inc/bootstrap.php';
track_visit();
if ($u = user()) redirect(HOME_BY_ROLE[$u['role']]);
$stats = q("SELECT (SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.code='patient') patients,
                   (SELECT COUNT(*) FROM health_records) records")->fetch();
public_start('ติดตามสุขภาพเชิงป้องกัน');
?>
<header class="pub-top">
  <a class="brand" href="<?= url() ?>">
    <svg viewBox="0 0 40 16" aria-hidden="true"><polyline points="0,9 10,9 14,2 19,14 23,6 26,9 40,9"/></svg>
    Portfolio Health
  </a>
  <nav><a class="btn btn-quiet" href="<?= url('login.php') ?>">เข้าสู่ระบบ</a></nav>
</header>

<section class="hero">
  <div>
    <h1>บันทึกค่าสุขภาพวันละครั้ง แล้วดูว่าร่างกายกำลังเปลี่ยนไปทางไหน</h1>
    <p class="lead">ระบบเก็บค่าความดัน น้ำตาล การนอน และการออกกำลังกายของคุณไว้ในที่เดียว
      เทียบกับช่วงค่าปกติ ประเมินความเสี่ยงเบาหวานและโรคหัวใจ และส่งต่อให้แพทย์ที่ดูแลคุณเห็นข้อมูลชุดเดียวกัน</p>
    <div class="form-actions">
      <a class="btn" href="<?= url('register.php') ?>">สร้างบัญชี</a>
      <a class="btn btn-quiet" href="<?= url('login.php') ?>">เข้าสู่ระบบ</a>
    </div>
    <p class="muted"><small>ตอนนี้มีผู้ใช้งาน <?= (int)$stats['patients'] ?> คน บันทึกค่าสุขภาพแล้ว <?= number_format((int)$stats['records']) ?> ครั้ง</small></p>
  </div>
  <div class="monitor" aria-label="ตัวอย่างหน้าจอค่าสุขภาพ">
    <div class="monitor-row"><span>ความดันโลหิต</span><b>118/76</b>
      <svg viewBox="0 0 300 34" preserveAspectRatio="none"><polyline points="0,20 40,18 80,22 120,16 160,19 200,14 240,17 300,15"/></svg></div>
    <div class="monitor-row"><span>อัตราการเต้นหัวใจ</span><b>72</b>
      <svg viewBox="0 0 300 34" preserveAspectRatio="none"><polyline points="0,18 30,18 40,6 50,28 60,18 130,18 140,6 150,28 160,18 230,18 240,6 250,28 260,18 300,18"/></svg></div>
    <div class="monitor-row"><span>ชั่วโมงการนอน</span><b>7.2</b>
      <svg viewBox="0 0 300 34" preserveAspectRatio="none"><polyline points="0,24 50,20 100,26 150,16 200,14 250,12 300,13"/></svg></div>
  </div>
</section>

<div class="roles">
  <section>
    <h2>สำหรับผู้ใช้งาน</h2>
    <ul><li>บันทึกค่าสุขภาพประจำวันในหน้าเดียว</li><li>ดูแนวโน้มเทียบช่วงค่าปกติ</li><li>ประเมินความเสี่ยงเบาหวานและโรคหัวใจ</li></ul>
  </section>
  <section>
    <h2>สำหรับแพทย์</h2>
    <ul><li>เห็นเฉพาะผู้ป่วยที่ยินยอมให้ดูข้อมูล</li><li>รับแจ้งเตือนเมื่อผลประเมินความเสี่ยงสูง</li><li>ส่งคำแนะนำถึงผู้ป่วยได้โดยตรง</li></ul>
  </section>
  <section>
    <h2>สำหรับผู้ดูแลระบบ</h2>
    <ul><li>จัดการบัญชี สิทธิ์ และการมอบหมายแพทย์</li><li>ดูสถิติภาพรวมแบบไม่ระบุตัวตน</li><li>ดำเนินการคำขอตามสิทธิ์ PDPA</li></ul>
  </section>
</div>

<footer class="pub-foot">
  <span>Portfolio Health Dashboard · รายวิชา 2104209 ภาควิชาวิศวกรรมอุตสาหการ จุฬาลงกรณ์มหาวิทยาลัย</span>
  <a href="<?= url('privacy.php') ?>">ประกาศความเป็นส่วนตัว</a>
</footer>
</body>
</html>
