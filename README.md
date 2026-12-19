# Portfolio Health ERP

เวอร์ชันปรับปรุงของ Portfolio Health Dashboard (รายวิชา 2104209) — PHP 8.0+ และ MySQL 5.7+ / MariaDB 10.3+ ไม่ต้องติดตั้ง framework

## บัญชีทดลอง (รหัสผ่าน `demo1234` ทุกบัญชี)

| บทบาท | ชื่อผู้ใช้ | ลักษณะข้อมูลตัวอย่าง |
|---|---|---|
| ผู้ใช้งาน | `prasert` | เบาหวาน กินยา 3 ตัว มีผลแล็บ นัดหมาย คำแนะนำจากแพทย์ ความเสี่ยงสูง |
| | `somchai` | พนักงานออฟฟิศ นอนน้อย ก้าวเดินน้อย |
| | `tanawat` / `kanokwan` | สุขภาพดีขึ้นต่อเนื่อง / แย่ลงต่อเนื่องใน 90 วัน |
| | `nida`, `krit` | สุขภาพดี |
| | `anucha` | ถอนความยินยอมให้แพทย์ดู (แพทย์จะเห็นแต่ชื่อ) |
| | อีก 18 คน | `somsri` `mali` `boonmee` `pranee` `surachai` `jintana` `wanida` `chatchai` `ratana` `kittipong` `supaporn` `nattapong` `orawan` `somkiat` `pimchanok` `yuttana` `arisa` |
| แพทย์ | `dr.anan` (คลินิกสามย่าน) · `dr.pim` (รพ.จุฬาฯ) · `dr.wichai` (คลินิกเบาหวาน) | เห็นเฉพาะผู้ป่วยที่ได้รับมอบหมาย **และ** ผู้ป่วยยินยอมให้ดู |
| ผู้ดูแลระบบ | `admin`, `admin2` | ทุกอย่างด้านระบบ ข้อมูลหลัก และคำขอ PDPA |

> เปลี่ยนรหัสผ่านทุกบัญชี (หรือไม่ import `seed.sql`) ก่อนเปิดให้คนจริงใช้

## ฟีเจอร์ตามบทบาท

| ผู้ใช้งาน | แพทย์ | ผู้ดูแลระบบ |
|---|---|---|
| **สุขภาพของฉัน** ภาพรวมวันนี้ · บันทึกค่าสุขภาพ (10 ค่า, BMI คำนวณเอง) · แนวโน้มย้อนหลัง 7/30/90/365 วัน · เป้าหมาย | **งานดูแลผู้ป่วย** รายชื่อผู้ป่วย + ค้นหา/กรองความเสี่ยง · การแจ้งเตือน · ตารางนัดหมาย (ยืนยัน/พบแล้ว/ไม่มา) · ผลแล็บที่รอผล + ค่าผิดปกติ | **ระบบ** ภาพรวม + สถิติประชากรแบบไม่ระบุตัวตน · ผู้ใช้งานและสิทธิ์ · คำขอ PDPA · บันทึกการใช้งาน |
| **การรักษา** นัดหมาย (ขอนัด/ยกเลิก) · ยาของฉัน (ติ๊กกินยา + สถิติ 14 วัน) · ผลแล็บ (เทียบครั้งก่อน) · คำแนะนำจากแพทย์ (อ่านและกดรับทราบ, ไม่มีแชท) | **หน้าผู้ป่วยแบบแท็บ** ภาพรวม · ผลแล็บ (สั่งตรวจ/บันทึกผล) · ยา (สั่ง/หยุด) · นัดหมาย · เป้าหมาย · คำแนะนำ (เขียนแยกหัวข้อ) | **ข้อมูลหลัก** สถานพยาบาล · ค่าสุขภาพและเกณฑ์ปกติ · รายการตรวจแล็บ · รายการยา · โมเดลความเสี่ยง |
| **ประเมินความเสี่ยง** เบาหวาน · หัวใจ (เติมค่าจากบันทึกและผลแล็บล่าสุดให้เอง) | **รายงาน** ผู้ป่วยที่ควรติดตาม · การบันทึกรายสัปดาห์ · ค่าเฉลี่ย 30 วันเทียบก่อนหน้า · นัดหมายรายไตรมาส | **ปฏิบัติการ** นัดหมายทั้งหมด · ผู้ป่วยทั้งหมด · สถิติการดูแลผู้ป่วย |
| **บัญชี** ข้อมูลส่วนตัว · ความยินยอม · ใครเปิดดูข้อมูลฉัน · ดาวน์โหลดข้อมูล · ขอลบ/แก้ไข | **บัญชี** ข้อมูลส่วนตัว · รหัสผ่าน | **บัญชี** ข้อมูลส่วนตัว · รหัสผ่าน |

