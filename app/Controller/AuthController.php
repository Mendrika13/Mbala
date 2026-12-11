<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\AuditLog;
use App\Model\User;
use App\Utils\EmailVerificationMailer;
use App\Utils\PasswordResetMailer;
use App\Utils\Session;
use App\Utils\Validator;
use Flight;

class AuthController
{
    public function registerForm(): void
    {
        if (Session::user()) {
            Flight::redirect('/');
            return;
        }
        Flight::renderView('auth/register.twig', ['old' => Session::getOldInput()]);
    }

    public function register(): void
    {
        $fullName = Validator::cleanString($_POST['full_name'] ?? '', 120);
        $email = Validator::cleanString($_POST['email'] ?? '', 180);
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['password_confirm'] ?? '');

        Session::setOldInput($_POST);

        if (mb_strlen($fullName) < 2) {
            Session::flash('error', 'Le nom complet doit contenir au moins 2 caractères.');
            Flight::redirect('/inscription');
            return;
        }
        if (!Validator::isValidEmail($email)) {
            Session::flash('error', 'Veuillez saisir une adresse e-mail valide.');
            Flight::redirect('/inscription');
            return;
        }
        if (mb_strlen($password) < 8) {
            Session::flash('error', 'Le mot de passe doit contenir au moins 8 caractères.');
            Flight::redirect('/inscription');
            return;
        }
        if ($password !== $confirm) {
            Session::flash('error', 'La confirmation du mot de passe ne correspond pas.');
            Flight::redirect('/inscription');
            return;
        }

        $userModel = new User();
        if ($userModel->findByEmailWithAuth($email)) {
            Session::flash('error', 'Cette adresse e-mail est déjà associée à un compte.');
            Flight::redirect('/inscription');
            return;
        }

        // RG-03 : rôle forcé à 'utilisateur' côté serveur
        $userId = $userModel->create($fullName, $email, $password);
        $this->sendEmailVerification($userModel, $userId, $email);

