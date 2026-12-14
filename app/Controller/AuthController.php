<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Auth;
use App\Utils\AuditException;
use App\Utils\AuditLogger;
use App\Utils\AuditLog;
use App\Utils\Config;
use App\Utils\EmailSender;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use flight\util\Collection;
use PDOException;
use RuntimeException;

/**
 * Inscription, connexion et déconnexion.
 */
class AuthController
{
    private const PASSWORD_MIN = 8;
    /** bcrypt ignore tout ce qui dépasse 72 octets. */
    private const PASSWORD_MAX_BYTES = 72;

    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Auth */
    private $auth;

    /** @var Session */
    private $session;

    /** @var Config */
    private $config;

    /** @var AuditLogger */
    private $audit;
    /** @var EmailSender */
    private $emailSender;

    /**
     * @param Engine $app
     */
    public function __construct(
        Engine $app,
        SimplePdo $db,
        Auth $auth,
        Session $session,
        Config $config,
        EmailSender $emailSender,
        AuditLogger $audit
    ) {
        $this->app = $app;
        $this->db = $db;
        $this->auth = $auth;
        $this->session = $session;
        $this->config = $config;
        $this->audit = $audit;
        $this->emailSender = $emailSender;
    }

    public function registerForm(): void
    {
        if ($this->auth->user() !== null) {
            $this->redirect();
            return;
        }

        $this->render('auth/register', [], ['nom' => '', 'email' => '']);
    }

    public function register(): void
    {
        if ($this->auth->user() !== null) {
            $this->redirect();
            return;
        }

        // Champs lus un par un : un champ « role » envoyé est ignoré.
        $values = [
            'nom' => trim($this->input('nom')),
            'email' => strtolower(trim($this->input('email'))),
        ];
        $password = $this->input('mot_de_passe');

        if (!$this->auth->isCsrfValid($this->input('csrf_token'))) {
            $this->renderExpired('auth/register', $values);
            return;
        }

        $errors = $this->validateRegistration(
            $values,
            $password,
            $this->input('mot_de_passe_confirmation')
        );
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->render('auth/register', $errors, $values);
            return;
        }

        try {
            $userId = $this->db->transaction(function () use ($values, $password): int {
                $this->db->runQuery(
                    'INSERT INTO utilisateurs (nom, email, mot_de_passe_hash, role) VALUES (?, ?, ?, ?)',
                    [
                        $values['nom'],
                        $values['email'],
                        password_hash($password, PASSWORD_DEFAULT),
                        Auth::UTILISATEUR,
                    ]
                );
                $id = (int) $this->db->lastInsertId();
                $this->db->runQuery(
                    'INSERT INTO account_email_status (user_id) VALUES (?)',
                    [$id]
                );

                return $id;
            });
        } catch (PDOException $e) {
            // Deux inscriptions simultanées : la contrainte UNIQUE tranche.
            if (!$this->emailExists($values['email'])) {
                throw $e;
            }
            $this->app->response()->status(422);
            $this->render('auth/register', ['email' => 'Cette adresse e-mail est déjà utilisée.'], $values);
            return;
        }

        AuditLog::record($this->db, $userId, 'account_registered', 'user', $userId);

        $smtpHost = $this->config->get('smtp.host');
        if ($smtpHost === '') {
            // Mode développement sans SMTP : vérification automatique
            $now = gmdate('Y-m-d H:i:s');
            $this->db->runQuery(
                'UPDATE account_email_status SET email_verified_at = ? WHERE user_id = ?',
                [$now, $userId]
            );
            $this->session->set(
                'auth_flash_success',
                'Votre compte a été créé et vérifié automatiquement (mode développement). Vous pouvez vous connecter.'
            );
        } else {
            try {
                $this->issueVerificationToken($userId, $values['email'], false);
                $this->session->set(
                    'auth_flash_success',
                    'Votre compte a été créé. Consultez votre boîte e-mail pour vérifier votre adresse avant de vous connecter.'
                );
            } catch (RuntimeException $exception) {
                error_log('Échec de l\'envoi du lien de vérification : ' . $exception->getMessage());
                $this->session->set(
                    'auth_flash_error',
                    'Votre compte a été créé, mais le courriel n\'a pas pu être envoyé. Vérifiez la configuration SMTP puis demandez un nouveau lien.'
                );
            }
        }

