<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Lib\Rbac\Access;

use App\Lib\Rbac\Access\AccessRequest;
use App\Lib\Rbac\Access\AccessRule;
use App\Lib\Rbac\Authorizer;
use Cake\Http\Exception\ForbiddenException;

final readonly class RefusingRule implements AccessRule
{
    public function __construct(public string $reason)
    {
    }

    public function enforce(AccessRequest $request, Authorizer $authorizer): void
    {
        throw new ForbiddenException($this->reason);
    }
}
