<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Lib\Rbac;

use App\Lib\Rbac\AncestorContributor;
use App\Lib\Rbac\Domain;

class CountingAncestorContributor implements AncestorContributor
{
    public int $calls = 0;

    public function ancestors(Domain $domain): array
    {
        $this->calls++;
        return [Domain::of('federation', 'F')];
    }
}
