<?php

declare(strict_types = 1);

namespace App\Lib\Rbac;

use Cake\ORM\Query\SelectQuery;

final class DomainReach
{
    public function __construct(public readonly bool $coversEveryDomain, public readonly SelectQuery $assignedIds)
    {
    }
}
