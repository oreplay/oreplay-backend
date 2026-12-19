<?php

declare(strict_types = 1);

namespace App\Lib\Rbac\Access;

use App\Lib\Rbac\Authorizer;
use Attribute;

#[Attribute(Attribute::TARGET_METHOD)]
final class SignedIn implements AccessRule
{
    public function enforce(AccessRequest $request, Authorizer $authorizer): void
    {
        $request->userId();
    }
}
