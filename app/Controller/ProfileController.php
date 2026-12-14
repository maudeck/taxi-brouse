<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Auth;
use App\Utils\AuditLog;
use App\Utils\Config;
use App\Utils\EmailSender;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PDOException;
use RuntimeException;

/**
 * Modification des coordonnées et du mot de passe du compte connecté.
 */
class ProfileController
{
    private const PASSWORD_MIN = 8;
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

    /** @var EmailSender */
    private $emailSender;

    public function __construct(
        Engine $app,
        SimplePdo $db,
        Auth $auth,
        Session $session,
        Config $config,
        EmailSender $emailSender
    ) {
        $this->app = $app;
        $this->db = $db;
        $this->auth = $auth;
        $this->session = $session;
        $this->config = $config;
        $this->emailSender = $emailSender;
    }

    public function index(): void
    {
        $user = $this->currentUser();
        if ($user === null) {
            return;
        }

        $this->render(
            [],
            [],
            ['nom' => $user['nom'], 'email' => $user['email']],
            $this->consumeFlash()
        );
    }

    public function update(): void
    {
        $user = $this->currentUser();
        if ($user === null) {
            return;
        }

        $values = [
            'nom' => trim($this->input('nom')),
            'email' => strtolower(trim($this->input('email'))),
        ];
        if (!$this->auth->isCsrfValid($this->input('csrf_token'))) {
            $this->app->response()->status(403);
            $this->render(
                ['form' => 'Le formulaire a expiré. Veuillez réessayer.'],
                [],
                $values
            );
            return;
        }

        $errors = $this->validateProfile($values, $user['id']);
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->render($errors, [], $values);
            return;
        }

        try {
            if ($values['email'] !== $user['email']) {
                if (!$this->requestEmailChange($user['id'], $values['nom'], $values['email'])) {
                    $this->app->response()->status(429);
                    $this->render(
                        ['form' => 'Trop de demandes de vérification. Réessayez dans quelques minutes.'],
                        [],
                        $values
                    );
                    return;
                }
            } else {
                $this->db->transaction(function () use ($user, $values): void {
                    $this->db->runQuery(
                        'UPDATE utilisateurs SET nom = ? WHERE id = ? AND deleted_at IS NULL',
                        [$values['nom'], $user['id']]
                    );
                    $this->db->runQuery(
                        'UPDATE account_email_status SET pending_email = NULL WHERE user_id = ?',
                        [$user['id']]
                    );
                    $this->db->runQuery(
                        'UPDATE email_verification_tokens SET used_at = ?
                         WHERE user_id = ? AND used_at IS NULL',
                        [gmdate('Y-m-d H:i:s'), $user['id']]
                    );
                });
            }
        } catch (PDOException $e) {
            if (!$this->emailExists($values['email'], $user['id'])) {
                throw $e;
            }

            $this->app->response()->status(422);
            $this->render(['email' => 'Cette adresse e-mail est déjà utilisée.'], [], $values);
            return;
        } catch (RuntimeException $exception) {
            error_log('Échec de l’envoi du lien de changement d’adresse : ' . $exception->getMessage());
            $this->app->response()->status(503);
            $this->render(
                ['form' => 'Les coordonnées ont été enregistrées, mais le courriel de vérification n’a pas pu être envoyé. Réessayez plus tard.'],
                [],
                $values
            );
            return;
        }

