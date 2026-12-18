<?php

declare(strict_types = 1);

namespace App\Lib\Rbac\Access;

use App\Lib\Rbac\Authorizer;
use App\Lib\Rbac\Domain;
use App\Lib\Rbac\RbacRegistry;
use Attribute;

#[Attribute(Attribute::TARGET_METHOD)]
final readonly class GrantedOnCollection implements AccessRule
{
    public function __construct(public string $object, public ?string $action = null)
    {
    }

    public function enforce(AccessRequest $request, Authorizer $authorizer): void
    {
        $domain = Domain::collection(RbacRegistry::instance()->domainTypeOfOrFail($this->object));
        $authorizer->authorize($request->userId(), $domain, $this->object, $this->action ?? $request->action());
    }
}
