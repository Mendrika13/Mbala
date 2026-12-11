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

    public static function setFieldErrors(array $errors): void
    {
        $_SESSION['field_errors'] = $errors;
    }

    public static function getFieldErrors(): array
    {
        $errors = $_SESSION['field_errors'] ?? [];
        unset($_SESSION['field_errors']);
        return $errors;
    }

    public static function getOrCreateFormToken(string $key): string
    {
        $stored = $_SESSION['form_tokens'][$key] ?? null;
        if (is_array($stored) && isset($stored['token']) && !isset($stored['result_id'])) {
            return (string)$stored['token'];
        }

        $token = bin2hex(random_bytes(32));
        $_SESSION['form_tokens'][$key] = ['token' => $token];
        return $token;
    }

    public static function isFormTokenValid(string $key, string $submitted): bool
    {
        $stored = $_SESSION['form_tokens'][$key]['token'] ?? '';
        return is_string($stored) && $stored !== '' && hash_equals($stored, $submitted);
    }

    public static function rememberFormTokenResult(string $key, string $token, int $resultId): void
    {
        if (!self::isFormTokenValid($key, $token)) {
            return;
        }
        $_SESSION['form_tokens'][$key]['result_id'] = $resultId;
    }

    public static function getFormTokenResult(string $key, string $token): ?int
    {
        if (!self::isFormTokenValid($key, $token)) {
            return null;
        }
        $resultId = $_SESSION['form_tokens'][$key]['result_id'] ?? null;
        return is_int($resultId) ? $resultId : null;
    }
}