## วิธีเปิดบนเครื่อง (Windows + MAMP)

1. เปิด MAMP แล้วกด **Start** (MySQL ของเครื่องนี้อยู่ที่พอร์ต 3307 ตรงกับ `config.php` แล้ว)
2. สร้างฐานข้อมูล: เปิด http://localhost:81/phpMyAdmin → สร้างฐานข้อมูลชื่อ `health_erp` (utf8mb4_unicode_ci)
   → แท็บ Import → นำเข้า `database/schema.sql` แล้วตามด้วย `database/seed.sql`
3. เลือกวิธีรันอย่างใดอย่างหนึ่ง
   - **ผ่าน MAMP:** คัดลอกโฟลเดอร์ `health-erp` ไปไว้ที่ `C:\MAMP\htdocs\health-erp` แล้วเปิด http://localhost:81/health-erp/
   - **ไม่ต้องย้ายโฟลเดอร์:** เปิด PowerShell ในโฟลเดอร์นี้แล้วรัน
     ```powershell
     C:\MAMP\bin\php\php8.3.1\php.exe -c C:\MAMP\conf\php8.3.1\php.ini -S 127.0.0.1:8001
     ```
     แล้วเปิด http://127.0.0.1:8001/

สร้างข้อมูลตัวอย่างชุดใหม่ได้ด้วย `php database/make_seed.php` (เขียนทับ `database/seed.sql` แล้ว import ใหม่) — วันที่ทั้งหมดอิงวันที่ import จึงดูสดใหม่เสมอ

## โครงสร้างไฟล์

```
health-erp/
├─ index.php login.php register.php logout.php privacy.php account.php
├─ patient/  home · record · trends · goals · appointments · medications · labs · advice · risk
├─ doctor/   patients · patient (แท็บ) · alerts · schedule · labs · report   ← admin ใช้บางหน้าได้
├─ admin/    home · users · user_edit · requests · audit · master (ข้อมูลหลัก 4 ตาราง) · models
├─ inc/      bootstrap.php (DB, session, CSRF, สิทธิ์) · health.php (โดเมนสุขภาพ) · layout.php (เมนู)
├─ assets/   app.css · app.js
├─ database/ schema.sql · seed.sql · make_seed.php
├─ docs/     er-diagram.html (ER diagram) · make_er.py (ตัวสร้าง)
└─ config.php (+ config.local.php บน server — ไม่ขึ้น GitHub)
```

## ER Diagram (25 ตาราง)

ฉบับวาดเต็ม (HTML, 4 มุมมอง): เปิด [`docs/er-diagram.html`](docs/er-diagram.html) ในเบราว์เซอร์ หรือ http://127.0.0.1:8001/docs/er-diagram.html — แก้ schema แล้วสร้างใหม่ด้วย `python docs/make_er.py`

แบ่งเป็น 5 กลุ่มแบบ ERP: **ข้อมูลหลัก** (ตาราง lookup ที่ admin ดูแล) → **ธุรกรรม** (หัวเอกสาร + รายการ) → **งานดูแล** → **PDPA** → **ระบบ**

