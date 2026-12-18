<?php

declare(strict_types = 1);

namespace App\Lib\Rbac\Access;

use App\Lib\Rbac\Authorizer;
use Attribute;
use Cake\Http\Exception\HttpException;
use InvalidArgumentException;

#[Attribute(Attribute::TARGET_METHOD)]
final readonly class AnyOf implements AccessRule
{
    /** @var AccessRule[] */
    public array $rules;

    public function __construct(AccessRule ...$rules)
    {
        if (count($rules) < 2) {
            throw new InvalidArgumentException('AnyOf combines at least two rules');
        }
        $this->rules = array_values($rules);
    }

    public function enforce(AccessRequest $request, Authorizer $authorizer): void
    {
        $firstRefusal = null;
        foreach ($this->rules as $rule) {
            try {
                $rule->enforce($request, $authorizer);
                return;
            } catch (HttpException $refusal) {
                $firstRefusal ??= $refusal;
            }
        }
        throw $firstRefusal;
    }
}
