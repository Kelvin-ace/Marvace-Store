<?php
declare(strict_types=1);
namespace Edaps;

final class Http {
    public static function start(): void {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            $sessionDir=dirname(__DIR__).'/storage/sessions';
            if (!is_dir($sessionDir)) mkdir($sessionDir,0700,true);
            session_save_path($sessionDir);
            ini_set('session.gc_maxlifetime','2592000');
            session_name('marvace_session');
            session_set_cookie_params(['httponly'=>true,'secure'=>\env_value('APP_ENV','local')==='production' || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off'),'samesite'=>'Lax','path'=>'/']);
            session_start();
        }
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-Frame-Options: SAMEORIGIN');
        header('Content-Security-Policy: frame-ancestors \'self\'');
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off') header('Strict-Transport-Security: max-age=31536000');
        $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';
        if (preg_match('~^/(?:admin|account|my-account|cart|checkout|payment|order-received)(?:/|$)~',$path)) header('Cache-Control: no-store, private');
        if (\env_value('APP_ENV','local') !== 'production') header('X-Robots-Tag: noindex, nofollow');
    }
    public static function rememberSession(): void {
        if (session_status()!==PHP_SESSION_ACTIVE) return;
        setcookie(session_name(),session_id(),['expires'=>time()+2592000,'path'=>'/','secure'=>\env_value('APP_ENV','local')==='production' || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off'),'httponly'=>true,'samesite'=>'Lax']);
    }
    public static function csrf(): string {
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
        return $_SESSION['csrf'];
    }
    public static function verifyCsrf(): void {
        if (!hash_equals(self::csrf(), (string)($_POST['_csrf']??''))) self::abort(419,'Your session expired. Please try again.');
    }
    public static function redirect(string $path): never {
        if (!str_starts_with($path,'/') || str_starts_with($path,'//')) self::abort(400,'Invalid redirect');
        header('Location: '.$path, true, 303); exit;
    }
    public static function abort(int $status, string $message): never {
        http_response_code($status); header('Content-Type: text/plain; charset=UTF-8'); echo $message; exit;
    }
    public static function render(string $view, array $data=[]): void {
        $path = dirname(__DIR__) . '/resources/views/' . $view . '.php';
        if (!is_file($path)) self::abort(500,'View unavailable');
        extract($data, EXTR_SKIP);
        require dirname(__DIR__) . '/resources/views/layout.php';
    }
}