```mermaid
erDiagram
  roles ||--o{ users : "บทบาท"
  organizations |o--o{ users : "สังกัด"
  users ||--o{ care_assignments : "ผู้ป่วย / แพทย์"

  users ||--o{ health_records : "บันทึก"
  health_records ||--|{ health_record_values : "มีหลายค่า"
  metric_types ||--o{ health_record_values : "ชนิดค่า"
  metric_types ||--o{ health_goals : "เป้าหมายของค่า"
  users ||--o{ health_goals : "มีเป้าหมาย"

  users ||--o{ lab_orders : "สั่งตรวจ"
  organizations |o--o{ lab_orders : "ตรวจที่"
  lab_orders ||--|{ lab_results : "มีหลายผล"
  lab_tests ||--o{ lab_results : "รายการตรวจ"

  medications ||--o{ prescriptions : "ยา"
  users ||--o{ prescriptions : "สั่งให้"
  prescriptions ||--o{ medication_intakes : "บันทึกกินยารายวัน"

  users ||--o{ appointments : "นัดหมาย"
  organizations |o--o{ appointments : "สถานที่"

  risk_models ||--|{ risk_model_coefficients : "สัมประสิทธิ์"
  risk_models ||--o{ risk_assessments : "ใช้โมเดล"
  users ||--o{ risk_assessments : "ถูกประเมิน"
  risk_assessments |o--o{ alerts : "ทำให้เกิด"
  users ||--o{ alerts : "แจ้งแพทย์"
  users ||--o{ care_notes : "คำแนะนำทางเดียว"

  consent_purposes ||--o{ consents : "วัตถุประสงค์"
  users ||--o{ consents : "ให้ความยินยอม"
  users |o--o{ data_requests : "ยื่นคำขอ"
  users |o--o{ audit_logs : "กระทำ"
```

### แต่ละตารางเก็บอะไร (ข้อมูลตัวอย่างใน seed)

| กลุ่ม | ตาราง | เก็บอะไร | ข้อมูลตัวอย่าง |
|---|---|---|---|
| ข้อมูลหลัก | `roles` | บทบาท 3 แบบ | patient / doctor / admin |
| | `organizations` | สถานพยาบาล | แพลตฟอร์ม, คลินิกสามย่าน, รพ.จุฬาฯ, คลินิกเบาหวานบางรัก |
| | `metric_types` | ชนิดค่าสุขภาพ + หน่วย + ช่วงปกติ + ช่วงที่กรอกได้ | 12 ค่า: น้ำหนัก ส่วนสูง BMI ความดันบน/ล่าง ชีพจร การนอน ออกกำลังกาย น้ำตาล ก้าวเดิน น้ำดื่ม ความเครียด |
| | `lab_tests` | รายการตรวจเลือด + ค่าปกติ | 8 รายการ: HbA1c FBS คอเลสเตอรอล LDL HDL ไตรกลีเซอไรด์ ครีเอตินิน ALT |
| | `medications` | บัญชียา | 10 ตัว: Metformin Amlodipine Losartan Atorvastatin ฯลฯ |
| | `risk_models` + `risk_model_coefficients` | สมการถดถอย + สัมประสิทธิ์ + ค่าเริ่มต้น | เบาหวาน 10 ตัวแปร, หัวใจ 11 ตัวแปร (ค่าเดียวกับโปรเจกต์เดิม) |
| บุคคล | `users` | บัญชีทุกบทบาท | 24 ผู้ใช้งาน · 3 แพทย์ · 2 admin |
| | `care_assignments` | แพทย์คนไหนดูแลผู้ป่วยคนไหน (many-to-many) | 26 คู่ บางคนมีแพทย์ 2 คน |
| ธุรกรรม | `health_records` → `health_record_values` | หัวเอกสารการบันทึก → ค่าแต่ละตัว | 1,426 ครั้ง · 16,123 ค่า ย้อนหลัง 90 วัน จาก 9 รูปแบบไลฟ์สไตล์ |
| | `lab_orders` → `lab_results` | คำสั่งตรวจ → ผลแต่ละรายการ | 65 คำสั่ง · 456 ผล (ทุก ~30 วัน + บางคนรอผล) |
| | `prescriptions` → `medication_intakes` | ใบสั่งยา → การกินยารายวัน | 30 ใบสั่ง · 1,583 วันที่กินยา (กินตรง 60–98%) |
| | `appointments` | นัดหมาย + ช่องทาง + สถานะ + บันทึกแพทย์ | 63 นัด: เสร็จ ไม่มา ยกเลิก รอยืนยัน ยืนยันแล้ว |
| | `risk_assessments` | ผลประเมินแต่ละครั้ง + ค่าที่ใช้คำนวณ | 29 ครั้ง คำนวณจากสมการจริง |
| งานดูแล | `health_goals` | เป้าหมายรายค่า (อย่างน้อย/ไม่เกิน) | 44 เป้าหมาย ตั้งโดยผู้ป่วยหรือแพทย์ |
| | `alerts` | แจ้งเตือนแพทย์ | ความเสี่ยงสูง และความดันเกิน 150 |
| | `care_notes` | คำแนะนำจากแพทย์ถึงผู้ป่วยแบบทางเดียว แยกหัวข้อ (`topic`) + เวลาที่ผู้ป่วยกดรับทราบ | 8 คำแนะนำ |
| PDPA | `consent_purposes` + `consents` | วัตถุประสงค์ + ประวัติให้/ถอนความยินยอม | 3 วัตถุประสงค์, 2 คนถอนการแชร์ให้แพทย์ |
| | `data_requests` | คำขอลบ/แก้ไขข้อมูล | 4 คำขอ (รอ/เสร็จ) |
| ระบบ | `audit_logs` | ใครทำอะไร เมื่อไร รวมถึงการเปิดดูข้อมูลผู้ป่วย | ประวัติการเปิดดูย้อนหลัง |
| | `site_visits` | ยอดเข้าชมรายวัน | 90 วัน |

