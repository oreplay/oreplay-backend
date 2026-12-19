<?php

declare(strict_types = 1);

namespace Results\Test\TestCase\Controller;

use App\Controller\ApiController;
use App\Lib\Consts\CacheGrp;
use App\Model\Table\AssignmentsTable;
use App\Test\Fixture\AssignmentsFixture;
use App\Test\Fixture\OauthAccessTokensFixture;
use App\Test\Fixture\UsersFixture;
use App\Test\TestCase\Controller\ApiCommonErrorsTest;
use Cake\Cache\Cache;
use RestApi\Model\Entity\LinkHref;
use Results\Lib\Rbac\EventDomain;
use Results\Lib\Rbac\ResultsRole;
use Results\Model\Entity\Event;
use Results\Model\Entity\Stage;
use Results\Model\Entity\StageType;
use Results\Model\Entity\UploadLog;
use Results\Model\Table\ClassesTable;
use Results\Model\Table\EventsTable;
use Results\Model\Table\RunnersTable;
use Results\Model\Table\StageOrdersTable;
use Results\Model\Table\StagesTable;
use Results\Model\Table\UploadLogsTable;
use Results\Test\Fixture\ClassesFixture;
use Results\Test\Fixture\ClubsFixture;
use Results\Test\Fixture\EventsFixture;
use Results\Test\Fixture\FederationsFixture;
use Results\Test\Fixture\RawUploadsFixture;
use Results\Test\Fixture\RunnersFixture;
use Results\Test\Fixture\StagesFixture;
use Results\Test\Fixture\StageTypesFixture;
use Results\Test\Fixture\UploadLogsFixture;
use Results\Test\Fixture\UsersEventsFixture;

class StagesControllerTest extends ApiCommonErrorsTest
{
    private const string FINAL_RESULTS_MESSAGE =
        'The results of this stage are final, make them provisional before changing them';

    protected array $fixtures = [
        FederationsFixture::LOAD,
        UsersEventsFixture::LOAD,
        UsersFixture::LOAD,
        AssignmentsFixture::LOAD,
        EventsFixture::LOAD,
        StagesFixture::LOAD,
        StageTypesFixture::LOAD,
        ClassesFixture::LOAD,
        ClubsFixture::LOAD,
        RunnersFixture::LOAD,
        OauthAccessTokensFixture::LOAD,
        UploadLogsFixture::LOAD,
        RawUploadsFixture::LOAD,
    ];

    protected function _getEndpoint(): string
    {
        return ApiController::ROUTE_PREFIX . '/events/' . Event::FIRST_EVENT . '/stages/';
    }

    public function testGetList()
    {
        $this->get($this->_getEndpoint());

        $bodyDecoded = $this->assertJsonResponseOK();
        $expected = [
            [
                '_c' => Stage::class,
                'id' => Stage::FIRST_STAGE,
                'description' => 'First stage',
                'start' => '2023-11-01T10:01:00.000+00:00',
                'external_url' => null,
                'last_dates' => ['start_list' => '2024-01-02T10:00:05.000+00:00'] + UploadLogsFixture::NO_LAST_DATES,
                '_links' => [
                    '_c' => 'StageLinks',
                    'self' => [
                        '_c' => LinkHref::class,
                        'href' => 'http://dev.example.com/api/v1/events/8f3b542c-23b9-4790-a113-b83d476c0ad9/stages/51d63e99-5d7c-4382-a541-8567015d8eed',
                    ],
                    'results' => [
                        '_c' => LinkHref::class,
                        'href' => 'http://dev.example.com/api/v1/events/8f3b542c-23b9-4790-a113-b83d476c0ad9/stages/51d63e99-5d7c-4382-a541-8567015d8eed/results/',
                    ],
                    'classes' => [
                        '_c' => LinkHref::class,
                        'href' => 'http://dev.example.com/api/v1/events/8f3b542c-23b9-4790-a113-b83d476c0ad9/stages/51d63e99-5d7c-4382-a541-8567015d8eed/classes/',
                    ]
                ],
            ],
            [
                '_c' => Stage::class,
                'id' => StagesFixture::STAGE_FEDO_2,
                'description' => 'Second stage',
                'start' => '2023-11-01T10:02:00.000+00:00',
                'external_url' => null,
                'last_dates' => UploadLogsFixture::NO_LAST_DATES,
                '_links' => [
                    '_c' => 'StageLinks',
                    'self' => [
                        '_c' => LinkHref::class,
                        'href' => 'http://dev.example.com/api/v1/events/8f3b542c-23b9-4790-a113-b83d476c0ad9/stages/8f45d409-72bc-4cdc-96e9-0a2c4504d964',
                    ],
                    'results' => [
                        '_c' => LinkHref::class,
                        'href' => 'http://dev.example.com/api/v1/events/8f3b542c-23b9-4790-a113-b83d476c0ad9/stages/8f45d409-72bc-4cdc-96e9-0a2c4504d964/results/',
                    ],
                    'classes' => [
                        '_c' => LinkHref::class,
                        'href' => 'http://dev.example.com/api/v1/events/8f3b542c-23b9-4790-a113-b83d476c0ad9/stages/8f45d409-72bc-4cdc-96e9-0a2c4504d964/classes/',
                    ]
                ],
            ],
        ];
        $this->assertEquals($expected, ($bodyDecoded['data']));
    }