        $this->app->redirect($this->config->baseUrl() . 'connexion', 303);
    }

    public function loginForm(): void
    {
        if ($this->auth->user() !== null) {
            $this->redirect();
            return;
        }

        $this->render('auth/login', [], ['email' => '']);
    }

    public function login(): void
    {
        $values = ['email' => strtolower(trim($this->input('email')))];

        if (!$this->auth->isCsrfValid($this->input('csrf_token'))) {
            $this->renderExpired('auth/login', $values);
            return;
        }

        if (!$this->auth->attempt($values['email'], $this->input('mot_de_passe'))) {
            try {
                $this->audit->loginFailed();
            } catch (AuditException $exception) {
                // Le refus reste identique même si le stockage du journal échoue.
                // Ne jamais reporter le SQL, les paramètres ou l'exception ici.
                error_log('Journal indisponible : connexion échouée non enregistrée.');
            }
            $this->app->response()->status(401);
            $this->render(
                'auth/login',
                ['form' => 'Adresse e-mail ou mot de passe incorrect. Si votre adresse n’a pas été vérifiée, demandez un nouveau lien ci-dessous.'],
                $values
            );
            return;
        }

        $this->session->set('auth_flash_success', 'Connexion réussie. Bienvenue.');
        $this->redirect();
    }

    public function logout(): void
    {
        if ($this->auth->isCsrfValid($this->input('csrf_token'))) {
            $this->auth->logout();
            $this->session->set('auth_flash_success', 'Vous êtes déconnecté.');
        } else {
            $this->app->response()->status(403);
            $this->session->set('auth_flash_error', 'La déconnexion n’a pas été effectuée. Rechargez la page et réessayez.');
        }

        $this->redirect();
    }

    public function forgotPasswordForm(): void
    {
        $this->render('auth/forgot_password', [], ['email' => '']);
    }

    public function requestPasswordReset(): void
    {
        $email = strtolower(trim($this->input('email')));
        if (!$this->auth->isCsrfValid($this->input('csrf_token'))) {
            $this->renderExpired('auth/forgot_password', ['email' => $email]);
            return;
        }

        $emailHash = hash('sha256', $email);
        $now = gmdate('Y-m-d H:i:s');
        $cutoff = gmdate('Y-m-d H:i:s', time() - 3600);
        $this->db->runQuery('DELETE FROM password_reset_requests WHERE requested_at < ?', [$cutoff]);
        $rate = $this->db->fetchRow(
            'SELECT COUNT(*) AS total, MAX(requested_at) AS latest
             FROM password_reset_requests WHERE email_hash = ? AND requested_at >= ?',
            [$emailHash, $cutoff]
        );
        $user = filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            ? $this->db->fetchRow(
                'SELECT id FROM utilisateurs WHERE email = ? AND deleted_at IS NULL',
                [$email]
            )
            : null;
        $rateLimited = $rate !== null
            && ((int) $rate['total'] >= 3
                || (is_string($rate['latest']) && strtotime($rate['latest']) > time() - 60));
        if (!$rateLimited) {
            $this->db->runQuery(
                'INSERT INTO password_reset_requests (email_hash, requested_at) VALUES (?, ?)',
                [$emailHash, $now]
            );
        }

        if ($user !== null && !$rateLimited) {
            $userId = (int) $user['id'];
            $token = bin2hex(random_bytes(32));
            $expires = gmdate('Y-m-d H:i:s', time() + 3600);
            $this->db->transaction(function () use ($userId, $token, $expires): void {
                $this->db->runQuery(
                    'UPDATE password_reset_tokens SET used_at = ? WHERE user_id = ? AND used_at IS NULL',
                    [gmdate('Y-m-d H:i:s'), $userId]
                );
                $this->db->runQuery(
                    'INSERT INTO password_reset_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)',
                    [$userId, hash('sha256', $token), $expires]
                );
            });

            try {
                $url = $this->emailUrl('reinitialiser-mot-de-passe?token=' . rawurlencode($token));
                $this->sendLink(
                    $email,
                    'Réinitialisation de votre mot de passe',
                    'Réinitialisez votre mot de passe avec ce lien valable une heure :',
                    $url
                );
            } catch (RuntimeException $exception) {
                error_log('Échec de l’envoi du lien de réinitialisation : ' . $exception->getMessage());
            }
        }

        AuditLog::record($this->db, null, 'password_reset_requested', 'email', null, ['email_hash' => $emailHash]);
        $this->app->render('auth/forgot_password', [
            'csrf_token' => $this->auth->csrfToken(),
            'errors' => [],
            'values' => ['email' => $email],
            'message' => 'Si cette adresse est associée à un compte, un lien de réinitialisation vient d’être envoyé.',
        ]);
    }

    public function resetPasswordForm(): void
    {
        $token = $this->queryToken();
        $valid = $this->findPasswordResetToken($token) !== null;
        $this->app->response()->status($valid ? 200 : 400);
        $this->app->render('auth/reset_password', [
            'csrf_token' => $this->auth->csrfToken(),
            'token' => $token,
            'errors' => $valid ? [] : ['form' => 'Ce lien est invalide, expiré ou a déjà été utilisé.'],
        ]);
    }

    public function resetPassword(): void
    {
        $token = $this->input('token');
        $errors = [];
        if (!$this->auth->isCsrfValid($this->input('csrf_token'))) {
            $errors['form'] = 'Le formulaire a expiré. Veuillez réessayer.';
            $this->app->response()->status(403);
        } else {
            $reset = $this->findPasswordResetToken($token);
            if ($reset === null) {
                $errors['form'] = 'Ce lien est invalide, expiré ou a déjà été utilisé.';
                $this->app->response()->status(400);
            } else {
                $password = $this->input('mot_de_passe');
                $confirmation = $this->input('mot_de_passe_confirmation');
                if (mb_strlen($password, 'UTF-8') < self::PASSWORD_MIN) {
                    $errors['mot_de_passe'] = 'Le mot de passe doit contenir au moins 8 caractères.';
                } elseif (strlen($password) > self::PASSWORD_MAX_BYTES || strpos($password, "\0") !== false) {
                    $errors['mot_de_passe'] = 'Le mot de passe est trop long ou contient un caractère interdit.';
                }
                if ($password !== $confirmation) {
                    $errors['mot_de_passe_confirmation'] = 'Les deux mots de passe ne correspondent pas.';
                }
                if ($errors === []) {
                    $userId = (int) $reset['user_id'];
                    $usedAt = gmdate('Y-m-d H:i:s');
                    $changed = $this->db->transaction(function () use ($reset, $userId, $password, $usedAt): bool {
                        $claimed = $this->db->runQuery(
                            'UPDATE password_reset_tokens SET used_at = ?
                             WHERE id = ? AND used_at IS NULL AND expires_at > ?',
                            [$usedAt, (int) $reset['id'], $usedAt]
                        )->rowCount() === 1;
                        if (!$claimed) {
                            return false;
                        }
                        $this->db->runQuery(
                            'UPDATE utilisateurs SET mot_de_passe_hash = ? WHERE id = ? AND deleted_at IS NULL',
                            [password_hash($password, PASSWORD_DEFAULT), $userId]
                        );
                        $this->db->runQuery(
                            'UPDATE password_reset_tokens SET used_at = ?
                             WHERE user_id = ? AND used_at IS NULL',
                            [$usedAt, $userId]
                        );

                        return true;
                    });
                    if ($changed) {
                        AuditLog::record($this->db, $userId, 'password_reset_completed', 'user', $userId);
                        $this->session->set('auth_flash_success', 'Votre mot de passe a été réinitialisé. Vous pouvez vous connecter.');
                        $this->app->redirect($this->config->baseUrl() . 'connexion', 303);
                        return;
                    }
                    $errors['form'] = 'Ce lien est invalide, expiré ou a déjà été utilisé.';
                    $this->app->response()->status(400);
                }
            }
        }

        $this->app->render('auth/reset_password', [
            'csrf_token' => $this->auth->csrfToken(),
            'token' => $token,
            'errors' => $errors,
        ]);
    }

    public function resendVerification(): void
    {
        $email = strtolower(trim($this->input('email')));
        if (!$this->auth->isCsrfValid($this->input('csrf_token'))) {
            $this->renderExpired('auth/login', ['email' => $email]);
            return;
        }

        $authenticatedUser = $this->auth->user();
        $pending = $authenticatedUser === null ? null : $this->db->fetchRow(
            'SELECT pending_email FROM account_email_status WHERE user_id = ?',
            [$authenticatedUser['id']]
        );
        $user = $authenticatedUser !== null
            && $pending !== null
            && is_string($pending['pending_email'])
            && $pending['pending_email'] === $email
            ? ['id' => $authenticatedUser['id']]
            : (filter_var($email, FILTER_VALIDATE_EMAIL) !== false
                ? $this->db->fetchRow(
                    'SELECT u.id FROM utilisateurs u
                     INNER JOIN account_email_status s ON s.user_id = u.id
                     WHERE u.email = ? AND u.deleted_at IS NULL AND s.email_verified_at IS NULL',
                    [$email]
                )
                : null);
        if ($user !== null) {
            try {
                $this->issueVerificationToken((int) $user['id'], $email, true);
            } catch (RuntimeException $exception) {
                error_log('Échec de l’envoi du lien de vérification : ' . $exception->getMessage());
            }
        }

        $this->app->render('auth/login', [
            'csrf_token' => $this->auth->csrfToken(),
            'errors' => [],
            'values' => ['email' => $email],
            'message' => 'Si cette adresse attend une vérification, un nouveau lien sera envoyé lorsque la limite le permet.',
        ]);
    }

    public function verifyEmail(): void
    {
        $token = $this->queryToken();
        $now = gmdate('Y-m-d H:i:s');
        $row = $token === '' ? null : $this->db->fetchRow(
            'SELECT t.id, t.user_id, t.email, s.pending_email, u.email AS current_email
             FROM email_verification_tokens t
             INNER JOIN utilisateurs u ON u.id = t.user_id AND u.deleted_at IS NULL
             INNER JOIN account_email_status s ON s.user_id = u.id
             WHERE t.token_hash = ? AND t.used_at IS NULL AND t.expires_at > ?',
            [hash('sha256', $token), $now]
        );

        $verified = false;
        $verifiedUserId = null;
        if ($row !== null) {
            try {
                $verified = $this->db->transaction(function () use ($row, $now): bool {
                    if ($row['pending_email'] !== null) {
                        if (
                            !is_string($row['pending_email'])
                            || $row['pending_email'] !== (string) $row['email']
                            || $this->emailExists((string) $row['email'])
                        ) {
                            return false;
                        }
                        $this->db->runQuery(
                            'UPDATE utilisateurs SET email = ? WHERE id = ?',
                            [(string) $row['email'], (int) $row['user_id']]
                        );
                    } elseif ((string) $row['current_email'] !== (string) $row['email']) {
                        return false;
                    }

                    $claimed = $this->db->runQuery(
                        'UPDATE email_verification_tokens SET used_at = ?
                         WHERE id = ? AND used_at IS NULL AND expires_at > ?',
                        [$now, (int) $row['id'], $now]
                    )->rowCount() === 1;
                    if (!$claimed) {
                        return false;
                    }
                    $this->db->runQuery(
                        'UPDATE account_email_status
                         SET email_verified_at = ?, pending_email = NULL WHERE user_id = ?',
                        [$now, (int) $row['user_id']]
                    );

                    return true;
                });
                if ($verified) {
                    $verifiedUserId = (int) $row['user_id'];
                }
            } catch (PDOException $exception) {
                if (!$this->emailExists((string) $row['email'])) {
                    throw $exception;
                }
            }
        }

        if ($verifiedUserId !== null) {
            AuditLog::record($this->db, $verifiedUserId, 'email_verified', 'user', $verifiedUserId);
        }
        $this->app->response()->status($verified ? 200 : 400);
        $this->app->render('auth/email_verification', [
            'verified' => $verified,
            'message' => $verified
                ? 'Adresse e-mail vérifiée. Vous pouvez maintenant vous connecter.'
                : 'Ce lien de vérification est invalide, expiré ou a déjà été utilisé.',
        ]);
    }

    private function findPasswordResetToken(string $token): ?Collection
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            return null;
        }

        return $this->db->fetchRow(
            'SELECT t.id, t.user_id FROM password_reset_tokens t
             INNER JOIN utilisateurs u ON u.id = t.user_id AND u.deleted_at IS NULL
             WHERE t.token_hash = ? AND t.used_at IS NULL AND t.expires_at > ?',
            [hash('sha256', $token), gmdate('Y-m-d H:i:s')]
        );
    }

    private function issueVerificationToken(int $userId, string $email, bool $enforceRateLimit): bool
    {
        $now = gmdate('Y-m-d H:i:s');
        $cutoff = gmdate('Y-m-d H:i:s', time() - 3600);
        $this->db->runQuery(
            'DELETE FROM email_verification_requests WHERE requested_at < ?',
            [$cutoff]
        );
        $requests = $this->db->fetchAll(
            'SELECT requested_at FROM email_verification_requests
             WHERE user_id = ? AND requested_at >= ? ORDER BY requested_at DESC',
            [$userId, $cutoff]
        );
        if ($enforceRateLimit && count($requests) >= 5) {
            return false;
        }
        if (
            $enforceRateLimit
            && isset($requests[0])
            && strtotime((string) $requests[0]['requested_at']) > time() - 60
        ) {
            return false;
        }

        $token = bin2hex(random_bytes(32));
        $this->db->transaction(function () use ($userId, $email, $token, $now): void {
            $this->db->runQuery(
                'INSERT INTO email_verification_requests (user_id, requested_at) VALUES (?, ?)',
                [$userId, $now]
            );
            $this->db->runQuery(
                'UPDATE email_verification_tokens SET used_at = ?
                 WHERE user_id = ? AND used_at IS NULL',
                [$now, $userId]
            );
            $this->db->runQuery(
                'INSERT INTO email_verification_tokens (user_id, email, token_hash, expires_at)
                 VALUES (?, ?, ?, ?)',
                [$userId, $email, hash('sha256', $token), gmdate('Y-m-d H:i:s', time() + 86400)]
            );
        });

        $url = $this->emailUrl('verifier-email?token=' . rawurlencode($token));
        $this->sendLink(
            $email,
            'Vérification de votre adresse e-mail',
            'Confirmez votre adresse avec ce lien valable 24 heures :',
            $url
        );
        AuditLog::record($this->db, $userId, 'email_verification_sent', 'user', $userId);

        return true;
    }

    private function emailUrl(string $path): string
    {
        return $this->config->publicUrl() . ltrim($path, '/');
    }

    private function sendLink(string $email, string $subject, string $message, string $url): void
    {
        $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<p>' . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>'
            . '<p><a href="' . $safeUrl . '">Continuer</a></p>'
            . '<p>Si vous n’êtes pas à l’origine de cette demande, ignorez ce message.</p>';
        $text = $message . "\n" . $url
            . "\n\nSi vous n’êtes pas à l’origine de cette demande, ignorez ce message.";
        $this->emailSender->send($email, $subject, $text, $html);
    }

    private function queryToken(): string
    {
        $token = $this->app->request()->query['token'];

        return is_string($token) ? $token : '';
    }

    private function consumeFlash(string $key): string
    {
        $message = $this->session->get($key);
        $this->session->delete($key);

        return is_string($message) ? $message : '';
    }

    /**
     * @param array{nom: string, email: string} $values
     * @return array<string, string>
     */
    private function validateRegistration(array $values, string $password, string $confirmation): array
    {
        $errors = [];

        if ($values['nom'] === '') {
            $errors['nom'] = 'Le nom est obligatoire.';
        } elseif (mb_strlen($values['nom'], 'UTF-8') > 150) {
            $errors['nom'] = 'Le nom ne doit pas dépasser 150 caractères.';
        }

        if (strlen($values['email']) > 254 || filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Saisissez une adresse e-mail valide.';
        } elseif ($this->emailExists($values['email'])) {
            $errors['email'] = 'Cette adresse e-mail est déjà utilisée.';
        }

        if (mb_strlen($password, 'UTF-8') < self::PASSWORD_MIN) {
            $errors['mot_de_passe'] = 'Le mot de passe doit contenir au moins 8 caractères.';
        } elseif (strlen($password) > self::PASSWORD_MAX_BYTES || strpos($password, "\0") !== false) {
            $errors['mot_de_passe'] = 'Le mot de passe est trop long ou contient un caractère interdit.';
        }

        if ($password !== $confirmation) {
            $errors['mot_de_passe_confirmation'] = 'Les deux mots de passe ne correspondent pas.';
        }

        return $errors;
    }

    /** Comptes supprimés compris : l'adresse reste réservée (UNIQUE). */
    private function emailExists(string $email): bool
    {
        return $this->db->fetchRow('SELECT id FROM utilisateurs WHERE email = ?', [$email]) !== null;
    }

    private function input(string $name): string
    {
        $value = $this->app->request()->data[$name];

        return is_string($value) ? $value : '';
    }

    /**
     * @param array<string, string> $values
     */
    private function renderExpired(string $template, array $values): void
    {
        $this->app->response()->status(403);
        $this->render($template, ['form' => 'Le formulaire a expiré. Veuillez réessayer.'], $values);
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, string> $values
     */
    private function render(string $template, array $errors, array $values): void
    {
        $this->app->render($template, [
            'csrf_token' => $this->auth->csrfToken(),
            'errors' => $errors,
            'values' => $values,
            'flash_success' => $this->consumeFlash('auth_flash_success'),
            'flash_error' => $this->consumeFlash('auth_flash_error'),
        ]);
    }

    private function redirect(): void
    {
        $this->app->redirect($this->config->baseUrl(), 303);
    }
}