### เปลี่ยนจากฐานข้อมูลเดิมอย่างไร

| เดิม (`loginadminuser`, 11 ตาราง) | ใหม่ (`health_erp`, 25 ตาราง) | เหตุผล |
|---|---|---|
| 6 ตาราง `bmi`, `pressure`, `heart_rate`, `sleep_hour`, `exercise`, `blood_sugar` | `health_records` + `health_record_values` + `metric_types` | เพิ่มค่าสุขภาพใหม่ได้จากหน้า admin ไม่ต้องสร้างตาราง/หน้าใหม่ |
| เชื่อมด้วย `username` (VARCHAR) | `user_id` + FOREIGN KEY | เปลี่ยนชื่อผู้ใช้ได้ ลบผู้ใช้แล้วข้อมูลถูกลบตาม |
| `pressure_score` = `'120/80'` | `systolic` และ `diastolic` แยกเป็นตัวเลข | คำนวณ/กราฟ/เทียบเกณฑ์ได้ |
| ค่าสัมประสิทธิ์ฝังในโค้ด | `risk_models` + `risk_model_coefficients` | ปรับโมเดลจากฐานข้อมูล |
| `userlevel` = `'a' / 'm' / 'd'` | `roles` | อ่านเข้าใจ เพิ่มบทบาทได้ |
| ไม่มี | ผลแล็บ ยา นัดหมาย เป้าหมาย คำแนะนำ การแจ้งเตือน | ระบบดูแลผู้ป่วยครบวงจร (แผนต่อยอดในรายงาน) |
| ไม่มี | consent, data_requests, audit_logs | รองรับ PDPA |

## PDPA และข้อกฎหมายที่ระบบรองรับ

