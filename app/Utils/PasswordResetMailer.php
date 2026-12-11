<?php

declare(strict_types=1);

namespace App\Utils;

final class PasswordResetMailer
{
    private string $filePath;

    public function __construct(?string $filePath = null)
    {
        $this->filePath = $filePath ?? dirname(__DIR__) . '/log/password-reset-links.log';
    }

    public function sendLink(string $email, string $token): bool
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/\A[a-f0-9]{64}\z/i', $token)) {
            return false;
        }

        $directory = dirname($this->filePath);
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            return false;
        }

        $previousUmask = umask(0077);
        try {
            $handle = @fopen($this->filePath, 'ab');
            if ($handle === false) {
                return false;
            }

            try {
                if (!@chmod($this->filePath, 0600) || !flock($handle, LOCK_EX)) {
                    return false;
                }

                $line = sprintf(
                    "[%s] %s /mot-de-passe-reinitialiser?token=%s\n",
                    gmdate('Y-m-d H:i:s'),
                    mb_strtolower(trim($email)),
                    rawurlencode($token)
                );
                $written = fwrite($handle, $line);
                fflush($handle);
                flock($handle, LOCK_UN);

                return $written === strlen($line);
            } finally {
                fclose($handle);
            }
        } finally {
            umask($previousUmask);
        }
    }
}