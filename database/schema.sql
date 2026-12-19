-- Portfolio Health ERP — schema (MySQL 5.7+ / MariaDB 10.3+)
-- Import order: schema.sql, then seed.sql

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS medication_intakes, prescriptions, medications, lab_results, lab_orders, lab_tests,
  appointments, health_goals, audit_logs, site_visits, data_requests, consents, consent_purposes, care_notes, alerts, risk_assessments,
  risk_model_coefficients, risk_models, health_record_values, health_records,
  metric_types, care_assignments, users, organizations, roles;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------- Master data ----------
CREATE TABLE roles (
  id      TINYINT UNSIGNED PRIMARY KEY,
  code    VARCHAR(20) NOT NULL UNIQUE,          -- patient | doctor | admin
  name_th VARCHAR(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE organizations (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(150) NOT NULL,
  type       ENUM('platform','hospital','clinic') NOT NULL DEFAULT 'clinic',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE users (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role_id         TINYINT UNSIGNED NOT NULL,
  organization_id INT UNSIGNED NULL,
  username        VARCHAR(50)  NOT NULL UNIQUE,
  email           VARCHAR(120) NOT NULL UNIQUE,
  password_hash   VARCHAR(255) NOT NULL,
  first_name      VARCHAR(100) NOT NULL,
  last_name       VARCHAR(100) NOT NULL,
  gender          ENUM('male','female','other') NULL,
  birth_date      DATE NULL,
  phone           VARCHAR(20) NULL,
  is_active       TINYINT(1) NOT NULL DEFAULT 1,
  pdpa_consent_at DATETIME NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at   DATETIME NULL,
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id),
  CONSTRAINT fk_users_org  FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE SET NULL,
  INDEX idx_users_name (first_name, last_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Which doctor looks after which patient (many-to-many)
CREATE TABLE care_assignments (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id  INT UNSIGNED NOT NULL,
  doctor_id   INT UNSIGNED NOT NULL,
  assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ended_at    DATETIME NULL,
  UNIQUE KEY uq_care (patient_id, doctor_id),
  CONSTRAINT fk_care_patient FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_care_doctor  FOREIGN KEY (doctor_id)  REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Replaces the 6 separate tables (bmi, pressure, heart_rate, ...) with one lookup
CREATE TABLE metric_types (
  id         SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code       VARCHAR(30) NOT NULL UNIQUE,
  name_th    VARCHAR(80) NOT NULL,
  unit       VARCHAR(20) NOT NULL,
  normal_min DECIMAL(7,2) NULL,
  normal_max DECIMAL(7,2) NULL,
  input_min  DECIMAL(7,2) NOT NULL,
  input_max  DECIMAL(7,2) NOT NULL,
  is_derived TINYINT(1) NOT NULL DEFAULT 0,      -- 1 = calculated by the system (BMI)
  sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- Transactions (document header + line items) ----------
CREATE TABLE health_records (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id  INT UNSIGNED NOT NULL,
  recorded_at DATETIME NOT NULL,
  source      ENUM('manual','device','doctor') NOT NULL DEFAULT 'manual',
  note        VARCHAR(255) NULL,
  created_by  INT UNSIGNED NULL,
  CONSTRAINT fk_rec_patient FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_rec_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_rec_patient_time (patient_id, recorded_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE health_record_values (
  record_id      INT UNSIGNED NOT NULL,
  metric_type_id SMALLINT UNSIGNED NOT NULL,
  value          DECIMAL(7,2) NOT NULL,
  PRIMARY KEY (record_id, metric_type_id),
  CONSTRAINT fk_val_record FOREIGN KEY (record_id) REFERENCES health_records(id) ON DELETE CASCADE,
  CONSTRAINT fk_val_metric FOREIGN KEY (metric_type_id) REFERENCES metric_types(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- Risk models (coefficients are data, not code) ----------
CREATE TABLE risk_models (
  id        SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code      VARCHAR(30) NOT NULL UNIQUE,           -- diabetes | cardio
  name_th   VARCHAR(100) NOT NULL,
  version   VARCHAR(20) NOT NULL,
  intercept DECIMAL(16,10) NOT NULL,
  threshold DECIMAL(10,4) NOT NULL DEFAULT 0,      -- y > threshold => high
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE risk_model_coefficients (
  model_id      SMALLINT UNSIGNED NOT NULL,
  feature       VARCHAR(40) NOT NULL,
  coefficient   DECIMAL(18,12) NOT NULL,
  default_value DECIMAL(12,6) NULL,                -- used when the user leaves it blank
  PRIMARY KEY (model_id, feature),
  CONSTRAINT fk_coef_model FOREIGN KEY (model_id) REFERENCES risk_models(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE risk_assessments (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id  INT UNSIGNED NOT NULL,
  model_id    SMALLINT UNSIGNED NOT NULL,
  assessed_at DATETIME NOT NULL,
  y_value     DECIMAL(12,6) NOT NULL,
  risk_level  ENUM('low','high') NOT NULL,
  inputs_json TEXT NOT NULL,
  assessed_by INT UNSIGNED NULL,
  CONSTRAINT fk_ra_patient FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_ra_model   FOREIGN KEY (model_id) REFERENCES risk_models(id),
  CONSTRAINT fk_ra_by      FOREIGN KEY (assessed_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_ra_patient (patient_id, assessed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- Workflow ----------
CREATE TABLE alerts (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id      INT UNSIGNED NOT NULL,
  doctor_id       INT UNSIGNED NULL,
  assessment_id   INT UNSIGNED NULL,
  severity        ENUM('info','warning','critical') NOT NULL DEFAULT 'warning',
  message         VARCHAR(255) NOT NULL,
  status          ENUM('open','acknowledged') NOT NULL DEFAULT 'open',
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  acknowledged_at DATETIME NULL,
  CONSTRAINT fk_alert_patient FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_alert_doctor  FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_alert_ra      FOREIGN KEY (assessment_id) REFERENCES risk_assessments(id) ON DELETE SET NULL,
  INDEX idx_alert_doctor (doctor_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE care_notes (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id INT UNSIGNED NOT NULL,
  doctor_id  INT UNSIGNED NOT NULL,
  topic      ENUM('general','diet','exercise','sleep','medication','follow_up') NOT NULL DEFAULT 'general',
  body       TEXT NOT NULL,                     -- one-way advice from doctor; patients cannot reply (no chat)
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  acknowledged_at DATETIME NULL,                -- patient pressed "รับทราบ"
  CONSTRAINT fk_note_patient FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_note_doctor  FOREIGN KEY (doctor_id)  REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- Care operations ----------
CREATE TABLE appointments (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id      INT UNSIGNED NOT NULL,
  doctor_id       INT UNSIGNED NOT NULL,
  organization_id INT UNSIGNED NULL,
  starts_at       DATETIME NOT NULL,
  duration_min    SMALLINT UNSIGNED NOT NULL DEFAULT 20,
  channel         ENUM('clinic','video','phone') NOT NULL DEFAULT 'clinic',
  reason          VARCHAR(255) NOT NULL,
  status          ENUM('requested','confirmed','completed','cancelled','no_show') NOT NULL DEFAULT 'requested',
  doctor_note     TEXT NULL,
  created_by      INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_appt_patient FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_appt_doctor  FOREIGN KEY (doctor_id)  REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_appt_org     FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE SET NULL,
  CONSTRAINT fk_appt_by      FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_appt_doctor_time (doctor_id, starts_at),
  INDEX idx_appt_patient_time (patient_id, starts_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Lab: catalog (master) -> order (document header) -> results (line items)
CREATE TABLE lab_tests (
  id         SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code       VARCHAR(30) NOT NULL UNIQUE,
  name_th    VARCHAR(100) NOT NULL,
  unit       VARCHAR(20) NOT NULL,
  normal_min DECIMAL(8,2) NULL,
  normal_max DECIMAL(8,2) NULL,
  is_active  TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE lab_orders (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id      INT UNSIGNED NOT NULL,
  doctor_id       INT UNSIGNED NULL,
  organization_id INT UNSIGNED NULL,
  ordered_at      DATETIME NOT NULL,
  collected_at    DATETIME NULL,
  status          ENUM('ordered','resulted','cancelled') NOT NULL DEFAULT 'ordered',
  note            VARCHAR(255) NULL,
  CONSTRAINT fk_lo_patient FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_lo_doctor  FOREIGN KEY (doctor_id)  REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_lo_org     FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE SET NULL,
  INDEX idx_lo_patient (patient_id, ordered_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE lab_results (
  order_id    INT UNSIGNED NOT NULL,
  lab_test_id SMALLINT UNSIGNED NOT NULL,
  value       DECIMAL(8,2) NOT NULL,
  PRIMARY KEY (order_id, lab_test_id),
  CONSTRAINT fk_lr_order FOREIGN KEY (order_id) REFERENCES lab_orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_lr_test  FOREIGN KEY (lab_test_id) REFERENCES lab_tests(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Medication: catalog (master) -> prescription -> daily intake log (adherence)
CREATE TABLE medications (
  id        SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name      VARCHAR(100) NOT NULL,
  strength  VARCHAR(40) NOT NULL,
  form      ENUM('tablet','capsule','injection','syrup','other') NOT NULL DEFAULT 'tablet',
  purpose_th VARCHAR(120) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_med (name, strength)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE prescriptions (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id    INT UNSIGNED NOT NULL,
  doctor_id     INT UNSIGNED NULL,
  medication_id SMALLINT UNSIGNED NOT NULL,
  dose          VARCHAR(60) NOT NULL,
  times_per_day TINYINT UNSIGNED NOT NULL DEFAULT 1,
  instructions  VARCHAR(255) NULL,
  start_date    DATE NOT NULL,
  end_date      DATE NULL,
  status        ENUM('active','stopped') NOT NULL DEFAULT 'active',
  CONSTRAINT fk_rx_patient FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_rx_doctor  FOREIGN KEY (doctor_id)  REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_rx_med     FOREIGN KEY (medication_id) REFERENCES medications(id),
  INDEX idx_rx_patient (patient_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE medication_intakes (
  prescription_id INT UNSIGNED NOT NULL,
  taken_on        DATE NOT NULL,
  doses_taken     TINYINT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (prescription_id, taken_on),
  CONSTRAINT fk_intake_rx FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Personal targets on any metric, set by the patient or their doctor
CREATE TABLE health_goals (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id     INT UNSIGNED NOT NULL,
  metric_type_id SMALLINT UNSIGNED NOT NULL,
  direction      ENUM('at_least','at_most') NOT NULL,
  target_value   DECIMAL(7,2) NOT NULL,
  start_date     DATE NOT NULL,
  end_date       DATE NULL,
  set_by         INT UNSIGNED NULL,
  status         ENUM('active','achieved','dropped') NOT NULL DEFAULT 'active',
  CONSTRAINT fk_goal_patient FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_goal_metric  FOREIGN KEY (metric_type_id) REFERENCES metric_types(id),
  CONSTRAINT fk_goal_by      FOREIGN KEY (set_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- PDPA ----------
-- Health data is sensitive personal data (PDPA section 26): processing needs explicit consent
-- per purpose, and withdrawal must be as easy as granting.
CREATE TABLE consent_purposes (
  code        VARCHAR(30) PRIMARY KEY,               -- service | share_doctor | research
  name_th     VARCHAR(120) NOT NULL,
  description TEXT NOT NULL,
  is_required TINYINT(1) NOT NULL DEFAULT 0,         -- required = account cannot work without it
  version     VARCHAR(10) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE consents (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      INT UNSIGNED NOT NULL,
  purpose_code VARCHAR(30) NOT NULL,
  version      VARCHAR(10) NOT NULL,
  granted_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  withdrawn_at DATETIME NULL,
  ip           VARCHAR(45) NULL,
  CONSTRAINT fk_consent_user    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_consent_purpose FOREIGN KEY (purpose_code) REFERENCES consent_purposes(code),
  INDEX idx_consent_user (user_id, purpose_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Data-subject requests (right to erasure etc.), handled by an admin
CREATE TABLE data_requests (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NULL,
  username    VARCHAR(50) NOT NULL,                  -- kept after the user row is erased
  type        ENUM('delete','correct','other') NOT NULL,
  detail      VARCHAR(500) NULL,
  status      ENUM('pending','done','rejected') NOT NULL DEFAULT 'pending',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_at DATETIME NULL,
  resolved_by INT UNSIGNED NULL,
  CONSTRAINT fk_dr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_dr_by   FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- System ----------
CREATE TABLE audit_logs (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NULL,
  action     VARCHAR(40) NOT NULL,
  entity     VARCHAR(40) NULL,
  entity_id  INT UNSIGNED NULL,
  detail     VARCHAR(255) NULL,
  ip         VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_audit_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE site_visits (
  visit_date DATE PRIMARY KEY,
  total      INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
