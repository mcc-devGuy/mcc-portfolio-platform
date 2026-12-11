<?php

declare(strict_types=1);

namespace App\Libraries\Platform;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;

/**
 * Read-only administrative queries. Mutations remain in narrowly scoped
 * domain services (for example PlatformPrivilegedAccessService).
 */
final class PlatformAdministrationService
{
    public function __construct(private readonly BaseConnection $db)
    {
    }

    /** @return array{items:array<int,array<string,mixed>>,page:int,per_page:int,total:int} */
    public function listUsers(int $page = 1, int $perPage = 25, string $search = '', string $status = ''): array
    {
        [$page, $perPage, $offset] = $this->pagination($page, $perPage);
        $builder = $this->db->table('platform_users u')
            ->select('u.id, u.email, u.display_name, u.account_status, u.email_verified_at, u.last_login_at, u.created_at, u.deleted_at')
            ->select('(SELECT COUNT(*) FROM platform_user_mfa m WHERE m.user_id = u.id) AS mfa_enrolled', false);

        if ($search !== '') {
            $builder->groupStart()
                ->like('u.email', $search)
                ->orLike('u.display_name', $search)
                ->orWhere('u.id', ctype_digit($search) ? (int) $search : -1)
                ->groupEnd();
        }
        if ($status !== '') {
            if (! in_array($status, ['pending', 'active', 'suspended', 'deleted'], true)) {
                throw new InvalidArgumentException('Unsupported account status filter.');
            }
            if ($status === 'deleted') {
                $builder->where('u.deleted_at IS NOT NULL', null, false);
            } else {
                $builder->where('u.account_status', $status)->where('u.deleted_at', null);
            }
        } else {
            $builder->where('u.deleted_at', null);
        }

        $count = clone $builder;
        $total = (int) $count->countAllResults();
        $items = $builder->orderBy('u.created_at', 'DESC')->limit($perPage, $offset)->get()->getResultArray();

        return ['items' => $items, 'page' => $page, 'per_page' => $perPage, 'total' => $total];
    }

    /** @return array{items:array<int,array<string,mixed>>,page:int,per_page:int,total:int} */
    public function listOrganisations(int $page = 1, int $perPage = 25, string $search = '', string $status = ''): array
    {
        [$page, $perPage, $offset] = $this->pagination($page, $perPage);
        $builder = $this->db->table('organisations o')
            ->select('o.id, o.organisation_type, o.legal_name, o.display_name, o.organisation_status, o.created_at, o.deleted_at')
            ->select('(SELECT COUNT(*) FROM organisation_memberships m WHERE m.organisation_id = o.id AND m.membership_status = "active") AS active_members', false);

        if ($search !== '') {
            $builder->groupStart()->like('o.legal_name', $search)->orLike('o.display_name', $search)
                ->orWhere('o.id', ctype_digit($search) ? (int) $search : -1)->groupEnd();
        }
        if ($status !== '') {
            if (! in_array($status, ['active', 'suspended', 'closed', 'deleted'], true)) {
                throw new InvalidArgumentException('Unsupported organisation status filter.');
            }
            if ($status === 'deleted') {
                $builder->where('o.deleted_at IS NOT NULL', null, false);
            } else {
                $builder->where('o.organisation_status', $status)->where('o.deleted_at', null);
            }
        } else {
            $builder->where('o.deleted_at', null);
        }

        $count = clone $builder;
        $total = (int) $count->countAllResults();
        $items = $builder->orderBy('o.created_at', 'DESC')->limit($perPage, $offset)->get()->getResultArray();

        return ['items' => $items, 'page' => $page, 'per_page' => $perPage, 'total' => $total];
    }

    /** @return list<array<string,mixed>> */
    public function listPlatformRoles(): array
    {
        return $this->db->table('access_roles r')
            ->select('r.id, r.role_key, r.name, r.description')
            ->select('(SELECT COUNT(*) FROM platform_user_roles pur WHERE pur.role_id = r.id AND pur.revoked_at IS NULL) AS active_assignments', false)
            ->where('r.scope_type', 'platform')
            ->orderBy('r.role_key', 'ASC')
            ->get()->getResultArray();
    }

    /** @return list<array<string,mixed>> */
    public function listRoleAssignments(int $userId): array
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('A valid platform user ID is required.');
        }

        return $this->db->table('platform_user_roles pur')
            ->select('pur.id AS assignment_id, pur.role_id, r.role_key, r.name AS role_name, pur.assigned_at, pur.revoked_at, a.display_name AS assigned_by_name')
            ->join('access_roles r', 'r.id = pur.role_id')
            ->join('platform_users target', 'target.id = pur.user_id')
            ->join('platform_users a', 'a.id = pur.assigned_by_user_id', 'left')
            ->where('pur.user_id', $userId)
            ->where('r.scope_type', 'platform')
            ->orderBy('pur.assigned_at', 'DESC')
            ->get()->getResultArray();
    }

    /** @return array{items:array<int,array<string,mixed>>,page:int,per_page:int,total:int} */
    public function listAuditEvents(
        int $page = 1,
        int $perPage = 50,
        string $eventKey = '',
        string $subjectType = '',
    ): array {
        [$page, $perPage, $offset] = $this->pagination($page, $perPage, 100);
        $builder = $this->db->table('audit_events a')
            ->select('a.id, a.event_key, a.subject_type, a.subject_id, a.occurred_at, u.id AS actor_user_id, u.display_name AS actor_display_name')
            ->join('platform_users u', 'u.id = a.actor_user_id', 'left');
        if ($eventKey !== '') {
            $builder->like('a.event_key', $eventKey);
        }
        if ($subjectType !== '') {
            $builder->where('a.subject_type', $subjectType);
        }
        $count = clone $builder;
        $total = (int) $count->countAllResults();
        $items = $builder->orderBy('a.occurred_at', 'DESC')->orderBy('a.id', 'DESC')
            ->limit($perPage, $offset)->get()->getResultArray();

        return ['items' => $items, 'page' => $page, 'per_page' => $perPage, 'total' => $total];
    }

    /** @return array{0:int,1:int,2:int} */
    private function pagination(int $page, int $perPage, int $maximum = 100): array
    {
        $page = max(1, min($page, 100000));
        $perPage = max(1, min($perPage, $maximum));
        return [$page, $perPage, ($page - 1) * $perPage];
    }
}
