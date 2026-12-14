<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Config;
use DateTimeImmutable;
use DateTimeZone;
use flight\database\SimplePdo;
use flight\Engine;

/** Consultation paginée du journal des actions sensibles. */
class AdminAuditController
{
    private const PAGE_SIZE = 25;

    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Config */
    private $config;

    public function __construct(Engine $app, SimplePdo $db, Config $config)
    {
        $this->app = $app;
        $this->db = $db;
        $this->config = $config;
    }

    public function index(): void
    {
        $query = $this->app->request()->query;
        $filters = [
            'action' => is_string($query['action']) ? substr(trim($query['action']), 0, 80) : '',
            'user_id' => $this->positiveInteger($query['user_id']),
            'date_from' => $this->validDate($query['date_from']),
            'date_to' => $this->validDate($query['date_to']),
        ];
        $conditions = [];
        $params = [];
        if ($filters['action'] !== '') {
            $conditions[] = 'a.action = ?';
            $params[] = $filters['action'];
        }
        if ($filters['user_id'] !== '') {
            $conditions[] = 'a.actor_id = ?';
            $params[] = (int) $filters['user_id'];
        }
        if ($filters['date_from'] !== '') {
            $conditions[] = 'a.created_at >= ?';
            $params[] = $filters['date_from'] . ' 00:00:00';
        }
        if ($filters['date_to'] !== '') {
            $conditions[] = 'a.created_at < ?';
            $dateTo = new DateTimeImmutable($filters['date_to'], new DateTimeZone('UTC'));
            $params[] = $dateTo->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
        }
        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        $count = $this->db->fetchRow('SELECT COUNT(*) AS total FROM audit_log a' . $where, $params);
        $total = $count === null ? 0 : (int) $count['total'];
        $lastPage = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min(max(1, (int) $this->positiveInteger($query['page']) ?: 1), $lastPage);
        $entries = $this->db->fetchAll(
            'SELECT a.id, a.actor_id, a.action, a.target_type, a.target_id, a.details, a.created_at,
                    u.nom AS actor_name, u.email AS actor_email
             FROM audit_log a
             LEFT JOIN utilisateurs u ON u.id = a.actor_id' . $where . '
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT ? OFFSET ?',
            array_merge($params, [self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE])
        );

        $this->app->render('admin/audit_log', [
            'entries' => $entries,
            'users' => $this->db->fetchAll(
                'SELECT id, nom, email FROM utilisateurs WHERE deleted_at IS NULL ORDER BY nom, id'
            ),
            'filters' => $filters,
            'total' => $total,
            'page' => $page,
            'last_page' => $lastPage,
            'previous_url' => $page > 1 ? $this->pageUrl($filters, $page - 1) : '',
            'next_url' => $page < $lastPage ? $this->pageUrl($filters, $page + 1) : '',
        ]);
    }

    /**
     * @param mixed $value
     */
    private function positiveInteger($value): string
    {
        $id = is_string($value)
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;

        return is_int($id) ? (string) $id : '';
    }

    /**
     * @param mixed $value
     */
    private function validDate($value): string
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            return '';
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();

        return $date !== false
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            && $date->format('Y-m-d') === $value
            ? $value
            : '';
    }

    /**
     * @param array{action: string, user_id: string, date_from: string, date_to: string} $filters
     */
    private function pageUrl(array $filters, int $page): string
    {
        return $this->config->baseUrl() . 'admin/journal-comptes?' . http_build_query([
            'page' => $page,
            'action' => $filters['action'],
            'user_id' => $filters['user_id'],
            'date_from' => $filters['date_from'],
            'date_to' => $filters['date_to'],
        ]);
    }
}