- **แพทย์เข้าถึงได้เฉพาะเมื่อ** ได้รับมอบหมาย **และ** ผู้ป่วยยินยอม — ใช้กับทุกหน้า (ผลแล็บ ยา นัดหมาย คำแนะนำ รายงาน)
- **ความยินยอมโดยชัดแจ้งแยกตามวัตถุประสงค์** (ม.19, 26 — ข้อมูลสุขภาพเป็นข้อมูลอ่อนไหว): ใช้บริการ (จำเป็น) / ให้แพทย์ดู / สถิติไม่ระบุตัวตน ไม่มีช่องติ๊กไว้ล่วงหน้า
- **ถอนความยินยอมได้ง่ายเท่ากับให้** (ม.19 วรรค 5): ปุ่มเดียวในหน้า "บัญชีและความเป็นส่วนตัว" แพทย์เสียสิทธิ์ดูทันที
- **ผู้เยาว์** (ม.20): อายุต่ำกว่า 20 ปีสมัครเองไม่ได้ ต้องให้ผู้ดูแลระบบลงทะเบียนหลังได้รับความยินยอมจากผู้ปกครอง
- **สิทธิเข้าถึงและขอรับสำเนา** (ม.30–31): ดาวน์โหลดข้อมูลทั้งหมดเป็น JSON ได้ทันที
- **สิทธิขอแก้ไข/ลบ** (ม.33, 35): ส่งคำขอ → ผู้ดูแลเห็นกำหนด 30 วัน → ลบบัญชีถาวร (cascade ทุกตาราง)
- **ความโปร่งใส**: ผู้ป่วยเห็นว่าใครเปิดดูข้อมูลตนเมื่อไร ทุกการเปิดดูถูกบันทึกใน `audit_logs`
- **ประกาศความเป็นส่วนตัว** (ม.23): `privacy.php`
- **สถิติภาพรวมไม่ระบุตัวตน**: ใช้เฉพาะผู้ที่ยินยอม และไม่แสดงถ้ากลุ่มน้อยกว่า 3 คน
- **ความปลอดภัย** (ม.37): bcrypt, prepared statements ทุกคำสั่ง SQL, CSRF token ทุกฟอร์ม, session cookie แยกชื่อ + HttpOnly, ล็อกการเข้าสู่ระบบ 5 นาทีเมื่อผิด 5 ครั้ง, `inc/` และ `database/` ถูกปิดไม่ให้เปิดผ่านเว็บ (`.htaccess`)
- **ข้อจำกัดทางการแพทย์**: ทุกหน้าผลประเมินแจ้งว่าไม่ใช่การวินิจฉัย และให้โทร 1669 กรณีฉุกเฉิน

> นี่คือโครงงานเพื่อการศึกษา ถ้าจะใช้กับผู้ป่วยจริงต้องให้ผู้รู้ด้านกฎหมายตรวจ แต่งตั้ง DPO และใช้ HTTPS เสมอ

## Deploy ให้คนอื่นเห็น

GitHub Pages รันได้แค่ HTML/CSS/JS **รัน PHP + MySQL ไม่ได้** จึงใช้ GitHub เก็บโค้ด แล้วนำไปวางบนโฮสต์ที่รองรับ PHP

### 1) เอาโค้ดขึ้น GitHub
สร้าง repository เปล่าบน github.com แล้วรันในโฟลเดอร์นี้

```powershell
git init
git add .
git commit -m "Portfolio Health ERP"
git branch -M main
git remote add origin https://github.com/<ชื่อคุณ>/portfolio-health-erp.git
git push -u origin main
```
`config.local.php` ถูก `.gitignore` ไว้ รหัสผ่านฐานข้อมูลจริงจะไม่ขึ้น GitHub

### 2a) โฮสต์ฟรี: InfinityFree (PHP 8 + MySQL)
1. สมัครที่ infinityfree.com → Create Account → ได้โดเมนฟรี เช่น `yourname.infinityfreeapp.com` (มี HTTPS ฟรี)
2. Control Panel → **MySQL Databases** → สร้างฐานข้อมูล จด host / ชื่อฐานข้อมูล / user / password
3. **phpMyAdmin** → Import `database/schema.sql` แล้ว `database/seed.sql`
4. **File Manager** (หรือ FTP ด้วย FileZilla) → อัปโหลดทุกไฟล์ในโฟลเดอร์นี้เข้า `htdocs/`
5. คัดลอก `config.local.example.php` เป็น `config.local.php` บน server แล้วใส่ค่าจากข้อ 2 (`db_port` = `3306`, `debug` = `false`)
6. เปิดโดเมนของคุณ → แชร์ลิงก์ได้เลย

### 2b) เซิร์ฟเวอร์ภาควิชา (win.ie.eng.chula.ac.th)
อัปโหลดโฟลเดอร์ไปไว้ใต้ `~monday_2026/M2/` เหมือนโปรเจกต์เดิม import SQL ผ่าน phpMyAdmin ของภาควิชา
และสร้าง `config.local.php` ด้วยบัญชี MySQL ที่ภาควิชาให้ — ระบบหา path ของตัวเองอัตโนมัติ ไม่ต้องแก้ลิงก์