        (new AuditLog())->log($userId, 'REGISTER', 'users', $userId, 'Inscription du compte en attente de vérification.');
        Session::flash('success', 'Votre compte a été créé. Consultez votre e-mail pour confirmer votre adresse.');
        Flight::redirect('/connexion');
    }

    public function loginForm(): void
    {
        if (Session::user()) {
            Flight::redirect('/');
            return;
        }
        Flight::renderView('auth/login.twig', ['old' => Session::getOldInput()]);
    }

    public function login(): void
    {
        $email = Validator::cleanString($_POST['email'] ?? '', 180);
        $password = (string)($_POST['password'] ?? '');
        Session::setOldInput(['email' => $email]);

        $userModel = new User();
        $user = $userModel->findByEmailWithAuth($email);

        // RG-02 : message neutre, pas de révélation sur l'existence de l'e-mail
        $genericError = 'Identifiants incorrects ou compte temporairement indisponible.';

        if (!$user) {
            (new AuditLog())->log(null, 'LOGIN_FAILED_UNKNOWN', 'users', null, 'Échec de connexion sur un identifiant inconnu.');
            Session::flash('error', $genericError);
            Flight::redirect('/connexion');
            return;
        }

        if ((int)$user['is_active'] !== 1) {
            (new AuditLog())->log((int)$user['id'], 'LOGIN_BLOCKED_INACTIVE', 'users', (int)$user['id'], 'Connexion refusée : compte désactivé.');
            Session::flash('error', $genericError);
            Flight::redirect('/connexion');
            return;
        }

        if (!empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
            (new AuditLog())->log((int)$user['id'], 'LOGIN_BLOCKED_LOCKED', 'users', (int)$user['id'], 'Connexion refusée : compte temporairement verrouillé.');
            Session::flash('error', $genericError);
            Flight::redirect('/connexion');
            return;
        }

        if (empty($user['email_verified_at'])) {
            Session::flash('error', 'Confirmez votre adresse e-mail avant de vous connecter.');
            Flight::redirect('/connexion');
            return;
        }

        if (!password_verify($password, $user['password_hash'])) {
            $userModel->recordFailedLogin((int)$user['id'], (int)$user['failed_attempts']);
            (new AuditLog())->log((int)$user['id'], 'LOGIN_FAILED', 'users', (int)$user['id'], 'Échec de connexion');
            Session::flash('error', $genericError);
            Flight::redirect('/connexion');
            return;
        }

        $userModel->resetLoginAttempts((int)$user['id']);
        Session::setUser($user);
        (new AuditLog())->log((int)$user['id'], 'LOGIN', 'users', (int)$user['id'], 'Connexion réussie');

        Session::flash('success', "Bonjour {$user['full_name']} !");
        Flight::redirect('/clients');
    }

    public function logout(): void
    {
        $user = Session::user();
        if ($user) {
            (new AuditLog())->log((int)$user['id'], 'LOGOUT', 'users', (int)$user['id'], 'Déconnexion');
        }
        Session::logout();
        Session::start($_ENV['SESSION_NAME'] ?? 'mbala_session');
        Session::flash('success', 'Vous avez été déconnecté.');
        Flight::redirect('/connexion');
    }

    public function forgotPasswordForm(): void
    {
        Flight::renderView('auth/forgot_password.twig');
    }

    public function forgotPassword(): void
    {
        $email = Validator::cleanString($_POST['email'] ?? '', 180);
        $userModel = new User();
        $ipAddress = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $rateLimited = $userModel->isPasswordResetRateLimited($email, $ipAddress);
        if (!$rateLimited) {
            $userModel->recordPasswordResetRequest($email, $ipAddress);
        }
        $user = Validator::isValidEmail($email) ? $userModel->findByEmailWithAuth($email) : null;

        if (!$rateLimited && $user && (int)$user['is_active'] === 1) {
            $token = $userModel->createPasswordResetToken((int)$user['id']);
            if ((new PasswordResetMailer())->sendLink($email, $token)) {
                (new AuditLog())->log((int)$user['id'], 'PASSWORD_RESET_REQUEST', 'users', (int)$user['id'], 'Demande de réinitialisation enregistrée.');
            } else {
                $userModel->clearPasswordResetToken((int)$user['id']);
            }
        }

        // Réponse neutre systématique
        Session::flash('success', 'Si cette adresse e-mail existe dans notre système, une procédure de réinitialisation a été enregistrée.');
        Flight::redirect('/connexion');
    }

    public function resetPasswordForm(): void
    {
        $token = Validator::cleanString($_GET['token'] ?? '', 64);
        if (!(new User())->isPasswordResetTokenValid($token)) {
            Session::flash('error', 'Ce lien de réinitialisation est invalide ou expiré.');
            Flight::redirect('/mot-de-passe-oublie');
            return;
        }

        Flight::renderView('auth/reset_password.twig', ['token' => $token, 'errors' => []]);
    }

    public function resetPassword(): void
    {
        $userModel = new User();
        $token = Validator::cleanString($_POST['token'] ?? '', 64);
        if (!$userModel->isPasswordResetTokenValid($token)) {
            Session::flash('error', 'Ce lien de réinitialisation est invalide ou expiré.');
            Flight::redirect('/mot-de-passe-oublie');
            return;
        }

        $password = (string)($_POST['password'] ?? '');
        $confirmation = (string)($_POST['password_confirm'] ?? '');
        $errors = [];
        if (mb_strlen($password) < 8) {
            $errors['password'] = 'Le mot de passe doit contenir au moins 8 caractères.';
        }
        if ($password !== $confirmation) {
            $errors['password_confirm'] = 'La confirmation du mot de passe ne correspond pas.';
        }

        if ($errors !== []) {
            Flight::renderView('auth/reset_password.twig', ['token' => $token, 'errors' => $errors]);
            return;
        }

        if (!$userModel->resetPasswordWithToken($token, $password)) {
            Session::flash('error', 'Ce lien de réinitialisation est invalide ou expiré.');
            Flight::redirect('/mot-de-passe-oublie');
            return;
        }

        Session::flash('success', 'Votre mot de passe a été modifié. Vous pouvez vous connecter.');
        Flight::redirect('/connexion');
    }

    public function verifyEmail(): void
    {
        $token = Validator::cleanString($_GET['token'] ?? '', 64);
        $confirmed = (new User())->confirmEmail($token);
        $sessionUser = Session::user();
        if ($confirmed !== null && $sessionUser !== null && (int)$sessionUser['id'] === $confirmed['id']) {
            Session::syncUserProfile((string)$sessionUser['full_name'], $confirmed['email']);
        }

        Flight::renderView('auth/email_verification.twig', [
            'success' => $confirmed !== null,
        ]);
    }

    public function resendVerificationForm(): void
    {
        Flight::renderView('auth/resend_email_verification.twig');
    }

    public function resendVerification(): void
    {
        $email = Validator::cleanString($_POST['email'] ?? '', 180);
        $userModel = new User();
        $ipAddress = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $rateLimited = $userModel->isEmailVerificationRateLimited($email, $ipAddress);

        if (!$rateLimited) {
            $userModel->recordEmailVerificationRequest($email, $ipAddress);
            $user = Validator::isValidEmail($email) ? $userModel->findByEmailWithAuth($email) : null;

            if ($user && empty($user['email_verified_at'])) {
                $this->sendEmailVerification($userModel, (int)$user['id'], $email);
            } elseif (Validator::isValidEmail($email)) {
                $pendingUser = $userModel->findByPendingEmail($email);
                if ($pendingUser) {
                    $token = $userModel->requestEmailChange(
                        (int)$pendingUser['id'],
                        (string)$pendingUser['full_name'],
                        $email
                    );
                    if (!(new EmailVerificationMailer())->sendLink($email, $token)) {
                        $userModel->clearEmailVerificationToken((int)$pendingUser['id']);
                    }
                }
            }
        }

        Session::flash(
            'success',
            'Si cette adresse nécessite une vérification, un nouveau lien vient d’être envoyé.'
        );
        Flight::redirect('/connexion');
    }

    private function sendEmailVerification(User $userModel, int $userId, string $email): void
    {
        $token = $userModel->createEmailVerificationToken($userId);
        if (!(new EmailVerificationMailer())->sendLink($email, $token)) {
            $userModel->clearEmailVerificationToken($userId);
        }
    }
}
