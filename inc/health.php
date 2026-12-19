<?php
// Health domain helpers: metrics, readings, risk models, access rules.

function metric_types(): array
{
    static $m = null;
    return $m ??= array_column(q('SELECT * FROM metric_types ORDER BY sort_order')->fetchAll(), null, 'code');
}

/** Metrics shown on dashboards (weight/height are inputs, BMI stands for them). */
function chart_metrics(): array
{
    return array_filter(metric_types(), fn($m) => $m['normal_min'] !== null);
}

/** Latest value of every metric for a patient: code => [value, recorded_at]. */
function latest_values(int $patientId): array
{
    $rows = q('SELECT mt.code, v.value, r.recorded_at
                 FROM health_record_values v
                 JOIN health_records r ON r.id = v.record_id
                 JOIN metric_types mt ON mt.id = v.metric_type_id
                WHERE r.patient_id = ?
                  AND r.recorded_at = (SELECT MAX(r2.recorded_at) FROM health_records r2
                                         JOIN health_record_values v2 ON v2.record_id = r2.id
                                        WHERE r2.patient_id = r.patient_id AND v2.metric_type_id = v.metric_type_id)',
              [$patientId])->fetchAll();
    $out = [];
    foreach ($rows as $r) $out[$r['code']] = ['value' => (float)$r['value'], 'at' => $r['recorded_at']];
    return $out;
}

