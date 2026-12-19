<?php

declare(strict_types = 1);

namespace Rankings\Lib\Rbac\Access;

use App\Lib\Rbac\Access\AccessRequest;
use App\Lib\Rbac\Access\AccessRule;
use App\Lib\Rbac\Authorizer;
use Attribute;
use Cake\Http\Exception\ForbiddenException;
use RestApi\Lib\Helpers\CookieHelper;

#[Attribute(Attribute::TARGET_METHOD)]
final readonly class InternalRankingSecret implements AccessRule
{
    public const string FIELD = 'secret';
    private const string COOKIE_NAME = 'rankingSecret';
    private const int EXPIRES = 60;

    public static function value(): string
    {
        $encrypted = (new CookieHelper())->writeWithName(self::COOKIE_NAME, self::COOKIE_NAME, self::EXPIRES);
        return $encrypted->getValue();
    }

    public static function matches(mixed $secret): bool
    {
        return $secret === self::value();
    }

    public function enforce(AccessRequest $request, Authorizer $authorizer): void
    {
        $secret = $request->bodyField(self::FIELD);
        if (!self::matches($secret)) {
            throw new ForbiddenException('Invalid internal ranking secret');
        }
    }
}