    public function testGetData()
    {
        $this->get($this->_getEndpoint() . StagesFixture::STAGE_FEDO_2);

        $bodyDecoded = $this->assertJsonResponseOK();
        $expected = [
            '_c' => Stage::class,
            'id' => StagesFixture::STAGE_FEDO_2,
            'description' => 'Second stage',
            'start' => '2023-11-01T10:02:00.000+00:00',
            'external_url' => null,
            'stage_type' => [
                '_c' => StageType::class,
                'id' => StageType::CLASSIC,
                'description' => 'Foot-O, MTBO, Ski-O',
            ],
            'last_dates' => UploadLogsFixture::NO_LAST_DATES,
            '_links' => [
                '_c' => 'StageLinks',
                'self' => [
                    '_c' => LinkHref::class,
                    'href' => 'http://dev.example.com/api/v1/events/8f3b542c-23b9-4790-a113-b83d476c0ad9/stages/8f45d409-72bc-4cdc-96e9-0a2c4504d964',
                ],
                'results' => [
                    '_c' => LinkHref::class,
                    'href' => 'http://dev.example.com/api/v1/events/8f3b542c-23b9-4790-a113-b83d476c0ad9/stages/8f45d409-72bc-4cdc-96e9-0a2c4504d964/results/',
                ],
                'classes' => [
                    '_c' => LinkHref::class,
                    'href' => 'http://dev.example.com/api/v1/events/8f3b542c-23b9-4790-a113-b83d476c0ad9/stages/8f45d409-72bc-4cdc-96e9-0a2c4504d964/classes/',
                ]
            ],
        ];
        $this->assertEquals($expected, $bodyDecoded['data']);
    }

    public function testAddNew()
    {
        $description = 'My new test stage';
        $data = [
            '_c' => 'PostStagesBody',
            'description' => $description,
        ];
        $this->post($this->_getEndpoint(), $data);

        $bodyDecoded = $this->assertJsonResponseOK()['data'];
        $this->assertEquals($description, $bodyDecoded['description']);
        $this->assertEquals(StageType::CLASSIC, $bodyDecoded['stage_type']['id']);
    }

    public function testAddNew_includingOptionalStageType()
    {
        $description = 'My other test stage';
        $data = [
            '_c' => 'PostStagesBody',
            'description' => $description,
            'stage_type_id' => StageType::MASS_START,
            'start' => '2024-06-10T09:30:00.000+00:00',
        ];
        $this->post($this->_getEndpoint(), $data);

        $bodyDecoded = $this->assertJsonResponseOK()['data'];
        $this->assertEquals($description, $bodyDecoded['description']);
        $this->assertEquals(StageType::MASS_START, $bodyDecoded['stage_type']['id']);
        $this->assertEquals($data['start'], $bodyDecoded['start'], 'a stage can be created with a start time');
    }

    public function testEdit()
    {
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
        $data = [
            '_c' => 'PatchStagesBody',
            'description' => 'Some stage',
            'stage_type_id' => StageType::SCORE,
            'start' => '2024-06-10T09:30:00.000+00:00',
        ];
        $this->patch($this->_getEndpoint() . Stage::FIRST_STAGE, $data);

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals($data['description'], $bodyDecoded['data']['description']);
        $this->assertEquals($data['start'], $bodyDecoded['data']['start'], 'the start time was replaced');
        /** @var Stage $db */
        $db = StagesTable::load()->get(Stage::FIRST_STAGE);
        $this->assertEquals($data['description'], $db->description);
        $this->assertEquals($data['stage_type_id'], $db->stage_type_id);
        $this->assertEquals('2024-06-10 09:30:00', $db->start->format('Y-m-d H:i:s'));
    }

