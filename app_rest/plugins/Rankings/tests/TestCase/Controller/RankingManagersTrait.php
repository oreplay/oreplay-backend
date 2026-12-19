<?php

declare(strict_types = 1);

namespace Rankings\Test\TestCase\Controller;

use App\Model\Table\AssignmentsTable;
use App\Test\Fixture\OauthAccessTokensFixture;
use App\Test\Fixture\UsersFixture;
use Rankings\Lib\Rbac\RankingDomain;
use Rankings\Lib\Rbac\RankingsRole;
use Rankings\Lib\ScoringAlgorithms\SimpleScoreCalculator;
use Rankings\Model\Table\RankingsTable;
use Results\Test\Fixture\EventsFixture;
use Results\Test\Fixture\StagesFixture;

trait RankingManagersTrait
{
    private function _insertAnotherRanking(): string
    {
        $Rankings = RankingsTable::load();
        $ranking = $Rankings->newEmptyEntity();
        $ranking->id = 'c7d0e2a4-5b6f-4a81-9c3d-2e4f6a8b0c12';
        $ranking = $Rankings->patchEntity($ranking, [
            'scoring_algorithm' => SimpleScoreCalculator::class,
            'event_id' => EventsFixture::FIRST_RAID,
            'stage_id' => StagesFixture::STAGE_RAID,
            'title' => 'Another ranking',
            'max_points' => 100,
            'round_precision' => 0,
        ]);
        $Rankings->saveOrFail($ranking);
        return $ranking->id;
    }

    private function _signInAsManagerOfRanking(string $rankingId): void
    {
        AssignmentsTable::load()->assign(
            UsersFixture::USER_NON_ADMIN_ID,
            RankingsRole::RANKING_MANAGER,
            RankingDomain::of($rankingId),
            false
        );
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
    }
}
