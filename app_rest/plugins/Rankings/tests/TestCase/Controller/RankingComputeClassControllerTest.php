<?php

declare(strict_types = 1);

namespace Rankings\Test\TestCase\Controller;

use App\Controller\ApiController;
use App\Test\Fixture\AssignmentsFixture;
use App\Test\Fixture\OauthAccessTokensFixture;
use App\Test\Fixture\UsersFixture;
use App\Test\TestCase\Controller\ApiCommonErrorsTest;
use Rankings\Lib\Rbac\Access\InternalRankingSecret;
use Rankings\Lib\ScoringAlgorithms\ScoringAlgorithm;
use Rankings\Model\Table\RankingsTable;
use Rankings\Test\Fixture\RankingsFixture;
use Results\Lib\Consts\StatusCode;
use Results\Lib\Consts\UploadTypes;
use Results\Model\Entity\ClassEntity;
use Results\Model\Entity\Event;
use Results\Model\Entity\ResultType;
use Results\Model\Entity\Stage;
use Results\Model\Entity\StageOrder;
use Results\Model\Table\EventsTable;
use Results\Model\Table\RunnerResultsTable;
use Results\Model\Table\StageOrdersTable;
use Results\Test\Fixture\ClassesFixture;
use Results\Test\Fixture\ClubsFixture;
use Results\Test\Fixture\ControlsFixture;
use Results\Test\Fixture\ControlTypesFixture;
use Results\Test\Fixture\EventsFixture;
use Results\Test\Fixture\ResultTypesFixture;
use Results\Test\Fixture\RunnerResultsFixture;
use Results\Test\Fixture\RunnersFixture;
use Results\Test\Fixture\StageOrdersFixture;
use Results\Test\Fixture\StagesFixture;