    public function testEdit_shouldSaveTheTrailOResultsUrl()
    {
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
        $data = [
            '_c' => 'PatchStagesBody',
            'description' => 'Trail-O stage',
            'stage_type_id' => StageType::TRAIL,
            'start' => '2024-06-10T09:30:00.000+00:00',
            'external_url' => 'https://top.yq.cz/event/123/results',
        ];
        $this->patch($this->_getEndpoint() . Stage::FIRST_STAGE, $data);

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals($data['external_url'], $bodyDecoded['data']['external_url']);
        /** @var Stage $db */
        $db = StagesTable::load()->get(Stage::FIRST_STAGE);
        $this->assertEquals(StageType::TRAIL, $db->stage_type_id);
        $this->assertEquals($data['external_url'], $db->external_url);
    }

    public function testEdit_shouldSaveAJaruoriResultsUrl()
    {
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
        $url = 'https://jaruori.es/eventos/2021xermade/index.html';
        $this->patch($this->_getEndpoint() . Stage::FIRST_STAGE, ['external_url' => $url]);

        $this->assertJsonResponseOK();
        $this->assertEquals($url, StagesTable::load()->get(Stage::FIRST_STAGE)->external_url);
    }

    public function testEdit_shouldClearTheResultsUrl()
    {
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
        $stages = StagesTable::load();
        $stages->updateAll(['external_url' => 'https://top.yq.cz/event/1'], ['id' => Stage::FIRST_STAGE]);
        $this->patch($this->_getEndpoint() . Stage::FIRST_STAGE, [
            '_c' => 'PatchStagesBody',
            'external_url' => null,
        ]);

        $this->assertJsonResponseOK();
        $this->assertNull($stages->get(Stage::FIRST_STAGE)->external_url);
    }

    public function testEdit_shouldRejectAResultsUrlFromAnotherSite()
    {
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
        $this->patch($this->_getEndpoint() . Stage::FIRST_STAGE, ['external_url' => 'https://example.com/results']);

        $this->assertResponseCode(400);
        $this->assertNull(StagesTable::load()->get(Stage::FIRST_STAGE)->external_url);
    }

    public function testEdit_shouldSetStateEnded()
    {
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
        $data = [
            '_c' => 'PatchStagesBody',
            'state_end' => true,
        ];
        $this->patch($this->_getEndpoint() . Stage::FIRST_STAGE, $data);

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals('First stage', $bodyDecoded['data']['description']);
        $this->assertNotNull($bodyDecoded['data']['last_dates']['final']);

        $logs = UploadLogsTable::load()->find()
            ->where(['stage_id' => Stage::FIRST_STAGE, 'state' => UploadLog::STATE_ENDED])->all()->count();
        $this->assertEquals(1, $logs);
    }

    private function _makeFirstStageFinal(): void
    {
        UploadLogsTable::load()->saveStateEnded(Event::FIRST_EVENT, Stage::FIRST_STAGE);
    }

    private function _isFirstStageFinal(): bool
    {
        return UploadLogsTable::load()->find()
            ->where(['stage_id' => Stage::FIRST_STAGE, 'state' => UploadLog::STATE_ENDED])->count() > 0;
    }

    public function testEdit_shouldRefuseToEditAFinalStage()
    {
        $this->skipNextRequestInSwagger();
        $this->_makeFirstStageFinal();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
        $this->patch($this->_getEndpoint() . Stage::FIRST_STAGE, ['start' => '2024-06-10T09:30:00.000+00:00']);

        $this->assertExceptionMessage(self::FINAL_RESULTS_MESSAGE, 409);
        $db = StagesTable::load()->get(Stage::FIRST_STAGE);
        $this->assertEquals('2023-11-01 10:01:00', $db->start->format('Y-m-d H:i:s'));
    }

    public function testEdit_shouldMakeAFinalStageProvisional()
    {
        $this->skipNextRequestInSwagger();
        $this->_makeFirstStageFinal();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
        $this->patch($this->_getEndpoint() . Stage::FIRST_STAGE, ['state_end' => false]);

        $this->assertJsonResponseOK();
        $this->assertFalse($this->_isFirstStageFinal());
    }

    public function testDelete_shouldRefuseToDeleteAFinalStage()
    {
        $this->skipNextRequestInSwagger();
        $this->_makeFirstStageFinal();
        $this->delete($this->_getEndpoint() . Stage::FIRST_STAGE);

        $this->assertExceptionMessage(self::FINAL_RESULTS_MESSAGE, 409);
        $this->assertNotNull(StagesTable::load()->findById(Stage::FIRST_STAGE)->first());
    }

