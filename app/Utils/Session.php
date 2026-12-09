<?php

declare(strict_types=1);

namespace App\Utils;

class Session
{
    public static function start(string $name = 'mbala_session'): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_name($name);
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
    }

    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public static function setUser(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => (int)$user['id'],
            'full_name' => $user['full_name'],
            'email' => $user['email'],
            'role' => $user['role'],
        ];
    }

    public static function syncUserProfile(string $fullName, string $email): void
    {
        if (!isset($_SESSION['user'])) {
            return;
        }

        $_SESSION['user']['full_name'] = $fullName;
        $_SESSION['user']['email'] = $email;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        session_destroy();
    }

    public static function hasRole(array $roles): bool
    {
        $user = self::user();
        if (!$user) {
            return false;
        }
        return in_array($user['role'], $roles, true);
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION['flashes'][] = [
            'type' => $type,
            'message' => $message,
        ];
    }

    public static function consumeFlashes(): array
    {
        $flashes = $_SESSION['flashes'] ?? [];
        unset($_SESSION['flashes']);
        return $flashes;
    }

    public static function setOldInput(array $input): void
    {
        unset($input['password'], $input['password_confirm'], $input['current_password'], $input['_csrf']);
        $_SESSION['old_input'] = $input;
    }

    public static function getOldInput(): array
    {
        $old = $_SESSION['old_input'] ?? [];
        unset($_SESSION['old_input']);
        return $old;
    }
}
