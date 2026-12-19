<?php

declare(strict_types = 1);

namespace Rankings\Lib\Rbac\Access;

use App\Lib\Rbac\Access\AccessRequest;
use App\Lib\Rbac\Access\AccessRule;
use App\Lib\Rbac\Authorizer;
use Attribute;
use Cake\Http\Exception\ForbiddenException;
use Rankings\Model\Table\RankingsTable;

#[Attribute(Attribute::TARGET_METHOD)]
final readonly class GrantedOnRankingOfStage implements AccessRule
{
    public function __construct(
        public string $eventIdFrom = 'eventID',
        public string $stageIdFrom = 'stageID'
    ) {
    }

    public function enforce(AccessRequest $request, Authorizer $authorizer): void
    {
        $action = $request->action();
        $Rankings = RankingsTable::load();
        $reach = $authorizer->reach($request->userId(), RankingsTable::AUTHORIZATION_OBJECT, $action);
        $rankingsOfStage = $Rankings->findWithin($reach)->where([
            $Rankings->aliasField('event_id') => $request->idFrom($this->eventIdFrom),
            $Rankings->aliasField('stage_id') => $request->idFrom($this->stageIdFrom),
        ]);
        if ($rankingsOfStage->count() === 0) {
            throw new ForbiddenException("No ranking of this stage grants rankings:$action");
        }
    }
}
