<?php

declare(strict_types = 1);

namespace Rankings\Test\TestCase\Controller;

use App\Controller\ApiController;
use App\Model\Table\AssignmentsTable;
use App\Test\Fixture\AssignmentsFixture;
use App\Test\Fixture\OauthAccessTokensFixture;
use App\Test\Fixture\UsersFixture;
use App\Test\TestCase\Controller\ApiCommonErrorsTest;
use Rankings\Model\Table\RankingsTable;
use Rankings\Test\Fixture\RankingsFixture;
use Results\Lib\Rbac\EventDomain;
use Results\Lib\Rbac\ResultsRole;
use Results\Model\Entity\Event;
use Results\Model\Entity\Stage;
use Results\Model\Table\EventsTable;
use Results\Model\Table\StagesTable;
use Results\Test\Fixture\ClassesFixture;
use Results\Test\Fixture\ClubsFixture;
use Results\Test\Fixture\ControlsFixture;
use Results\Test\Fixture\ControlTypesFixture;
use Results\Test\Fixture\EventsFixture;
use Results\Test\Fixture\ResultTypesFixture;
use Results\Test\Fixture\RunnerResultsFixture;
use Results\Test\Fixture\RunnersFixture;
use Results\Test\Fixture\StagesFixture;

class RankingComputeStageControllerTest extends ApiCommonErrorsTest
{
    use RankingManagersTrait;

    protected array $fixtures = [
        EventsFixture::LOAD,
        StagesFixture::LOAD,
        ClubsFixture::LOAD,
        ClassesFixture::LOAD,
        RunnersFixture::LOAD,
        RunnerResultsFixture::LOAD,
        //SplitsFixture::LOAD,
        ControlsFixture::LOAD,
        ControlTypesFixture::LOAD,
        //TeamsFixture::LOAD,
        //TeamResultsFixture::LOAD,
        ResultTypesFixture::LOAD,
        OauthAccessTokensFixture::LOAD,
        UsersFixture::LOAD,
        AssignmentsFixture::LOAD,
        RankingsFixture::LOAD,
    ];

    protected function _getEndpoint(): string
    {
        return ApiController::ROUTE_PREFIX . '/rankings/' . RankingsTable::FIRST_RANKING . '/events/' . Event::FIRST_EVENT
            . '/stages/' . Stage::FIRST_STAGE . '/compute/';
    }

    public function testAddNew_toProduction()
    {
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
        $params = [
            'classes' => 'all'
        ];
        $this->post($this->_getEndpoint(), $params);

        $body = $this->_getBodyAsString();
        $this->assertResponseFailure($body);

        $bodyDecoded = json_decode($body, true);
        $string = 'Ranking compute errors: [{"error":"';
        if (str_contains($bodyDecoded['message'], 'failed during DNS lookup')) {
            $this->markTestSkipped($bodyDecoded['message']);
        }
        $this->assertStringStartsWith($string, $bodyDecoded['message']);
    }

    public function testAddNew_onlyClassList()
    {
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
        $params = [
            'classes' => 'all'
        ];
        $this->post($this->_getEndpoint() . '?only_class_list=1', $params);

        $bodyDecoded = $this->assertJsonResponseOK();
        $expected = [
            'data' => [
                '/rankings/regional100pts/events/8f3b542c-23b9-4790-a113-b83d476c0ad9/stages/51d63e99-5d7c-4382-a541-8567015d8eed/classes/d8a87faf-68a4-487b-8f28-6e0ead6c1a56/compute/',
                '/rankings/regional100pts/events/8f3b542c-23b9-4790-a113-b83d476c0ad9/stages/51d63e99-5d7c-4382-a541-8567015d8eed/classes/d8a87faf-68a4-487b-8f28-6e0ead6c1a57/compute/'
            ]
        ];
        $this->assertEquals($expected, $bodyDecoded);
    }

    public function testAddNew_managerOfTheRankingListsItsClasses()
    {
        $this->_signInAsManagerOfRanking(RankingsTable::FIRST_RANKING);

        $this->skipNextRequestInSwagger();
        $this->post($this->_getEndpoint() . '?only_class_list=1', ['classes' => 'all']);

        $this->assertCount(2, $this->assertJsonResponseOK()['data']);
    }

    public function testAddNew_managerOfAnotherRankingIsForbidden()
    {
        $this->_signInAsManagerOfRanking($this->_insertAnotherRanking());

        $this->skipNextRequestInSwagger();
        $this->post($this->_getEndpoint() . '?only_class_list=1', ['classes' => 'all']);

        $this->assertException('Forbidden', 403);
    }

    public function testAddNew_managerCannotComputeFromAHiddenEventTheyCannotRead()
    {
        EventsTable::load()->updateAll(['is_hidden' => true], ['id' => Event::FIRST_EVENT]);
        $this->_signInAsManagerOfRanking(RankingsTable::FIRST_RANKING);

        $this->skipNextRequestInSwagger();
        $this->post($this->_getEndpoint() . '?only_class_list=1', ['classes' => 'all']);

        $this->assertException('Forbidden', 403);
    }

    public function testAddNew_managerComputesFromAHiddenEventTheyMayRead()
    {
        EventsTable::load()->updateAll(['is_hidden' => true], ['id' => Event::FIRST_EVENT]);
        $this->_signInAsManagerOfRanking(RankingsTable::FIRST_RANKING);
        $managesTheSource = EventDomain::of(Event::FIRST_EVENT);
        AssignmentsTable::load()->assign(UsersFixture::USER_NON_ADMIN_ID, ResultsRole::EVENT_MANAGER, $managesTheSource, false);

        $this->skipNextRequestInSwagger();
        $this->post($this->_getEndpoint() . '?only_class_list=1', ['classes' => 'all']);

        $this->assertCount(2, $this->assertJsonResponseOK()['data']);
    }

    public function testAddNew_refusesAStageOfAnotherEvent()
    {
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
        $endpoint = ApiController::ROUTE_PREFIX . '/rankings/' . RankingsTable::FIRST_RANKING . '/events/'
            . Event::FIRST_EVENT . '/stages/' . StagesFixture::STAGE_RAID . '/compute/';

        $this->skipNextRequestInSwagger();
        $this->post($endpoint . '?only_class_list=1', ['classes' => 'all']);

        $this->assertException('Forbidden', 403);
    }

    public function testAddNew_refusesADeletedStage()
    {
        StagesTable::load()->softDelete(Stage::FIRST_STAGE);
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);

        $this->skipNextRequestInSwagger();
        $this->post($this->_getEndpoint() . '?only_class_list=1', ['classes' => 'all']);

        $this->assertException('Forbidden', 403);
    }
}
