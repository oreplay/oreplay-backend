<?php

declare(strict_types = 1);

namespace App\Model\Table;

use App\Lib\Rbac\CoreRole;
use App\Lib\Rbac\Domain;
use App\Model\Entity\Assignment;
use Cake\ORM\Behavior\TimestampBehavior;
use Cake\ORM\Query\SelectQuery;
use Cake\Utility\Text;
use Cake\Validation\Validator;
use InvalidArgumentException;

class AssignmentsTable extends AppTable
{
    public static function load(): self
    {
        /** @var AssignmentsTable $table */
        $table = parent::load();
        return $table;
    }

    public function initialize(array $config): void
    {
        $this->addBehavior(TimestampBehavior::class);
    }

    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->notEmptyString('user_id')
            ->notEmptyString('role')
            ->notEmptyString('domain_type')
            ->requirePresence('domain_id', 'create');
    }

    /**
     * @param Domain[] $domains
     * @return Assignment[]
     */
    public function findForUserIn(string $userId, array $domains): array
    {
        if ($domains === []) {
            return [];
        }
        $inAnyDomain = array_map(
            fn (Domain $domain) => ['domain_type' => $domain->type, 'domain_id' => $domain->id],
            $domains
        );
        return $this->_heldBy($userId)
            ->where(['OR' => $inAnyDomain])
            ->all()
            ->toList();
    }

    /**
     * @param string[] $roles
     * @return Assignment[]
     */
    public function findForUserOutsideType(string $userId, string $domainType, array $roles): array
    {
        if ($roles === []) {
            return [];
        }
        return $this->_heldBy($userId)
            ->where([
                'domain_type !=' => $domainType,
                'role IN' => $roles,
            ])
            ->all()
            ->toList();
    }

    /**
     * @return string[]
     */
    public function findRolesOutsideResources(string $userId): array
    {
        return $this->_heldBy($userId)
            ->select(['role'])
            ->distinct(['role'])
            ->where([
                'OR' => ['domain_type' => Domain::GLOBAL, 'domain_id' => Domain::COLLECTION_ID],
            ])
            ->all()
            ->extract('role')
            ->toList();
    }

    /**
     * @param string[] $roles
     */
    public function findDomainIds(string $userId, string $domainType, array $roles): SelectQuery
    {
        $query = $this->_heldBy($userId)
            ->select([$this->aliasField('domain_id')])
            ->where([
                $this->aliasField('domain_type') => $domainType,
                $this->aliasField('domain_id') . ' !=' => Domain::COLLECTION_ID,
            ]);
        if ($roles === []) {
            return $query->where('1 = 0');
        }
        return $query->where([$this->aliasField('role') . ' IN' => $roles]);
    }

    public function assign(string $userId, string $role, Domain $domain, bool $subtree): Assignment
    {
        if ($domain->isGlobal() && $role !== CoreRole::SUPERADMIN) {
            throw new InvalidArgumentException("Only superadmin is held on every domain, not $role");
        }
        $assignment = $this->_findLive($userId, $role, $domain);
        if (!$assignment) {
            $assignment = $this->newEntity([
                'user_id' => $userId,
                'role' => $role,
                'domain_type' => $domain->type,
                'domain_id' => $domain->id,
            ]);
            $assignment->id = Text::uuid();
        }
        $assignment->subtree = $subtree;
        $this->saveOrFail($assignment);
        return $assignment;
    }

    public function revoke(string $userId, string $role, Domain $domain): void
    {
        $this->softDeleteAll([
            'user_id' => $userId,
            'role' => $role,
            'domain_type' => $domain->type,
            'domain_id' => $domain->id,
            'deleted IS' => null,
        ]);
    }

    private function _heldBy(string $userId): SelectQuery
    {
        $liveUser = UsersTable::load()->find()->select(['id'])->where(['id' => $userId]);
        return $this->find()->where([
            $this->aliasField('user_id') => $userId,
            $this->aliasField('user_id') . ' IN' => $liveUser,
        ]);
    }

    private function _findLive(string $userId, string $role, Domain $domain): ?Assignment
    {
        /** @var Assignment|null $assignment */
        $assignment = $this->find()
            ->where([
                'user_id' => $userId,
                'role' => $role,
                'domain_type' => $domain->type,
                'domain_id' => $domain->id,
            ])
            ->first();
        return $assignment;
    }
}