        $this->auth->rotateCsrfToken();
        $this->redirectWithSuccess($values['email'] !== $user['email']
            ? 'Un lien de confirmation a été envoyé à la nouvelle adresse. Votre adresse actuelle reste active jusqu’à sa confirmation.'
            : 'Vos coordonnées ont été mises à jour.');
    }

    public function updatePassword(): void
    {
        $user = $this->currentUser();
        if ($user === null) {
            return;
        }

        if (!$this->auth->isCsrfValid($this->input('csrf_token'))) {
            $this->app->response()->status(403);
            $this->render(
                [],
                ['form' => 'Le formulaire a expiré. Veuillez réessayer.'],
                ['nom' => $user['nom'], 'email' => $user['email']]
            );
            return;
        }

        $currentPassword = $this->input('mot_de_passe_actuel');
        $newPassword = $this->input('nouveau_mot_de_passe');
        $confirmation = $this->input('nouveau_mot_de_passe_confirmation');
        $errors = $this->validatePassword($user['id'], $currentPassword, $newPassword, $confirmation);
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->render(
                [],
                $errors,
                ['nom' => $user['nom'], 'email' => $user['email']]
            );
            return;
        }

        $this->db->runQuery(
            'UPDATE utilisateurs SET mot_de_passe_hash = ? WHERE id = ? AND deleted_at IS NULL',
            [password_hash($newPassword, PASSWORD_DEFAULT), $user['id']]
        );
        AuditLog::record($this->db, $user['id'], 'password_changed', 'user', $user['id']);

        $this->auth->rotateCsrfToken();
        $this->redirectWithSuccess('Votre mot de passe a été changé.');
    }

    /**
     * @param array{nom: string, email: string} $values
     * @return array<string, string>
     */
    private function validateProfile(array $values, int $userId): array
    {
        $errors = [];
        if ($values['nom'] === '') {
            $errors['nom'] = 'Le nom est obligatoire.';
        } elseif (mb_strlen($values['nom'], 'UTF-8') > 150) {
            $errors['nom'] = 'Le nom ne doit pas dépasser 150 caractères.';
        }

        if (strlen($values['email']) > 254 || filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Saisissez une adresse e-mail valide.';
        } elseif ($this->emailExists($values['email'], $userId)) {
            $errors['email'] = 'Cette adresse e-mail est déjà utilisée.';
        }

        return $errors;
    }

    /**
     * @return array<string, string>
     */
    private function validatePassword(
        int $userId,
        string $currentPassword,
        string $newPassword,
        string $confirmation
    ): array {
        $errors = [];
        $row = $this->db->fetchRow(
            'SELECT mot_de_passe_hash FROM utilisateurs WHERE id = ? AND deleted_at IS NULL',
            [$userId]
        );
        if ($row === null || !password_verify($currentPassword, (string) $row['mot_de_passe_hash'])) {
            $errors['mot_de_passe_actuel'] = 'Le mot de passe actuel est incorrect.';
        }

        if (mb_strlen($newPassword, 'UTF-8') < self::PASSWORD_MIN) {
            $errors['nouveau_mot_de_passe'] = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
        } elseif (strlen($newPassword) > self::PASSWORD_MAX_BYTES || strpos($newPassword, "\0") !== false) {
            $errors['nouveau_mot_de_passe'] = 'Le nouveau mot de passe est trop long ou contient un caractère interdit.';
        }

        if ($newPassword !== $confirmation) {
            $errors['nouveau_mot_de_passe_confirmation'] = 'Les deux mots de passe ne correspondent pas.';
        }

        return $errors;
    }

    private function emailExists(string $email, int $userId): bool
    {
        return $this->db->fetchRow(
            'SELECT id FROM utilisateurs WHERE email = ? AND id != ?',
            [$email, $userId]
        ) !== null;
    }

    private function requestEmailChange(int $userId, string $name, string $email): bool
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
        if (
            count($requests) >= 5
            || (isset($requests[0]) && strtotime((string) $requests[0]['requested_at']) > time() - 60)
        ) {
            return false;
        }

        $token = bin2hex(random_bytes(32));
        $this->db->transaction(function () use ($userId, $name, $email, $token, $now): void {
            $this->db->runQuery(
                'UPDATE utilisateurs SET nom = ? WHERE id = ? AND deleted_at IS NULL',
                [$name, $userId]
            );
            $this->db->runQuery(
                'UPDATE account_email_status SET pending_email = ? WHERE user_id = ?',
                [$email, $userId]
            );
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

        $url = $this->config->publicUrl() . 'verifier-email?token=' . rawurlencode($token);
        $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $message = 'Confirmez votre nouvelle adresse e-mail :';
        $this->emailSender->send(
            $email,
            'Confirmation de votre nouvelle adresse e-mail',
            $message . "\n" . $url,
            '<p>' . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>'
                . '<p><a href="' . $safeUrl . '">Confirmer cette adresse</a></p>'
        );
        AuditLog::record($this->db, $userId, 'email_change_requested', 'user', $userId);

        return true;
    }

    /**
     * @return array{id: int, nom: string, email: string, role: string}|null
     */
    private function currentUser(): ?array
    {
        $user = $this->auth->user();
        if ($user === null) {
            $this->app->redirect($this->config->baseUrl() . 'connexion', 303);
            return null;
        }

        return $user;
    }

    private function input(string $name): string
    {
        $value = $this->app->request()->data[$name];

        return is_string($value) ? $value : '';
    }

    /**
     * @param array<string, string> $profileErrors
     * @param array<string, string> $passwordErrors
     * @param array{nom: string, email: string} $values
     */
    private function render(
        array $profileErrors,
        array $passwordErrors,
        array $values,
        string $flashSuccess = ''
    ): void {
        $this->app->render('profile/index', [
            'csrf_token' => $this->auth->csrfToken(),
            'profile_errors' => $profileErrors,
            'password_errors' => $passwordErrors,
            'values' => $values,
            'pending_email' => $this->pendingEmail(),
            'flash_success' => $flashSuccess,
        ]);
    }

    private function pendingEmail(): ?string
    {
        $user = $this->auth->user();
        if ($user === null) {
            return null;
        }
        $row = $this->db->fetchRow(
            'SELECT pending_email FROM account_email_status WHERE user_id = ?',
            [$user['id']]
        );

        return $row === null || $row['pending_email'] === null
            ? null
            : (string) $row['pending_email'];
    }

    private function redirectWithSuccess(string $message): void
    {
        $this->session->set('profile_flash_success', $message);
        $this->app->redirect($this->config->baseUrl() . 'profil', 303);
    }

    private function consumeFlash(): string
    {
        $message = $this->session->get('profile_flash_success');
        $this->session->set('profile_flash_success', '');

        return is_string($message) ? $message : '';
    }
}