    public function testDelete_shouldRefuseToCleanAFinalStage()
    {
        $this->skipNextRequestInSwagger();
        $this->_makeFirstStageFinal();
        $this->delete($this->_getEndpoint() . Stage::FIRST_STAGE . '?clean=1');

        $this->assertExceptionMessage(self::FINAL_RESULTS_MESSAGE, 409);
        $this->assertTrue($this->_isFirstStageFinal());
        $this->assertEquals(0, UploadLogsTable::load()->find()
            ->where(['stage_id' => Stage::FIRST_STAGE, 'state' => 0])->count());
    }

    public function testEdit_adminCanEditStageInEventTheyDoNotOwn()
    {
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
        $url = ApiController::ROUTE_PREFIX . '/events/' . EventsFixture::FIRST_RAID
            . '/stages/' . StagesFixture::STAGE_RAID;
        $this->patch($url, ['description' => 'Edited by admin']);

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals('Edited by admin', $bodyDecoded['data']['description']);
    }

    public function testEdit_nonAdminNonOwnerIsForbidden()
    {
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $url = ApiController::ROUTE_PREFIX . '/events/' . EventsFixture::FIRST_RAID
            . '/stages/' . StagesFixture::STAGE_RAID;
        $this->patch($url, ['description' => 'Hacked']);

        $this->assertResponseCode(403);
        $this->assertEquals('Stage raid', StagesTable::load()->get(StagesFixture::STAGE_RAID)->description);
    }

    private function _raidStagesUrl(): string
    {
        return ApiController::ROUTE_PREFIX . '/events/' . EventsFixture::FIRST_RAID . '/stages/';
    }

    private function _raidStageUrl(): string
    {
        return $this->_raidStagesUrl() . StagesFixture::STAGE_RAID;
    }

    private function _makeNonAdminOwnerOfFirstEvent(): void
    {
        AssignmentsTable::load()->assign(
            UsersFixture::USER_NON_ADMIN_ID,
            ResultsRole::EVENT_MANAGER,
            EventDomain::of(Event::FIRST_EVENT),
            false
        );
    }

    private function _stagesInEvent(string $eventId): int
    {
        return StagesTable::load()->find()->where(['event_id' => $eventId])->count();
    }

    public function testEdit_shouldNotEditWithInvalidToken()
    {
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken('bad_token');
        $this->patch($this->_getEndpoint() . Stage::FIRST_STAGE, ['description' => 'Hacked']);

        $this->assertResponseCode(401);
        $this->assertEquals('First stage', StagesTable::load()->get(Stage::FIRST_STAGE)->description);
    }

    public function testEdit_ownerWhoIsNotAdminCanEditTheirStage()
    {
        $this->_makeNonAdminOwnerOfFirstEvent();
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $this->patch($this->_getEndpoint() . Stage::FIRST_STAGE, ['description' => 'Edited by its owner']);

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals('Edited by its owner', $bodyDecoded['data']['description']);
    }

    public function testEdit_shouldNotEditAStageOfAnotherEvent()
    {
        $this->_makeNonAdminOwnerOfFirstEvent();
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $this->patch($this->_getEndpoint() . StagesFixture::STAGE_RAID, ['description' => 'Hacked']);

        $this->assertException('Forbidden', 403, 'The stage is not from this event');
        $this->assertEquals('Stage raid', StagesTable::load()->get(StagesFixture::STAGE_RAID)->description);
    }

    public function testAddNew_shouldNotAddWithInvalidToken()
    {
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken('bad_token');
        $this->post($this->_getEndpoint(), ['description' => 'Hacked stage']);

        $this->assertResponseCode(401);
        $this->assertEquals(2, $this->_stagesInEvent(Event::FIRST_EVENT));
    }

    public function testAddNew_shouldNotAddInADeletedEventOfItsManager()
    {
        $this->_makeNonAdminOwnerOfFirstEvent();
        EventsTable::load()->softDelete(Event::FIRST_EVENT);
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $this->post($this->_getEndpoint(), ['description' => 'Stage of a deleted event']);

        $this->assertResponseCode(404);
        $this->assertEquals(2, $this->_stagesInEvent(Event::FIRST_EVENT));
    }

    public function testAddNew_nonAdminNonOwnerIsForbidden()
    {
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $this->post($this->_raidStagesUrl(), ['description' => 'Hacked stage']);

        $this->assertResponseCode(403);
        $this->assertEquals(1, $this->_stagesInEvent(EventsFixture::FIRST_RAID));
    }

    public function testAddNew_refusesTheIdOfAStageOfAnotherEvent()
    {
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
        $this->post($this->_raidStagesUrl(), ['id' => StagesFixture::STAGE_FEDO_2, 'description' => 'Taken']);

        $this->assertResponseCode(409);
        $this->assertSame(Event::FIRST_EVENT, StagesTable::load()->get(StagesFixture::STAGE_FEDO_2)->event_id);
        $this->assertEquals(1, $this->_stagesInEvent(EventsFixture::FIRST_RAID));
    }

