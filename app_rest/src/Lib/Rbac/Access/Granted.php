<?php

declare(strict_types = 1);

namespace App\Lib\Rbac\Access;

use App\Lib\Rbac\Authorizer;
use App\Lib\Rbac\Domain;
use App\Lib\Rbac\RbacRegistry;
use Attribute;

#[Attribute(Attribute::TARGET_METHOD)]
final readonly class Granted implements AccessRule
{
    public function __construct(
        public string $object,
        public string $idFrom = AccessRequest::RESOURCE_ID,
        public ?string $action = null
    ) {
    }

    public function enforce(AccessRequest $request, Authorizer $authorizer): void
    {
        $domainType = RbacRegistry::instance()->domainTypeOfOrFail($this->object);
        $domain = Domain::of($domainType, $request->idFrom($this->idFrom));
        $authorizer->authorize($request->userId(), $domain, $this->object, $this->action ?? $request->action());
    }
}
