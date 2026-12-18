<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Lib\Rbac;

use App\Lib\Rbac\AncestorContributor;
use App\Lib\Rbac\Domain;
use Results\Model\Table\EventsTable;

class FederationOfEventContributor implements AncestorContributor
{
    public function ancestors(Domain $domain): array
    {
        if ($domain->type !== EventsTable::AUTHORIZATION_DOMAIN) {
            return [];
        }
        return [Domain::of('federation', 'F')];
    }
}