    public function testAddNew_adminCanAddInAnEventTheyDoNotOwn()
    {
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
        $this->post($this->_raidStagesUrl(), ['description' => 'Added by admin']);

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals('Added by admin', $bodyDecoded['data']['description']);
        $this->assertEquals(2, $this->_stagesInEvent(EventsFixture::FIRST_RAID));
    }

    public function testDelete_shouldNotDeleteWithInvalidToken()
    {
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken('bad_token');
        $this->delete($this->_getEndpoint() . Stage::FIRST_STAGE);

        $this->assertResponseCode(401);
        $this->assertNotNull(StagesTable::load()->findById(Stage::FIRST_STAGE)->first());
    }

    public function testDelete_nonAdminNonOwnerIsForbidden()
    {
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $this->delete($this->_raidStageUrl());

        $this->assertResponseCode(403);
        $this->assertNotNull(StagesTable::load()->findById(StagesFixture::STAGE_RAID)->first());
        $this->assertNotNull(RunnersTable::load()->findById(RunnersFixture::RUNNER_RAID_ID)->first());
    }

    public function testDelete_shouldNotDeleteAStageOfAnotherEvent()
    {
        $this->_makeNonAdminOwnerOfFirstEvent();
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $this->delete($this->_getEndpoint() . StagesFixture::STAGE_RAID);

        $this->assertException('Forbidden', 403, 'The stage is not from this event');
        $this->assertNotNull(StagesTable::load()->findById(StagesFixture::STAGE_RAID)->first());
    }

    public function testDelete_adminCanDeleteAStageOfAnEventTheyDoNotOwn()
    {
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
        $this->delete($this->_raidStageUrl());

        $this->assertResponse204NoContent();
        $this->assertNull(StagesTable::load()->findById(StagesFixture::STAGE_RAID)->first());
    }

    public function testDelete_withCleanParamShouldNotRemoveStageButEmptyContents()
    {
        $this->delete($this->_getEndpoint() . Stage::FIRST_STAGE . '?clean=1');

        $this->assertEquals(204, $this->_response->getStatusCode(), $this->_getBodyAsString());
        $stage = StagesTable::load()->findById(Stage::FIRST_STAGE)->first();
        $this->assertEquals(Stage::FIRST_STAGE, $stage->id);
        $class = ClassesTable::load()->findById(Stage::FIRST_STAGE)->first();
        $this->assertNull($class);
    }

    public function testDelete_withoutCleanParamShouldRemoveStage()
    {
        $this->delete($this->_getEndpoint() . Stage::FIRST_STAGE . '');

        $this->assertEquals(204, $this->_response->getStatusCode(), $this->_getBodyAsString());
        $stage = StagesTable::load()->findById(Stage::FIRST_STAGE)->first();
        $this->assertNull($stage);
        $class = ClassesTable::load()->findById(Stage::FIRST_STAGE)->first();
        $this->assertNull($class);
    }

    public function testDelete_shouldNotServeADeletedClassFromTheCache()
    {
        $this->flushMemcached();
        $classes = ClassesTable::load();
        $this->assertNotNull($classes->getByShortName(Event::FIRST_EVENT, Stage::FIRST_STAGE, 'ME'),
            'the class is resolved and cached before the stage is deleted');

        $this->delete($this->_getEndpoint() . Stage::FIRST_STAGE);
        $this->assertEquals(204, $this->_response->getStatusCode(), $this->_getBodyAsString());

        $this->assertNull($classes->getByShortName(Event::FIRST_EVENT, Stage::FIRST_STAGE, 'ME'),
            'the class is soft deleted, so the next upload must not resolve it from the cache');
    }

    public function testDelete_shouldForgetTheMemoisedStageOrders()
    {
        $this->flushMemcached();
        // the key it memoises under, kept here so the test breaks if it moves
        $stageOrdersKey = '_getAllInSt3age_' . Stage::FIRST_STAGE;
        StageOrdersTable::load()->getAllInStage(Stage::FIRST_STAGE);
        $this->assertNotNull(Cache::read($stageOrdersKey, CacheGrp::DEFAULT), 'stage orders are memoised');

        $this->delete($this->_getEndpoint() . Stage::FIRST_STAGE);
        $this->assertEquals(204, $this->_response->getStatusCode(), $this->_getBodyAsString());

        $this->assertNull(Cache::read($stageOrdersKey, CacheGrp::DEFAULT),
            'the stage orders were deleted with the stage');
    }
}
