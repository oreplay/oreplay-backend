<?php

declare(strict_types = 1);

namespace Rankings\Lib\Rbac\Access;

use App\Lib\Rbac\Access\AccessRequest;
use App\Lib\Rbac\Access\AccessRule;
use App\Lib\Rbac\Authorizer;
use Attribute;
use Rankings\Lib\Rbac\RankingDomain;
use Rankings\Model\Table\RankingsTable;
use Results\Model\Table\EventsTable;

#[Attribute(Attribute::TARGET_METHOD)]
final readonly class GrantedOnRankingReadingItsSource implements AccessRule
{
    public function __construct(
        public string $rankingIdFrom = 'rankingID',
        public string $eventIdFrom = 'eventID',
        public string $stageIdFrom = 'stageID'
    ) {
    }

    public function enforce(AccessRequest $request, Authorizer $authorizer): void
    {
        $userId = $request->userId();
        $authorizer->authorize(
            $userId,
            RankingDomain::of($request->idFrom($this->rankingIdFrom)),
            RankingsTable::AUTHORIZATION_OBJECT,
            $request->action()
        );
        EventsTable::load()->assertStageReadableBy(
            $request->idFrom($this->eventIdFrom),
            $request->idFrom($this->stageIdFrom),
            $userId,
            $authorizer
        );
    }
}
