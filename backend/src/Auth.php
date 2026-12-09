<?php
declare(strict_types=1);

namespace Bbs;

/**
 * Admin login with a PHP session.
 *
 * - Passwords: password_hash()/password_verify() (bcrypt/argon, upgraded automatically).
 * - Session cookie: HttpOnly, SameSite=Strict, Secure on HTTPS, only sent to /admin/.
 * - CSRF: every changing request must send the session's token in X-CSRF-Token.
 * - Brute force: max. 5 failed logins per IP and 30 overall per 15 minutes.
 * - Sessions end after 4 hours without activity.
 */
final class Auth
{
    private const IDLE_SECONDS = 4 * 3600;
    private const WINDOW = 15 * 60;
    private const MAX_PER_IP = 5;
    private const MAX_TOTAL = 30;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name('bbs_admin');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/admin/',
            'secure'   => self::isHttps(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) self::IDLE_SECONDS);
        session_start();

        if (isset($_SESSION['user']) && time() - (int) ($_SESSION['seen'] ?? 0) > self::IDLE_SECONDS) {
            self::logout();
            session_start();
        }
        $_SESSION['seen'] = time();
    }

    /** @return array{user: string, csrf: string}|null */
    public static function current(): ?array
    {
        self::start();
        if (!isset($_SESSION['user'])) {
            return null;
        }
        return ['user' => (string) $_SESSION['user'], 'csrf' => (string) $_SESSION['csrf']];
    }

    /** @return array{user: string, csrf: string} */
    public static function login(string $username, string $password, string $ip): array
    {
        $now = time();
        Db::run('DELETE FROM login_attempts WHERE at < ?', [$now - 86400]);
        $perIp = (int) Db::one('SELECT COUNT(*) n FROM login_attempts WHERE ip = ? AND at > ?', [$ip, $now - self::WINDOW])['n'];
        $total = (int) Db::one('SELECT COUNT(*) n FROM login_attempts WHERE at > ?', [$now - self::WINDOW])['n'];
        if ($perIp >= self::MAX_PER_IP || $total >= self::MAX_TOTAL) {
            throw new HttpError(429, 'Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen.');
        }

        $user = Db::one('SELECT * FROM users WHERE username = ?', [$username]);
        // Verify against a dummy hash for unknown users, so timing does not reveal valid names.
        $hash = $user['password_hash'] ?? '$2y$12$Ctksc8jwf6Pt1NS3VtZL6OkaexvLcy5EPaMHsNw9UX84wMbvx7c7i';
        if (!password_verify($password, $hash) || $user === null) {
            Db::run('INSERT INTO login_attempts (ip, at) VALUES (?, ?)', [$ip, $now]);
            throw new HttpError(401, 'Benutzername oder Passwort falsch.');
        }
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            Db::run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        Db::run('DELETE FROM login_attempts WHERE ip = ?', [$ip]);

        self::start();
        session_regenerate_id(true);
        $_SESSION['user'] = $user['username'];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        return ['user' => (string) $user['username'], 'csrf' => $_SESSION['csrf']];
    }

    public static function logout(): void
    {
        self::start();
        $_SESSION = [];
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'],
            'httponly' => true, 'samesite' => 'Strict',
        ]);
        session_destroy();
    }

    public static function checkCsrf(string $token): bool
    {
        return isset($_SESSION['csrf']) && hash_equals((string) $_SESSION['csrf'], $token);
    }

    public static function setPassword(string $username, string $password): void
    {
        if (strlen($password) < 12) {
            throw new \InvalidArgumentException('Das Passwort muss mindestens 12 Zeichen lang sein.');
        }
        Db::run('INSERT INTO users (username, password_hash) VALUES (?, ?)
                 ON CONFLICT(username) DO UPDATE SET password_hash = excluded.password_hash',
            [$username, password_hash($password, PASSWORD_DEFAULT)]);
    }

    private static function isHttps(): bool
    {
        return ($_SERVER['HTTPS'] ?? '') === 'on'
            || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
            || ($_SERVER['SERVER_PORT'] ?? '') === '443';
    }
}
