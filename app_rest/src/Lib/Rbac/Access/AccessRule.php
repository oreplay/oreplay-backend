<?php

declare(strict_types = 1);

namespace App\Lib\Rbac\Access;

use App\Lib\Rbac\Authorizer;

interface AccessRule
{
    public function enforce(AccessRequest $request, Authorizer $authorizer): void;
}