class RankingComputeClassControllerTest extends ApiCommonErrorsTest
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
        RankingsFixture::LOAD,
        StageOrdersFixture::LOAD,
        OauthAccessTokensFixture::LOAD,
        UsersFixture::LOAD,
        AssignmentsFixture::LOAD,
    ];

    protected function _getEndpoint(): string
    {
        return ApiController::ROUTE_PREFIX . '/rankings/' . RankingsTable::FIRST_RANKING . '/events/' . Event::FIRST_EVENT
            . '/stages/' . Stage::FIRST_STAGE . '/classes/' . ClassEntity::ME . '/compute/';
    }

    public function testAddNew()
    {
        StageOrdersTable::load()->deleteCache(StagesFixture::STAGE_RANKING);
        $params = [
            InternalRankingSecret::FIELD => InternalRankingSecret::value(),
        ];
        $this->post($this->_getEndpoint(), $params);

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals('M Elite', $bodyDecoded['data']['long_name']);
        $this->assertEquals(1, count($bodyDecoded['data']['runners']));
        $overalls = $bodyDecoded['data']['runners'][0]['overalls'];
        $expectedOveralls = [
            '_c' => 'Overalls',
            'parts' =>[
                [
                    '_c' => 'PartialOverall',
                    'id' => $overalls['parts'][0]['id'] ?? 'undefined_parts.0.id',
                    'stage_order' => 1,
                    'stage' => [
                        '_c' => StageOrder::class,
                        'id' => $overalls['parts'][0]['stage']['id'] ?? 'undefined_parts.0.stage.id',
                        'description' => 'Test Foot-o',
                    ],
                    'position' => 1,
                    'time_seconds' => null,
                    'time_behind' => null,
                    'points_final' => 100,
                    'points_behind' => null,
                    'upload_type' => UploadTypes::TOTAL_POINTS,
                    'note' => null,
                    'status_code' => '0',
                    'is_nc' => null,
                    'contributory' => true,
                ],
            ],
            'overall' => [
                '_c' => 'PartialOverall',
                'id' => $overalls['overall']['id'] ?? 'undefined_overall.id',
                'stage_order' => 1,
                'stage' => null,
                'position' => ScoringAlgorithm::NEEDS_POSITION,
                'time_seconds' => null,
                'time_behind' => null,
                'points_final' => 100,
                'points_behind' => null,
                'upload_type' => UploadTypes::RANKING_COMPUTED,
                'note' => null,
                'status_code' => StatusCode::OK,
                'is_nc' => null,
                'contributory' => null,
            ],
        ];
        $this->assertEquals($expectedOveralls, $overalls);
    }

    public function testAddNewStoresTheStageOrderOfTheComputedStage()
    {
        $this->skipNextRequestInSwagger();
        $this->_saveRankingStageOrder(1, StagesFixture::STAGE_FEDO_2);
        $this->_saveRankingStageOrder(2, Stage::FIRST_STAGE);
        $this->_saveRankingStageOrder(3, StagesFixture::STAGE_RAID);

        $this->post($this->_getEndpoint(), [InternalRankingSecret::FIELD => InternalRankingSecret::value()]);

        $bodyDecoded = $this->assertJsonResponseOK();
        $parts = $bodyDecoded['data']['runners'][0]['overalls']['parts'];
        $this->assertEquals([2], array_column($parts, 'stage_order'));
        $this->assertEquals([2], $this->_storedComputedStageOrders());
    }

    public function testAddNewTwiceReplacesTheComputedResults()
    {
        $this->skipNextRequestInSwagger();
        StageOrdersTable::load()->deleteCache(StagesFixture::STAGE_RANKING);
        $params = [InternalRankingSecret::FIELD => InternalRankingSecret::value()];
        $this->post($this->_getEndpoint(), $params);
        $this->assertJsonResponseOK();

        $this->skipNextRequestInSwagger();
        $this->post($this->_getEndpoint(), $params);

        $this->assertJsonResponseOK();
        $this->assertEquals([1], $this->_storedComputedStageOrders());
    }

    public function testAddNew_signedInManagerOfTheRankingComputesTheClass()
    {
        StageOrdersTable::load()->deleteCache(StagesFixture::STAGE_RANKING);
        $this->_signInAsManagerOfRanking(RankingsTable::FIRST_RANKING);

        $this->skipNextRequestInSwagger();
        $this->post($this->_getEndpoint(), ['secret' => 'auth']);

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals('M Elite', $bodyDecoded['data']['long_name']);
        $this->assertEquals([1], $this->_storedComputedStageOrders());
    }

    public function testAddNew_signedInManagerOfAnotherRankingIsForbidden()
    {
        $this->_signInAsManagerOfRanking($this->_insertAnotherRanking());

        $this->skipNextRequestInSwagger();
        $this->post($this->_getEndpoint(), ['secret' => 'auth']);

        $this->assertException('Forbidden', 403);
        $this->assertEquals([], $this->_storedComputedStageOrders());
    }

    public function testAddNew_signedInManagerCannotComputeFromAHiddenEventTheyCannotRead()
    {
        EventsTable::load()->updateAll(['is_hidden' => true], ['id' => Event::FIRST_EVENT]);
        $this->_signInAsManagerOfRanking(RankingsTable::FIRST_RANKING);

        $this->skipNextRequestInSwagger();
        $this->post($this->_getEndpoint(), ['secret' => 'auth']);

        $this->assertException('Forbidden', 403);
        $this->assertEquals([], $this->_storedComputedStageOrders());
    }

    public function testAddNew_internalCallComputesFromAHiddenEvent()
    {
        EventsTable::load()->updateAll(['is_hidden' => true], ['id' => Event::FIRST_EVENT]);
        StageOrdersTable::load()->deleteCache(StagesFixture::STAGE_RANKING);
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);

        $this->skipNextRequestInSwagger();
        $this->post($this->_getEndpoint(), [InternalRankingSecret::FIELD => InternalRankingSecret::value()]);

        $this->assertEquals('M Elite', $this->assertJsonResponseOK()['data']['long_name']);
    }

    public function testAddNew_internalCallWithoutASessionComputesTheClass()
    {
        StageOrdersTable::load()->deleteCache(StagesFixture::STAGE_RANKING);
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);

        $this->skipNextRequestInSwagger();
        $this->post($this->_getEndpoint(), [InternalRankingSecret::FIELD => InternalRankingSecret::value()]);

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals('M Elite', $bodyDecoded['data']['long_name']);
    }

    public function testAddNew_withoutSecretNorSessionIsRefused()
    {
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);

        $this->skipNextRequestInSwagger();
        $this->post($this->_getEndpoint(), ['secret' => 'not-the-internal-secret']);

        $this->assertException('Unauthorized', 401);
        $this->assertEquals([], $this->_storedComputedStageOrders());
    }

    private function _saveRankingStageOrder(int $stageOrder, string $originalStageId): void
    {
        $StageOrders = StageOrdersTable::load();
        /** @var StageOrder $entity */
        $entity = $StageOrders->fillNewWithUuid([]);
        $entity->event_id = EventsFixture::EVENT_TOMORROW_RANKING;
        $entity->stage_id = StagesFixture::STAGE_RANKING;
        $entity->original_stage_id = $originalStageId;
        $entity->description = 'Stage ' . $stageOrder;
        $entity->stage_order = $stageOrder;
        $StageOrders->saveOrFail($entity);
        $StageOrders->deleteCache(StagesFixture::STAGE_RANKING);
    }

    private function _storedComputedStageOrders(): array
    {
        return RunnerResultsTable::load()->find()
            ->where([
                'stage_id' => StagesFixture::STAGE_RANKING,
                'result_type_id' => ResultType::PARTIAL_OVERALL,
                'upload_type' => UploadTypes::TOTAL_POINTS,
            ])
            ->all()
            ->extract('stage_order')
            ->toList();
    }
}
