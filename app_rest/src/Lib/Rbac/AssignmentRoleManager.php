<?php

declare(strict_types = 1);

namespace App\Lib\Rbac;

use App\Model\Entity\Assignment;
use App\Model\Table\AssignmentsTable;
use Casbin\Log\Logger;
use Casbin\Rbac\RoleManager;
use Closure;
use LogicException;

class AssignmentRoleManager implements RoleManager
{
    public const string USER_SUBJECT_PREFIX = 'user:';

    /** @var array<string, Assignment[]> */
    private array $assignmentsByRequest = [];

    public function __construct(private AssignmentsTable $assignments, private DomainHierarchy $hierarchy)
    {
    }

    public static function subjectForUser(string $userId): string
    {
        return self::USER_SUBJECT_PREFIX . $userId;
    }

    public function hasLink(string $name1, string $name2, string ...$domain): bool
    {
        if ($name1 === $name2) {
            return true;
        }
        return in_array($name2, $this->getRoles($name1, ...$domain), true);
    }

    /**
     * @return string[]
     */
    public function getRoles(string $name, string ...$domain): array
    {
        $requested = Domain::parse($domain[0] ?? Domain::GLOBAL);
        $roles = [];
        foreach ($this->_assignmentsReaching($name, $requested) as $assignment) {
            if ($this->hierarchy->covers($assignment, $requested)) {
                $roles[$assignment->role] = $assignment->role;
            }
        }
        return array_values($roles);
    }

    public function getImplicitRoles(string $name, string ...$domain): array
    {
        return $this->getRoles($name, ...$domain);
    }

    public function clear(): void
    {
        $this->assignmentsByRequest = [];
    }

    public function addLink(string $name1, string $name2, string ...$domain): void
    {
        throw new LogicException('Assignments are written through AssignmentsTable');
    }

    public function deleteLink(string $name1, string $name2, string ...$domain): void
    {
        throw new LogicException('Assignments are written through AssignmentsTable');
    }

    public function getUsers(string $name, string ...$domain): array
    {
        return [];
    }

    public function getImplicitUsers(string $name, string ...$domain): array
    {
        return [];
    }

    public function printRoles(): void
    {
    }

    public function getDomains(string $name): array
    {
        return [];
    }

    public function getAllDomains(): array
    {
        return [];
    }

    public function setLogger(Logger $logger): void
    {
    }

    public function addMatchingFunc(string $name, Closure $fn): void
    {
    }

    public function addDomainMatchingFunc(string $name, Closure $fn): void
    {
    }

    public function match(string $str, string $pattern): bool
    {
        return $str === $pattern;
    }

    /**
     * @return Assignment[]
     */
    private function _assignmentsReaching(string $subject, Domain $requested): array
    {
        if (!str_starts_with($subject, self::USER_SUBJECT_PREFIX)) {
            return [];
        }
        $requestKey = $subject . ' ' . $requested;
        if (!isset($this->assignmentsByRequest[$requestKey])) {
            $userId = substr($subject, strlen(self::USER_SUBJECT_PREFIX));
            $candidateDomains = [$requested, ...$this->hierarchy->ancestors($requested)];
            $this->assignmentsByRequest[$requestKey] = $this->assignments->findForUserIn($userId, $candidateDomains);
        }
        return $this->assignmentsByRequest[$requestKey];
    }
}
