<?php

declare(strict_types = 1);

namespace App\Lib\Rbac;

interface AncestorContributor
{
    /**
     * @return Domain[]
     */
    public function ancestors(Domain $domain): array;
}
