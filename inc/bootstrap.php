<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
$CFG = require APP_ROOT . '/config.php';

ini_set('display_errors', $CFG['debug'] ? '1' : '0');
error_reporting(E_ALL);
date_default_timezone_set('Asia/Bangkok');
// Own cookie name: other PHP apps on the same host (e.g. ~user/ projects) must not share this session
session_name('phealth_sid');
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);

// URL prefix of the app, so it works at / , /health-erp/ or /~user/M2/erp/ without config
$rel = str_replace('\\', '/', substr((string)realpath($_SERVER['SCRIPT_FILENAME']), strlen((string)realpath(APP_ROOT))));
define('BASE', rtrim(substr($_SERVER['SCRIPT_NAME'], 0, strlen($_SERVER['SCRIPT_NAME']) - strlen($rel)), '/'));

function db(): PDO
{
    static $pdo = null;
    global $CFG;
    if ($pdo === null) {
        $dsn = "mysql:host={$CFG['db_host']};port={$CFG['db_port']};dbname={$CFG['db_name']};charset=utf8mb4";
        $pdo = new PDO($dsn, $CFG['db_user'], $CFG['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+07:00'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function url(string $path = ''): string { return BASE . '/' . ltrim($path, '/'); }
function redirect(string $path): void { header('Location: ' . url($path)); exit; }

function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function take_flashes(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

function csrf_token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_check(): void
{
    if (!hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('คำขอหมดอายุ กรุณากลับไปหน้าก่อนหน้าแล้วลองอีกครั้ง');
    }
}

function user(): ?array { $u = $_SESSION['user'] ?? null; return is_array($u) && isset($u['role']) ? $u : null; }

const HOME_BY_ROLE = ['patient' => 'patient/home.php', 'doctor' => 'doctor/patients.php', 'admin' => 'admin/home.php'];

function require_role(string ...$roles): array
{
    $u = user();
    if (!$u) { flash('info', 'กรุณาเข้าสู่ระบบก่อนใช้งาน'); redirect('login.php'); }
    if ($roles && !in_array($u['role'], $roles, true)) { http_response_code(403); redirect(HOME_BY_ROLE[$u['role']]); }
    return $u;
}

function audit(string $action, ?string $entity = null, ?int $entityId = null, ?string $detail = null): void
{
    q('INSERT INTO audit_logs (user_id, action, entity, entity_id, detail, ip) VALUES (?,?,?,?,?,?)',
      [user()['id'] ?? null, $action, $entity, $entityId, $detail, $_SERVER['REMOTE_ADDR'] ?? null]);
}

function track_visit(): void
{
    q('INSERT INTO site_visits (visit_date, total) VALUES (CURDATE(), 1) ON DUPLICATE KEY UPDATE total = total + 1');
}

function age_from(?string $birth): ?int { return $birth ? (new DateTime($birth))->diff(new DateTime())->y : null; }
function thai_date(?string $dt, bool $time = false): string
{
    if (!$dt) return '—';
    $m = ['ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
    $t = strtotime($dt);
    return (int)date('j', $t) . ' ' . $m[(int)date('n', $t) - 1] . ' ' . (date('Y', $t) + 543) . ($time ? ' ' . date('H:i', $t) : '');
}

require __DIR__ . '/health.php';
require __DIR__ . '/layout.php';
