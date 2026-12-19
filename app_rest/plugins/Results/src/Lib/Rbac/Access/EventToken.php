<?php

declare(strict_types = 1);

namespace Results\Lib\Rbac\Access;

use App\Lib\Rbac\Access\AccessRequest;
use App\Lib\Rbac\Access\AccessRule;
use App\Lib\Rbac\Authorizer;
use Attribute;
use Cake\Http\Exception\ForbiddenException;
use Results\Model\Table\TokensTable;

#[Attribute(Attribute::TARGET_METHOD)]
final readonly class EventToken implements AccessRule
{
    public function __construct(public string $eventIdFrom = 'eventID')
    {
    }

    public function enforce(AccessRequest $request, Authorizer $authorizer): void
    {
        $eventId = $request->idFrom($this->eventIdFrom);
        if (!TokensTable::load()->isValidEventToken($eventId, $request->bearerToken())) {
            throw new ForbiddenException('Invalid Bearer token');
        }
    }
}
