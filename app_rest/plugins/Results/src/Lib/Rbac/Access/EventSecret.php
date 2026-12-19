<?php

declare(strict_types = 1);

namespace Results\Lib\Rbac\Access;

use App\Lib\Rbac\Access\AccessRequest;
use App\Lib\Rbac\Access\AccessRule;
use App\Lib\Rbac\Authorizer;
use Attribute;
use RestApi\Lib\Exception\DetailedException;
use Results\Model\Table\TokensTable;

#[Attribute(Attribute::TARGET_METHOD)]
final readonly class EventSecret implements AccessRule
{
    private const int EVENT_ID_LENGTH = 36;

    public function __construct(public string $secretFrom = 'eventID')
    {
    }

    public static function eventIdIn(string $secret): string
    {
        return substr($secret, 0, self::EVENT_ID_LENGTH);
    }

    public function enforce(AccessRequest $request, Authorizer $authorizer): void
    {
        $secret = $request->idFrom($this->secretFrom);
        $token = substr($secret, self::EVENT_ID_LENGTH);
        if (!TokensTable::load()->isValidEventToken(self::eventIdIn($secret), $token)) {
            throw new DetailedException('Invalid event secret ' . $secret);
        }
    }
}
