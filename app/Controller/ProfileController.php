<?php

declare(strict_types=1);

namespace App\Controller;

use App\Middleware\AuthMiddleware;
use App\Model\AuditLog;
use App\Model\User;
use App\Utils\EmailVerificationMailer;
use App\Utils\Session;
use App\Utils\Validator;
use Flight;
use PDOException;

class ProfileController
{
    public function edit(): void
    {
        $user = $this->authenticatedUser();
        if ($user === null) {
            return;
        }

        $this->render($user, ['full_name' => $user['full_name'], 'email' => $user['email']]);
    }

    public function update(): void
    {
        $user = $this->authenticatedUser();
        if ($user === null) {
            return;
        }

        $fullName = $this->postString('full_name');
        $email = mb_strtolower($this->postString('email'));
        $errors = [];

        if ($fullName === '' || mb_strlen($fullName) < 2) {
            $errors['full_name'] = 'Le nom doit contenir au moins 2 caractères.';
        } elseif (mb_strlen($fullName) > 120) {
            $errors['full_name'] = 'Le nom ne peut pas dépasser 120 caractères.';
        }

        if ($email === '' || !Validator::isValidEmail($email)) {
            $errors['email'] = 'Veuillez saisir une adresse e-mail valide.';
        } elseif (mb_strlen($email) > 180) {
            $errors['email'] = 'L’adresse e-mail ne peut pas dépasser 180 caractères.';
        }

        $users = new User();
        if (!isset($errors['email']) && (
            $users->emailExists($email, (int)$user['id'])
            || $users->pendingEmailExists($email, (int)$user['id'])
        )) {
            $errors['email'] = 'Cette adresse e-mail est déjà associée à un compte.';
        }

        if ($errors !== []) {
            $this->render($user, ['full_name' => $fullName, 'email' => $email], $errors);
            return;
        }

        $emailChanged = mb_strtolower((string)$user['email']) !== $email;
        try {
            if ($emailChanged) {
                $token = $users->requestEmailChange((int)$user['id'], $fullName, $email);
                if (!(new EmailVerificationMailer())->sendLink($email, $token)) {
                    $users->clearEmailVerificationToken((int)$user['id']);
                    $users->clearPendingEmail((int)$user['id']);
                    $this->render($user, ['full_name' => $fullName, 'email' => $email], [
                        'email' => 'Impossible d’envoyer le lien de confirmation. Réessayez plus tard.',
                    ]);
                    return;
                }
            } else {
                $users->updateProfile((int)$user['id'], $fullName, $user['email']);
            }
        } catch (PDOException $exception) {
            if (!$users->emailExists($email, (int)$user['id'])
                && !$users->pendingEmailExists($email, (int)$user['id'])) {
                throw $exception;
            }

            $this->render($user, ['full_name' => $fullName, 'email' => $email], [
                'email' => 'Cette adresse e-mail est déjà associée à un compte.',
            ]);
            return;
        }

        Session::syncUserProfile($fullName, $user['email']);
        (new AuditLog())->log(
            (int)$user['id'],
            'PROFILE_UPDATE',
            'users',
            (int)$user['id'],
            $emailChanged
                ? 'Mise à jour du nom et demande de changement d’adresse e-mail'
                : 'Mise à jour du nom'
        );
        Session::flash(
            'success',
            $emailChanged
                ? 'Votre adresse active est conservée. Confirmez la nouvelle adresse avec le lien envoyé.'
                : 'Votre profil a été mis à jour.'
        );
        Flight::redirect('/profile');
    }

    public function changePassword(): void
    {
        $user = $this->authenticatedUser();
        if ($user === null) {
            return;
        }

        $currentPassword = $this->postString('current_password', false);
        $newPassword = $this->postString('new_password', false);
        $confirmation = $this->postString('password_confirm', false);
        $errors = [];

        if ($currentPassword === '') {
            $errors['current_password'] = 'Saisissez votre mot de passe actuel.';
        }
        if ($newPassword === '' || mb_strlen($newPassword) < 8) {
            $errors['new_password'] = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
        } elseif (strlen($newPassword) > 72) {
            $errors['new_password'] = 'Le nouveau mot de passe ne peut pas dépasser 72 octets.';
        }
        if ($confirmation === '') {
            $errors['password_confirm'] = 'Confirmez votre nouveau mot de passe.';
        } elseif ($newPassword !== $confirmation) {
            $errors['password_confirm'] = 'La confirmation ne correspond pas au nouveau mot de passe.';
        }

        if ($errors !== []) {
            $this->render($user, ['full_name' => $user['full_name'], 'email' => $user['email']], [], $errors);
            return;
        }

        if (!(new User())->changePassword((int)$user['id'], $currentPassword, $newPassword)) {
            $this->render(
                $user,
                ['full_name' => $user['full_name'], 'email' => $user['email']],
                [],
                ['current_password' => 'Le mot de passe actuel est incorrect ou a été modifié.']
            );
            return;
        }

        (new AuditLog())->log(
            (int)$user['id'],
            'PASSWORD_CHANGE',
            'users',
            (int)$user['id'],
            'Mot de passe modifié depuis le profil'
        );
        Session::flash('success', 'Votre mot de passe a été modifié.');
        Flight::redirect('/profile');
    }

    private function authenticatedUser(): ?array
    {
        $sessionUser = AuthMiddleware::requireAuth();
        $user = (new User())->findById((int)$sessionUser['id']);
        if ($user === null) {
            Flight::notFound();
            return null;
        }
        if (empty($user['email_verified_at'])) {
            Session::flash('error', 'Confirmez votre adresse e-mail avant d’accéder à votre profil.');
            Flight::redirect('/connexion');
            return null;
        }

        return $user;
    }

    private function postString(string $key, bool $trim = true): string
    {
        $value = $_POST[$key] ?? '';

        if (!is_string($value)) {
            return '';
        }

        return $trim ? trim($value) : $value;
    }

    private function render(
        array $user,
        array $profileValues,
        array $profileErrors = [],
        array $passwordErrors = []
    ): void {
        Flight::renderView('profile/edit.twig', [
            'user' => $user,
            'profile_values' => $profileValues,
            'profile_errors' => $profileErrors,
            'password_errors' => $passwordErrors,
        ]);
    }
}
