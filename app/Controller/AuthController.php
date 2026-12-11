<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Auth;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PDOException;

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

    /**
     * @param Engine $app
     */
    public function __construct(Engine $app, SimplePdo $db, Auth $auth, Session $session, Config $config)
    {
        $this->app = $app;
        $this->db = $db;
        $this->auth = $auth;
        $this->session = $session;
        $this->config = $config;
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
            $this->db->runQuery(
                'INSERT INTO utilisateurs (nom, email, mot_de_passe_hash, role) VALUES (?, ?, ?, ?)',
                [
                    $values['nom'],
                    $values['email'],
                    password_hash($password, PASSWORD_DEFAULT),
                    Auth::UTILISATEUR,
                ]
            );
        } catch (PDOException $e) {
            // Deux inscriptions simultanées : la contrainte UNIQUE tranche.
            if (!$this->emailExists($values['email'])) {
                throw $e;
            }
            $this->app->response()->status(422);
            $this->render('auth/register', ['email' => 'Cette adresse e-mail est déjà utilisée.'], $values);
            return;
        }

        $this->auth->login((int) $this->db->lastInsertId());
        $this->session->set('auth_flash_success', 'Votre compte a été créé et vous êtes connecté.');
        $this->redirect();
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
            $this->app->response()->status(401);
            // Message unique : ne révèle pas si l'adresse existe.
            $this->render('auth/login', ['form' => 'Adresse e-mail ou mot de passe incorrect.'], $values);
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
        ]);
    }

    private function redirect(): void
    {
        $this->app->redirect($this->config->baseUrl(), 303);
    }
}
