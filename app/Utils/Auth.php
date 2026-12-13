<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;
use flight\Session;

/**
 * Connexion, utilisateur courant, rôles et jeton CSRF.
 */
class Auth
{
    public const UTILISATEUR = 'utilisateur';
    public const GESTIONNAIRE = 'gestionnaire';
    public const ADMINISTRATEUR = 'administrateur';

    private const SESSION_USER = 'auth_user_id';
    private const SESSION_CSRF = 'auth_csrf_token';

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var array{id: int, nom: string, email: string, role: string}|null */
    private $user = null;

    /** @var bool */
    private $loaded = false;

    public function __construct(SimplePdo $db, Session $session)
    {
        $this->db = $db;
        $this->session = $session;
    }

    /**
     * Utilisateur connecté, relu en base à chaque requête : un rôle retiré ou
     * un compte supprimé prend effet immédiatement.
     *
     * @return array{id: int, nom: string, email: string, role: string}|null
     */
    public function user(): ?array
    {
        if ($this->loaded === false) {
            $this->loaded = true;
            $id = $this->session->get(self::SESSION_USER);
            $row = is_int($id) ? $this->db->fetchRow(
                'SELECT id, nom, email, role FROM utilisateurs WHERE id = ? AND deleted_at IS NULL',
                [$id]
            ) : null;
            if ($row !== null) {
                $emailStatus = $this->db->fetchRow(
                    'SELECT email_verified_at FROM account_email_status WHERE user_id = ?',
                    [$id]
                );
                if ($emailStatus !== null && $emailStatus['email_verified_at'] === null) {
                    $row = null;
                }
            }
            $this->user = $row === null ? null : [
                'id' => (int) $row['id'],
                'nom' => (string) $row['nom'],
                'email' => (string) $row['email'],
                'role' => (string) $row['role'],
            ];
        }

        return $this->user;
    }

    /**
     * @param array<int, string> $roles
     */
    public function hasRole(array $roles): bool
    {
        $user = $this->user();

        return $user !== null && in_array($user['role'], $roles, true);
    }

    /** Gestionnaire ou administrateur (utilisé par le menu). */
    public function isManager(): bool
    {
        return $this->hasRole([self::GESTIONNAIRE, self::ADMINISTRATEUR]);
    }

    /**
     * Vérifie les identifiants et ouvre la session si possible.
     */
    public function attempt(string $email, string $password): bool
    {
        $row = $this->db->fetchRow(
            'SELECT id, mot_de_passe_hash FROM utilisateurs WHERE email = ? AND deleted_at IS NULL',
            [$email]
        );
        if ($row === null) {
            // Même coût qu'un compte existant : le délai ne révèle pas l'e-mail.
            password_hash('compte inconnu', PASSWORD_DEFAULT);
            return false;
        }
        if (!password_verify($password, (string) $row['mot_de_passe_hash'])) {
            return false;
        }
        $emailStatus = $this->db->fetchRow(
            'SELECT email_verified_at FROM account_email_status WHERE user_id = ?',
            [(int) $row['id']]
        );
        if ($emailStatus !== null && $emailStatus['email_verified_at'] === null) {
            return false;
        }

        $this->login((int) $row['id']);

        return true;
    }

    public function login(int $userId): void
    {
        $this->resetSession();
        $this->session->set(self::SESSION_USER, $userId);
    }

    public function logout(): void
    {
        $this->resetSession();
    }

    public function csrfToken(): string
    {
        $token = $this->session->get(self::SESSION_CSRF);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set(self::SESSION_CSRF, $token);
        }

        return $token;
    }

    /**
     * @param mixed $submitted
     */
    public function isCsrfValid($submitted): bool
    {
        $token = $this->session->get(self::SESSION_CSRF);

        return is_string($submitted)
            && is_string($token)
            && $token !== ''
            && hash_equals($token, $submitted);
    }

    /** À appeler après une création : renvoyer le même formulaire sera refusé. */
    public function rotateCsrfToken(): void
    {
        $this->session->delete(self::SESSION_CSRF);
    }

    /** Vide la session et change son identifiant (anti-fixation de session). */
    private function resetSession(): void
    {
        $this->session->clear();
        $this->session->regenerate(true);
        $this->user = null;
        $this->loaded = false;
    }
}
