<?php

declare(strict_types = 1);

namespace App\Lib\Rbac;

use App\Model\Table\AssignmentsTable;
use Cake\Http\Exception\ForbiddenException;
use Casbin\Enforcer;
use Casbin\Model\Model;
use Casbin\Persist\Adapters\FileAdapter;
use LogicException;

class Authorizer
{
    public const string ANY_OBJECT = '*';
    private const string MODEL_FILE = CONFIG . 'rbac/model.conf';
    private const string CORE_POLICY_FILE = CONFIG . 'rbac/policy.csv';

    private ?Enforcer $_builtEnforcer = null;
    private ?DomainHierarchy $_builtHierarchy = null;

    /**
     * @param string[]|null $policyFiles
     */
    public function __construct(
        private readonly ?array $policyFiles = null,
        private readonly ?DomainHierarchy $hierarchy = null,
        private readonly ?AssignmentsTable $assignments = null
    ) {
    }

    public function can(string $userId, Domain $domain, string $object, string $action): bool
    {
        $this->_assertDomainFitsObject($domain, $object);
        $subject = AssignmentRoleManager::subjectForUser($userId);
        return $this->_enforcer()->enforce($subject, (string)$domain, $object, $action);
    }

    public function authorize(string $userId, Domain $domain, string $object, string $action): void
    {
        if (!$this->can($userId, $domain, $object, $action)) {
            throw new ForbiddenException("Not allowed to $action $object in $domain");
        }
    }

    public function isSuperadmin(string $userId): bool
    {
        return $this->can($userId, Domain::global(), self::ANY_OBJECT, Action::FULL);
    }

    /**
     * @return string[]
     */
    public function permissionsOutsideResources(string $userId): array
    {
        $enforcer = $this->_enforcer();
        $permissions = [];
        foreach ($this->_assignments()->findRolesOutsideResources($userId) as $role) {
            foreach ($enforcer->getPermissionsForUser($role) as [, $object, $action]) {
                $permissions[$object . ':' . $action] = true;
            }
        }
        return array_keys($permissions);
    }

    /**
     * @return string[]
     */
    public function rolesGranting(string $object, string $action): array
    {
        $enforcer = $this->_enforcer();
        $grantingRoles = array_filter(
            $enforcer->getAllSubjects(),
            fn(string $role) => $enforcer->enforce($role, Domain::GLOBAL, $object, $action)
        );
        return array_values($grantingRoles);
    }

    public function reach(string $userId, string $object, string $action): DomainReach
    {
        $domainType = RbacRegistry::instance()->domainTypeOfOrFail($object);
        $grantingRoles = $this->rolesGranting($object, $action);
        $hierarchy = $this->_hierarchy();
        $coversEveryDomain = false;
        $assignmentsAbove = $this->_assignments()->findForUserOutsideType($userId, $domainType, $grantingRoles);
        foreach ($assignmentsAbove as $assignment) {
            if ($hierarchy->coversEveryDomain($assignment)) {
                $coversEveryDomain = true;
            } elseif ($hierarchy->mayCoverDescendantsOf($assignment)) {
                throw new LogicException("The $domainType domains under {$assignment->domain()} cannot be listed");
            }
        }
        $assignedIds = $this->_assignments()->findDomainIds($userId, $domainType, $grantingRoles);
        return new DomainReach($coversEveryDomain, $assignedIds);
    }

    private function _assertDomainFitsObject(Domain $domain, string $object): void
    {
        if ($object === self::ANY_OBJECT) {
            return;
        }
        if ($domain->isGlobal()) {
            throw new LogicException("$object is checked on a resource or its collection, not on every domain");
        }
        $domainType = RbacRegistry::instance()->domainTypeOfOrFail($object);
        if ($domain->type !== $domainType) {
            throw new LogicException("$object is checked on a $domainType or its collection, not on $domain");
        }
    }

    private function _assignments(): AssignmentsTable
    {
        return $this->assignments ?? AssignmentsTable::load();
    }

    private function _hierarchy(): DomainHierarchy
    {
        $this->_builtHierarchy ??= $this->hierarchy ?? DomainHierarchy::fromRegistry();
        return $this->_builtHierarchy;
    }

    private function _enforcer(): Enforcer
    {
        $this->_builtEnforcer ??= $this->_buildEnforcer();
        return $this->_builtEnforcer;
    }

    private function _buildEnforcer(): Enforcer
    {
        $policyFiles = $this->policyFiles ?? [self::CORE_POLICY_FILE, ...RbacRegistry::instance()->policyFiles()];
        $model = Model::newModelFromFile(self::MODEL_FILE);
        foreach ($policyFiles as $policyFile) {
            (new FileAdapter($policyFile))->loadPolicy($model);
        }
        $enforcer = new Enforcer($model);
        $enforcer->setRoleManager(new AssignmentRoleManager($this->_assignments(), $this->_hierarchy()));
        $enforcer->buildRoleLinks();
        $enforcer->addFunction('actionIncludes', Action::includes(...));
        return $enforcer;
    }
}