/** Time series for one metric, oldest first: [[unix_ms, value], ...]. */
function metric_series(int $patientId, string $code, int $days = 90): array
{
    $rows = q('SELECT r.recorded_at, v.value FROM health_record_values v
                 JOIN health_records r ON r.id = v.record_id
                 JOIN metric_types mt ON mt.id = v.metric_type_id
                WHERE r.patient_id = ? AND mt.code = ? AND r.recorded_at >= NOW() - INTERVAL ? DAY
                ORDER BY r.recorded_at', [$patientId, $code, $days])->fetchAll();
    return array_map(fn($r) => [strtotime($r['recorded_at']) * 1000, (float)$r['value']], $rows);
}

/** low | normal | high against the metric's normal range. */
function metric_status(array $m, ?float $v): string
{
    if ($v === null || $m['normal_min'] === null) return 'none';
    if ($v < (float)$m['normal_min']) return 'low';
    if ($v > (float)$m['normal_max']) return 'high';
    return 'normal';
}

const STATUS_TH = ['low' => 'ต่ำกว่าเกณฑ์', 'normal' => 'อยู่ในเกณฑ์', 'high' => 'สูงกว่าเกณฑ์', 'none' => 'ยังไม่มีข้อมูล'];

function fmt_num(?float $v): string
{
    if ($v === null) return '—';
    return rtrim(rtrim(number_format($v, 1), '0'), '.');
}

/**
 * Monitor-style sparkline: line over a shaded normal band. Pure SVG, no library.
 */
function sparkline(array $series, array $m, int $w = 220, int $h = 44): string
{
    $vals = array_column($series, 1);
    if (count($vals) < 2) return '<svg class="spark" viewBox="0 0 ' . $w . ' ' . $h . '" aria-hidden="true"></svg>';
    $lo = min(array_merge($vals, [(float)$m['normal_min']])); $hi = max(array_merge($vals, [(float)$m['normal_max']]));
    $pad = ($hi - $lo) * 0.15 ?: 1; $lo -= $pad; $hi += $pad;
    $y = fn($v) => round($h - ($v - $lo) / ($hi - $lo) * $h, 1);
    $n = count($vals) - 1;
    $pts = [];
    foreach ($vals as $i => $v) $pts[] = round($i / $n * $w, 1) . ',' . $y($v);
    $bandTop = $y((float)$m['normal_max']); $bandH = $y((float)$m['normal_min']) - $bandTop;
    $last = end($pts);
    [$lx, $ly] = explode(',', $last);
    return '<svg class="spark" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" aria-hidden="true">'
        . '<rect class="spark-band" x="0" y="' . $bandTop . '" width="' . $w . '" height="' . $bandH . '"/>'
        . '<polyline class="spark-line" points="' . implode(' ', $pts) . '"/>'
        . '<circle class="spark-dot" cx="' . $lx . '" cy="' . $ly . '" r="3"/></svg>';
}

// ---------- Risk models ----------

function risk_model(string $code): array
{
    $m = q('SELECT * FROM risk_models WHERE code = ? AND is_active = 1', [$code])->fetch();
    if (!$m) throw new RuntimeException("Unknown risk model $code");
    $m['coef'] = array_column(q('SELECT * FROM risk_model_coefficients WHERE model_id = ?', [$m['id']])->fetchAll(), null, 'feature');
    return $m;
}

/** Linear model: y = intercept + Σ coefficient × feature. Blank features fall back to default_value, else 0. */
function risk_compute(array $model, array $features): array
{
    $y = (float)$model['intercept'];
    $used = [];
    foreach ($model['coef'] as $f => $c) {
        $x = $features[$f] ?? null;
        if ($x === null || $x === '') $x = $c['default_value'] !== null ? (float)$c['default_value'] : 0.0;
        $used[$f] = (float)$x;
        $y += (float)$c['coefficient'] * (float)$x;
    }
    return ['y' => $y, 'level' => $y > (float)$model['threshold'] ? 'high' : 'low', 'inputs' => $used];
}

function latest_risks(int $patientId): array
{
    $rows = q('SELECT rm.code, rm.name_th, ra.risk_level, ra.y_value, ra.assessed_at
                 FROM risk_assessments ra JOIN risk_models rm ON rm.id = ra.model_id
                WHERE ra.patient_id = ? AND ra.assessed_at = (SELECT MAX(assessed_at) FROM risk_assessments
                                                              WHERE patient_id = ra.patient_id AND model_id = ra.model_id)',
              [$patientId])->fetchAll();
    return array_column($rows, null, 'code');
}

// ---------- Access ----------

// ---------- PDPA consent ----------

function has_consent(int $userId, string $purpose): bool
{
    return (bool)q('SELECT 1 FROM consents WHERE user_id = ? AND purpose_code = ? AND withdrawn_at IS NULL',
                   [$userId, $purpose])->fetchColumn();
}

function grant_consent(int $userId, string $purpose): void
{
    if (has_consent($userId, $purpose)) return;
    q('INSERT INTO consents (user_id, purpose_code, version, ip)
       SELECT ?, code, version, ? FROM consent_purposes WHERE code = ?', [$userId, $_SERVER['REMOTE_ADDR'] ?? null, $purpose]);
}

function withdraw_consent(int $userId, string $purpose): void
{
    q('UPDATE consents SET withdrawn_at = NOW() WHERE user_id = ? AND purpose_code = ? AND withdrawn_at IS NULL', [$userId, $purpose]);
}

// ---------- Access ----------

/**
 * Admin sees everyone; a patient sees only themself; a doctor sees a patient only while
 * assigned to them AND the patient keeps the share_doctor consent (PDPA s.26).
 */
function can_view_patient(array $u, int $patientId): bool
{
    if ($u['role'] === 'admin') return true;
    if ($u['role'] === 'patient') return $u['id'] === $patientId;
    return (bool)q("SELECT 1 FROM care_assignments ca
                     JOIN consents c ON c.user_id = ca.patient_id AND c.purpose_code = 'share_doctor' AND c.withdrawn_at IS NULL
                    WHERE ca.doctor_id = ? AND ca.patient_id = ? AND ca.ended_at IS NULL",
                   [$u['id'], $patientId])->fetchColumn();
}

function patient_or_404(int $id): array
{
    $p = q("SELECT u.* FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND r.code = 'patient'", [$id])->fetch();
    if (!$p) { http_response_code(404); exit('ไม่พบผู้ใช้งานนี้'); }
    return $p;
}

// ---------- Care operations ----------

const APPT_STATUS = ['requested' => 'รอยืนยัน', 'confirmed' => 'ยืนยันแล้ว', 'completed' => 'เสร็จสิ้น', 'cancelled' => 'ยกเลิก', 'no_show' => 'ไม่มาตามนัด'];
const APPT_TAG = ['requested' => 'low', 'confirmed' => 'normal', 'completed' => 'none', 'cancelled' => 'none', 'no_show' => 'high-risk'];
const CHANNEL_TH = ['clinic' => 'ที่คลินิก', 'video' => 'วิดีโอคอล', 'phone' => 'โทรศัพท์'];
const GOAL_DIR_TH = ['at_least' => 'อย่างน้อย', 'at_most' => 'ไม่เกิน'];

function appointments_for(string $col, int $id, string $where = '1=1', array $params = []): array
{
    return q("SELECT a.*, CONCAT(p.first_name, ' ', p.last_name) AS patient, CONCAT(d.first_name, ' ', d.last_name) AS doctor, o.name AS org
                FROM appointments a JOIN users p ON p.id = a.patient_id JOIN users d ON d.id = a.doctor_id
                LEFT JOIN organizations o ON o.id = a.organization_id
               WHERE a.$col = ? AND $where ORDER BY a.starts_at", array_merge([$id], $params))->fetchAll();
}

/** Lab results of a patient: [order rows with 'items' => [code => [name, unit, value, flag]]], newest first. */
function lab_history(int $patientId, int $limit = 12): array
{
    $orders = q("SELECT lo.*, CONCAT(d.first_name, ' ', d.last_name) AS doctor, o.name AS org FROM lab_orders lo
                   LEFT JOIN users d ON d.id = lo.doctor_id LEFT JOIN organizations o ON o.id = lo.organization_id
                  WHERE lo.patient_id = ? AND lo.status <> 'cancelled' ORDER BY lo.ordered_at DESC LIMIT $limit", [$patientId])->fetchAll();
    foreach ($orders as &$o) {
        $o['items'] = [];
        foreach (q('SELECT t.code, t.name_th, t.unit, t.normal_min, t.normal_max, r.value FROM lab_results r
                     JOIN lab_tests t ON t.id = r.lab_test_id WHERE r.order_id = ? ORDER BY t.id', [$o['id']])->fetchAll() as $it) {
            $it['flag'] = metric_status($it, (float)$it['value']);
            $o['items'][$it['code']] = $it;
        }
    }
    return $orders;
}

/** Share of prescribed doses taken over the last $days days (0–100), null if nothing prescribed. */
function adherence(int $patientId, int $days = 30): ?int
{
    $row = q("SELECT SUM(p.times_per_day * (DATEDIFF(LEAST(CURDATE(), COALESCE(p.end_date, CURDATE())),
                     GREATEST(p.start_date, CURDATE() - INTERVAL ? DAY)) + 1)) AS due,
                     (SELECT COALESCE(SUM(i.doses_taken), 0) FROM medication_intakes i JOIN prescriptions p2 ON p2.id = i.prescription_id
                       WHERE p2.patient_id = ? AND i.taken_on >= CURDATE() - INTERVAL ? DAY) AS taken
                FROM prescriptions p WHERE p.patient_id = ? AND COALESCE(p.end_date, CURDATE()) >= CURDATE() - INTERVAL ? DAY",
             [$days, $patientId, $days, $patientId, $days])->fetch();
    return $row['due'] > 0 ? (int)min(100, round($row['taken'] / $row['due'] * 100)) : null;
}

/** Goal progress: 7-day average of the metric against the target. */
function goal_progress(array $g, int $patientId): array
{
    $avg = q('SELECT AVG(v.value) FROM health_record_values v JOIN health_records r ON r.id = v.record_id
               WHERE r.patient_id = ? AND v.metric_type_id = ? AND r.recorded_at >= NOW() - INTERVAL 7 DAY',
             [$patientId, $g['metric_type_id']])->fetchColumn();
    $avg = $avg === null ? null : (float)$avg;
    $met = $avg !== null && ($g['direction'] === 'at_least' ? $avg >= $g['target_value'] : $avg <= $g['target_value']);
    $pct = $avg === null ? 0 : ($g['direction'] === 'at_least' ? $avg / $g['target_value'] : $g['target_value'] / max($avg, 0.01));
    return ['avg' => $avg, 'met' => $met, 'pct' => (int)min(100, round($pct * 100))];
}

const ADVICE_TOPIC_TH = ['general' => 'ทั่วไป', 'diet' => 'อาหาร', 'exercise' => 'ออกกำลังกาย', 'sleep' => 'การนอน', 'medication' => 'การใช้ยา', 'follow_up' => 'การติดตามอาการ'];

function unacknowledged_advice(int $patientId): int
{
    return (int)q('SELECT COUNT(*) FROM care_notes WHERE patient_id = ? AND acknowledged_at IS NULL', [$patientId])->fetchColumn();
}
