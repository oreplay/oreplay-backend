<?php

declare(strict_types = 1);

namespace Rankings\Test\TestCase\Controller;

use App\Controller\ApiController;
use App\Test\Fixture\AssignmentsFixture;
use App\Test\Fixture\OauthAccessTokensFixture;
use App\Test\Fixture\UsersFixture;
use App\Test\TestCase\Controller\ApiCommonErrorsTest;
use Rankings\Model\Table\RankingsTable;
use Rankings\Test\Fixture\RankingsFixture;
use Results\Model\Entity\ClassEntity;
use Results\Model\Entity\Event;
use Results\Model\Entity\Stage;
use Results\Model\Table\ClassesTable;
use Results\Test\Fixture\ClassesFixture;
use Results\Test\Fixture\EventsFixture;
use Results\Test\Fixture\RunnerResultsFixture;
use Results\Test\Fixture\RunnersFixture;
use Results\Test\Fixture\StagesFixture;

class RankingClassMergerControllerTest extends ApiCommonErrorsTest
{
    use RankingManagersTrait;

    protected array $fixtures = [
        EventsFixture::LOAD,
        StagesFixture::LOAD,
        ClassesFixture::LOAD,
        RunnersFixture::LOAD,
        RunnerResultsFixture::LOAD,
        OauthAccessTokensFixture::LOAD,
        UsersFixture::LOAD,
        AssignmentsFixture::LOAD,
        RankingsFixture::LOAD,
    ];

    protected function _getEndpoint(): string
    {
        return ApiController::ROUTE_PREFIX . '/rankings/' . RankingsTable::FIRST_RANKING . '/classMerger/';
    }

    public function testGetList_managerOfTheRankingMergesOneClassIntoAnother()
    {
        $this->_showTheRankingInTheFirstStage();
        $this->_signInAsManagerOfRanking(RankingsTable::FIRST_RANKING);

        $this->get($this->_getEndpoint() . '?from_class=FE&to_class=ME');

        $json = $this->assertJsonResponseOK();
        $this->assertSame('FE', $json['data']['from']['short_name']);
        $this->assertSame('ME', $json['data']['to']['short_name']);
        $this->assertNull(ClassesTable::load()->find()->where(['id' => ClassEntity::FE])->first());
    }

    public function testGetList_managerOfAnotherRankingIsForbidden()
    {
        $this->_showTheRankingInTheFirstStage();
        $this->_signInAsManagerOfRanking($this->_insertAnotherRanking());

        $this->get($this->_getEndpoint() . '?from_class=FE&to_class=ME');

        $this->assertException('Forbidden', 403);
        $this->assertNotNull(ClassesTable::load()->find()->where(['id' => ClassEntity::FE])->first());
    }

    private function _showTheRankingInTheFirstStage(): void
    {
        $Rankings = RankingsTable::load();
        $Rankings->updateAll(
            ['event_id' => Event::FIRST_EVENT, 'stage_id' => Stage::FIRST_STAGE],
            ['id' => RankingsTable::FIRST_RANKING]
        );
        $Rankings->deleteCache(RankingsTable::FIRST_RANKING);
    }
}
