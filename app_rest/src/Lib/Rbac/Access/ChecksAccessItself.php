<?php

declare(strict_types = 1);

namespace App\Lib\Rbac\Access;

use App\Lib\Rbac\Authorizer;
use Attribute;
use InvalidArgumentException;

#[Attribute(Attribute::TARGET_METHOD)]
final readonly class ChecksAccessItself implements AccessRule
{
    public function __construct(public string $whatItChecks)
    {
        if (trim($whatItChecks) === '') {
            throw new InvalidArgumentException('An action that checks its own access says what it checks');
        }
    }

    public function enforce(AccessRequest $request, Authorizer $authorizer): void
    {
    }
}
