<?php
/**
 * HospiConnect v3.0 — Configuration technique
 * Ce fichier ne contient QUE la connexion à la base et l'URL de l'application.
 * Tout le reste (nom de la clinique, email, SMS, sécurité, files d'attente…)
 * se règle dans l'interface : Administration → Paramètres.
 */

// ─── Base de données ────────────────────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_NAME', 'hospiconnect');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// ─── URL de l'application (adresse utilisée par les navigateurs) ────────────
// Poste unique : http://localhost/hospiconnect
// Réseau local : http://IP-DU-SERVEUR/hospiconnect  (ex : http://192.168.1.10/hospiconnect)
define('APP_URL', 'http://localhost/hospiconnect');

define('APP_NAME', 'HospiConnect');
define('APP_VERSION', '3.0');

// ─── Chemins ────────────────────────────────────────────────────────────────
define('ROOT_PATH', dirname(__DIR__));
define('INCLUDES_PATH', ROOT_PATH . '/includes');
define('ASSETS_PATH', ROOT_PATH . '/assets');
define('STORAGE_PATH', ROOT_PATH . '/storage');

// ─── Paramètres enregistrés en base (modifiables depuis l'interface) ────────
function _hc_load_params(): array {
    try {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
                       [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        return $pdo->query('SELECT cle, valeur FROM parametres')->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (Throwable $e) {
        return [];
    }
}
$GLOBALS['HC_PARAMS'] = _hc_load_params();
function _s(string $k, $d) { return $GLOBALS['HC_PARAMS'][$k] ?? $d; }

define('APP_ETABLISSEMENT', _s('etablissement', 'Ma Clinique'));

// Sécurité
define('SESSION_LIFETIME', max(5, (int)_s('session_minutes', 30)) * 60);
define('MAX_LOGIN_ATTEMPTS', max(3, (int)_s('max_login_attempts', 5)));
define('LOCKOUT_DURATION', max(1, (int)_s('lockout_minutes', 15)) * 60);

// File d'attente
define('WAIT_ALERT_MINUTES', max(5, (int)_s('wait_alert_minutes', 45)));
define('MAX_QUEUE_ALERT', max(5, (int)_s('max_queue_alert', 20)));
define('POLLING_INTERVAL', max(5, (int)_s('polling_seconds', 15)) * 1000);

// Email SMTP
define('SMTP_HOST', _s('smtp_host', 'smtp.gmail.com'));
define('SMTP_PORT', (int)_s('smtp_port', 587));
define('SMTP_USER', _s('smtp_user', ''));
define('SMTP_PASS', _s('smtp_pass', ''));
define('SMTP_FROM', _s('smtp_from', 'noreply@example.com'));
define('SMTP_FROM_NAME', _s('smtp_from_name', APP_ETABLISSEMENT));
define('EMAIL_MAX_RETRIES', 3);

// SMS
define('SMS_PROVIDER', _s('sms_provider', 'log'));
define('SMS_API_USER', _s('sms_api_user', ''));
define('SMS_API_KEY', _s('sms_api_key', ''));
define('SMS_SENDER', _s('sms_sender', 'Clinique'));
define('SMS_API_URL', _s('sms_api_url', 'https://passerelle.example/send?to={to}&msg={msg}&key={key}'));

// ─── Fuseau horaire ─────────────────────────────────────────────────────────
date_default_timezone_set(_s('timezone', 'Africa/Douala'));

// ─── Session sécurisée ──────────────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_strict_mode', 1);
    session_start();
}
