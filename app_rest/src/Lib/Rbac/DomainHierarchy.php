<?php

declare(strict_types = 1);

namespace App\Lib\Rbac;

use App\Model\Entity\Assignment;

class DomainHierarchy
{
    /** @var array<string, Domain[]> */
    private array $ancestorsByDomain = [];

    /**
     * @param AncestorContributor[] $contributors
     */
    public function __construct(private array $contributors = [])
    {
    }

    public static function fromRegistry(): self
    {
        return new self(RbacRegistry::instance()->ancestorContributors());
    }

    /**
     * @return Domain[]
     */
    public function ancestors(Domain $domain): array
    {
        $this->ancestorsByDomain[(string)$domain] ??= $this->_collectAncestors($domain);
        return $this->ancestorsByDomain[(string)$domain];
    }

    /**
     * @return Domain[]
     */
    private function _collectAncestors(Domain $domain): array
    {
        if ($domain->isGlobal()) {
            return [];
        }
        if ($domain->isCollection()) {
            return [Domain::global()];
        }
        $ancestors = [];
        foreach ($this->contributors as $contributor) {
            foreach ($contributor->ancestors($domain) as $ancestor) {
                $ancestors[(string)$ancestor] = $ancestor;
            }
        }
        $ancestors[Domain::GLOBAL] = Domain::global();
        return array_values($ancestors);
    }

    public function coversEveryDomain(Assignment $assignment): bool
    {
        return $assignment->subtree && $assignment->domain()->isGlobal();
    }

    public function mayCoverDescendantsOf(Assignment $assignment): bool
    {
        return $assignment->subtree && !$assignment->domain()->isGlobal() && $this->contributors !== [];
    }

    public function covers(Assignment $assignment, Domain $requested): bool
    {
        $assigned = $assignment->domain();
        if ($assigned->equals($requested)) {
            return true;
        }
        if (!$assignment->subtree) {
            return false;
        }
        foreach ($this->ancestors($requested) as $ancestor) {
            if ($assigned->equals($ancestor)) {
                return true;
            }
        }
        return false;
    }
}
