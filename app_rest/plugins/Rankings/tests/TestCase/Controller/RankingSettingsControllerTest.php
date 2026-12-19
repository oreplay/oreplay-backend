<?php

declare(strict_types = 1);

namespace Rankings\Test\TestCase\Controller;

use App\Controller\ApiController;
use App\Lib\Rbac\Action;
use App\Lib\Rbac\Authorizer;
use App\Lib\Rbac\CoreRole;
use App\Lib\Rbac\Domain;
use App\Model\Table\AssignmentsTable;
use App\Test\Fixture\AssignmentsFixture;
use App\Test\Fixture\OauthAccessTokensFixture;
use App\Test\Fixture\UsersFixture;
use App\Test\TestCase\Controller\ApiCommonErrorsTest;
use Cake\Cache\Cache;
use Rankings\Lib\Rbac\RankingDomain;
use Rankings\Lib\Rbac\RankingsRole;
use Rankings\Lib\ScoringAlgorithms\SimpleScoreCalculator;
use Rankings\Model\Table\RankingsTable;
use Rankings\Test\Fixture\RankingsFixture;
use Results\Lib\Rbac\EventDomain;
use Results\Lib\Rbac\ResultsRole;
use Results\Model\Entity\Event;
use Results\Model\Entity\Federation;
use Results\Model\Entity\Stage;
use Results\Test\Fixture\EventsFixture;
use Results\Test\Fixture\FederationsFixture;
use Results\Test\Fixture\StagesFixture;
use Results\Test\Fixture\StageTypesFixture;

class RankingSettingsControllerTest extends ApiCommonErrorsTest
{
    use RankingManagersTrait;

    private const string OTHER_RANKING = '0b3a1c55-2f61-4d0e-9a51-7c1f3d9e8a10';

    protected array $fixtures = [
        EventsFixture::LOAD,
        StagesFixture::LOAD,
        OauthAccessTokensFixture::LOAD,
        UsersFixture::LOAD,
        AssignmentsFixture::LOAD,
        RankingsFixture::LOAD,
        FederationsFixture::LOAD,
        StageTypesFixture::LOAD,
    ];

    protected function _getEndpoint(): string
    {
        return ApiController::ROUTE_PREFIX . '/rankings/';
    }

    private function _validCreateData(): array
    {
        return [
            'scoring_algorithm' => SimpleScoreCalculator::class,
            'event_id' => EventsFixture::EVENT_TOMORROW_RANKING,
            'stage_id' => StagesFixture::STAGE_RANKING_WITHOUT_RANKING,
            'max_points' => 100,
            'round_precision' => 0,
        ];
    }

    private function _storedIncludedClassNames(string $id): string|false
    {
        return RankingsTable::load()->getConnection()
            ->execute('SELECT included_class_names FROM rankings WHERE id = ?', [$id])
            ->fetchColumn(0);
    }

    private function _insertRankingCreatedAt(string $id, string $created, array $data = []): void
    {
        $Rankings = RankingsTable::load();
        $ranking = $Rankings->newEmptyEntity();
        $ranking->id = $id;
        $withClassNames = ['included_class_names' => ['ME', 'FE']] + $this->_validCreateData();
        $ranking = $Rankings->patchEntity($ranking, $data + $withClassNames);
        $Rankings->saveOrFail($ranking);
        $Rankings->updateAll(['created' => $created], ['id' => $id]);
    }

    public function testGetListReturnsRankings()
    {
        $this->get($this->_getEndpoint());

        $json = $this->assertJsonResponseOK();
        $this->assertEquals(1, $json['total']);
        $this->assertEquals(10, $json['limit']);
        $this->assertArrayHasKey('_links', $json);
        $this->assertArrayHasKey('self', $json['_links']);
        $this->assertCount(1, $json['data']);
        $this->assertEquals(RankingsTable::FIRST_RANKING, $json['data'][0]['id']);
        $this->assertArrayHasKey('_links', $json['data'][0]);
        $this->assertArrayHasKey('self', $json['data'][0]['_links']);
        $res = 'http://dev.example.com/competitions/85a7c518-54a8-4180-9708-9dcd4e9906c7/e662499c-4d66-4675-8501-905bcfe28a41';
        $this->assertEquals($res, $json['data'][0]['_links']['results']['href']);
    }

    public function testGetListIsPaginatedAndOrderedByCreatedDesc()
    {
        // the fixture ranking 'regional100pts' is created 2024-01-02
        $this->_insertRankingCreatedAt('oldest2020', '2020-01-01 00:00:00');
        $this->_insertRankingCreatedAt(
            'newest2030',
            '2030-01-01 00:00:00',
            ['stage_id' => StagesFixture::STAGE_RANKING_WITHOUT_RANKING_2]
        );

        $this->get($this->_getEndpoint() . '?limit=2&page=1');

        $json = $this->assertJsonResponseOK();
        $this->assertEquals(3, $json['total']);
        $this->assertEquals(2, $json['limit']);
        $this->assertCount(2, $json['data']);
        // newest first, oldest paged out
        $this->assertEquals('newest2030', $json['data'][0]['id']);
        $this->assertEquals(RankingsTable::FIRST_RANKING, $json['data'][1]['id']);
    }

    public function testGetDataReturnsOneRanking()
    {
        $this->get($this->_getEndpoint() . RankingsTable::FIRST_RANKING);

        $json = $this->assertJsonResponseOK();
        $this->assertEquals(RankingsTable::FIRST_RANKING, $json['data']['id']);
        $this->assertEquals(100, $json['data']['max_points']);
        $this->assertEquals('Regional ranking 100pts', $json['data']['title']);

        $links = $json['data']['_links'];
        $this->assertStringEndsWith('/api/v1/rankings/' . RankingsTable::FIRST_RANKING, $links['self']['href']);
        $this->assertStringEndsWith(
            '/competitions/' . EventsFixture::EVENT_TOMORROW_RANKING
                . '/' . StagesFixture::STAGE_RANKING,
            $links['results']['href']
        );
    }

    public function testGetDataReturnsIncludedClassNamesAsArray()
    {
        $this->skipNextRequestInSwagger();
        $this->get($this->_getEndpoint() . RankingsTable::FIRST_RANKING);

        $json = $this->assertJsonResponseOK();
        $included = $json['data']['included_class_names'];
        $this->assertIsArray($included, 'the api exposes class names as an array of strings');
        $this->assertContains('M-12', $included);
        $this->assertContains('Absoluta parellas', $included);
        $this->assertCount(38, $included);
    }

    public function testGetListReturnsEmptyArrayWhenNoClassNamesAreConfigured()
    {
        $this->_insertRankingCreatedAt('withoutClassNames', '2030-01-01 00:00:00', [
            'included_class_names' => null,
        ]);

        $this->skipNextRequestInSwagger();
        $this->get($this->_getEndpoint());

        $json = $this->assertJsonResponseOK();
        $this->assertSame('withoutClassNames', $json['data'][0]['id']);
        $this->assertSame(
            [],
            $json['data'][0]['included_class_names'],
            'an unconfigured whitelist is an empty array, never null'
        );
    }

    public function testAddNewWithoutIncludedClassNamesStoresAnEmptyList()
    {
        $this->skipNextRequestInSwagger();
        $this->post($this->_getEndpoint(), $this->_validCreateData());

        $json = $this->assertJsonResponseOK();
        $this->assertSame(
            [],
            $json['data']['included_class_names'],
            'the whitelist is always present, even when the request omits it'
        );
        $this->assertSame('[]', $this->_storedIncludedClassNames($json['data']['id']));
    }

    public function testAddNewWithNullIncludedClassNamesStoresAnEmptyList()
    {
        $data = $this->_validCreateData();
        $data['included_class_names'] = null;

        $this->skipNextRequestInSwagger();
        $this->post($this->_getEndpoint(), $data);

        $json = $this->assertJsonResponseOK();
        $this->assertSame([], $json['data']['included_class_names']);
        $this->assertSame(
            '[]',
            $this->_storedIncludedClassNames($json['data']['id']),
            'an explicit null is normalised to an empty list'
        );
    }

    public function testEditWithoutIncludedClassNamesKeepsTheStoredList()
    {
        $data = ['title' => 'Only the title changes'];

        $this->skipNextRequestInSwagger();
        $this->patch($this->_getEndpoint() . RankingsTable::FIRST_RANKING, $data);

        $json = $this->assertJsonResponseOK();
        $this->assertContains('M-12', $json['data']['included_class_names']);
        $this->assertStringStartsWith(
            '["M-12"',
            $this->_storedIncludedClassNames(RankingsTable::FIRST_RANKING),
            'an untouched whitelist is rewritten as the same json string'
        );
    }

    public function testEditWithNullIncludedClassNamesClearsTheStoredList()
    {
        $data = ['included_class_names' => null];

        $this->skipNextRequestInSwagger();
        $this->patch($this->_getEndpoint() . RankingsTable::FIRST_RANKING, $data);

        $json = $this->assertJsonResponseOK();
        $this->assertSame([], $json['data']['included_class_names']);
        $this->assertSame('[]', $this->_storedIncludedClassNames(RankingsTable::FIRST_RANKING));
    }

    public function testGetDataNotFoundReturns404()
    {
        $this->get($this->_getEndpoint() . 'doesNotExist');

        $this->assertException('Not Found', 404);
    }

    public function testAddNew_refusesAStageThatHoldsAnotherRanking()
    {
        $this->skipNextRequestInSwagger();
        $data = ['stage_id' => StagesFixture::STAGE_RANKING] + $this->_validCreateData();

        $this->post($this->_getEndpoint(), $data);

        $this->assertResponseCode(400);
        $this->assertSame(1, RankingsTable::load()->find()->where(['stage_id' => StagesFixture::STAGE_RANKING])->count());
    }

    public function testEdit_refusesMovingARankingOntoTheStageOfAnother()
    {
        $this->_insertRankingCreatedAt(self::OTHER_RANKING, '2026-01-01 10:00:00');
        $this->skipNextRequestInSwagger();

        $this->patch($this->_getEndpoint() . self::OTHER_RANKING, ['stage_id' => StagesFixture::STAGE_RANKING]);

        $this->assertResponseCode(400);
        $this->assertNotSame(StagesFixture::STAGE_RANKING, RankingsTable::load()->get(self::OTHER_RANKING)->getStageId());
    }

    public function testAddNewGeneratesUuidServerSide()
    {
        $data = $this->_validCreateData();
        $data['title'] = 'My new ranking';
        $data['nc_true'] = 5;
        $data['nc_false'] = 10;
        $data['status_scores'] = '[null,1,2,3,4,5]';
        $data['excluded_class_names'] = '["ELITE"]';
        $data['included_class_names'] = ['ME', 'FE'];
        $data['overall_settings'] =
            '{"totalCircuitRaces":3,"maxRacesCounted":2,"organizerScoringFraction":0.5,"minPointsAsOrg":20}';
        $this->post($this->_getEndpoint(), $data);

        $json = $this->assertJsonResponseOK();
        $newId = $json['data']['id'];
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $newId);
        $this->assertEquals(SimpleScoreCalculator::class, $json['data']['scoring_algorithm']);
        $this->assertEquals('My new ranking', $json['data']['title']);

        $saved = RankingsTable::load()->get($newId);
        $this->assertEquals('My new ranking', $saved->title);
        $this->assertEquals(100, $saved->max_points);
        $this->assertEquals(5, $saved->nc_true);
        $this->assertEquals(10, $saved->nc_false);
        $this->assertEquals('[null,1,2,3,4,5]', $saved->status_scores);
        $this->assertEquals('["ELITE"]', $saved->excluded_class_names);
        $this->assertEquals(['ME', 'FE'], $saved->included_class_names);
        $this->assertEquals('["ME","FE"]', $this->_storedIncludedClassNames($newId));
        $this->assertEquals(
            '{"totalCircuitRaces":3,"maxRacesCounted":2,"organizerScoringFraction":0.5,"minPointsAsOrg":20}',
            $saved->overall_settings
        );
    }

    public function testAddNewRejectsClientProvidedNonUuidId()
    {
        $data = $this->_validCreateData();
        $data['id'] = 'regional100pts';
        $this->post($this->_getEndpoint(), $data);

        $this->assertExceptionMessage('ID must be in UUID format ISO 9834 or not provided', 400);
    }

    public function testAddNewMissingRequiredFieldReturnsValidationError()
    {
        $this->post($this->_getEndpoint(), ['max_points' => 100]);

        $this->assertException('Validation error', 400);
    }

    public function testEditUpdatesRankingAndInvalidatesCache()
    {
        $Rankings = RankingsTable::load();
        $Rankings->getCached(RankingsTable::FIRST_RANKING);
        $Rankings->getCachedByStage(StagesFixture::STAGE_RANKING);
        $byId = '_getRankingSettings_' . RankingsTable::FIRST_RANKING;
        $byStage = '_getRankingSettingsByStage_' . StagesFixture::STAGE_RANKING;
        $this->assertNotEmpty(Cache::read($byId));
        $this->assertNotEmpty(Cache::read($byStage));

        // full example of every editable property, so the generated PatchRankingSettingsBody type is
        // complete; every value differs from the fixture so the asserts prove each field is editable
        $data = [
            '_c' => 'PatchRankingSettingsBody',
            'scoring_algorithm' => SimpleScoreCalculator::class,
            'event_id' => EventsFixture::EVENT_TOMORROW_RANKING,
            'stage_id' => StagesFixture::STAGE_RANKING,
            'title' => 'My circuit title',
            'max_points' => 250,
            'round_precision' => 2,
            'nc_true' => 5,
            'nc_false' => 10,
            'status_scores' => '[null,1,2,3,4,5]',
            'excluded_class_names' => '["ELITE"]',
            'included_class_names' => ['ME', 'FE'],
            'overall_settings' => '{"totalCircuitRaces":3,"maxRacesCounted":2,"organizerScoringFraction":0.5,"minPointsAsOrg":20}',
        ];
        $this->patch($this->_getEndpoint() . RankingsTable::FIRST_RANKING, $data);

        $json = $this->assertJsonResponseOK();
        $this->assertEquals(250, $json['data']['max_points']);
        $this->assertEquals('My circuit title', $json['data']['title']);
        $this->assertEmpty(Cache::read($byId));
        $this->assertEmpty(Cache::read($byStage));

        $saved = RankingsTable::load()->get(RankingsTable::FIRST_RANKING);
        $this->assertEquals('My circuit title', $saved->title);
        $this->assertEquals(250, $saved->max_points);
        $this->assertEquals(2, $saved->round_precision);
        $this->assertEquals(5, $saved->nc_true);
        $this->assertEquals(10, $saved->nc_false);
        $this->assertEquals('[null,1,2,3,4,5]', $saved->status_scores);
        $this->assertEquals('["ELITE"]', $saved->excluded_class_names);
        $this->assertEquals(['ME', 'FE'], $saved->included_class_names);
        $this->assertEquals(
            '["ME","FE"]',
            $this->_storedIncludedClassNames(RankingsTable::FIRST_RANKING),
            'the database column keeps a json string'
        );
        $this->assertEquals(
            '{"totalCircuitRaces":3,"maxRacesCounted":2,"organizerScoringFraction":0.5,"minPointsAsOrg":20}',
            $saved->overall_settings
        );
    }

    public function testEditIgnoresIdChange()
    {
        $data = [
            '_c' => 'PatchRankingSettingsBody',
            'id' => 'hackedId',
            'max_points' => 5,
        ];
        $this->patch($this->_getEndpoint() . RankingsTable::FIRST_RANKING, $data);

        $json = $this->assertJsonResponseOK();
        // the id is untouched while the other field is updated
        $this->assertEquals(RankingsTable::FIRST_RANKING, $json['data']['id']);
        $this->assertEquals(5, $json['data']['max_points']);
        // the attempted new id was never created
        $this->assertNull(RankingsTable::load()->find()->where(['id' => 'hackedId'])->first());
    }

    public function testDeleteSoftDeletesRanking()
    {
        $this->delete($this->_getEndpoint() . RankingsTable::FIRST_RANKING);
        $this->assertResponse204NoContent();

        $Rankings = RankingsTable::load();
        // soft-deleted rows are excluded from normal reads
        $this->assertNull($Rankings->find()->where(['id' => RankingsTable::FIRST_RANKING])->first());
        // but the row still exists with the deleted timestamp set
        $deleted = $Rankings->find()->where(['id' => RankingsTable::FIRST_RANKING])->withDeleted(true)->first();
        $this->assertNotNull($deleted);
        $this->assertNotNull($deleted->deleted);
    }

    public function testSuperadminByAssignmentIsAllowed()
    {
        AssignmentsTable::load()->assign(UsersFixture::USER_NON_ADMIN_ID, CoreRole::SUPERADMIN, Domain::global(), true);
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);

        $this->skipNextRequestInSwagger();
        $this->get($this->_getEndpoint());

        $this->assertJsonResponseOK();
    }

    public function testNonManagerIsForbidden()
    {
        $this->clearUserCache();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);

        $this->get($this->_getEndpoint());

        $this->assertException('Forbidden', 403);
    }

    public function testGetList_coordinatorWithoutRankingsGetsAnEmptyList()
    {
        $this->_assignToNonAdmin(RankingsRole::RANKING_COORDINATOR, RankingDomain::collection());

        $this->skipNextRequestInSwagger();
        $this->get($this->_getEndpoint());

        $this->assertSame([], $this->assertJsonResponseOK()['data']);
    }

    public function testGetList_coordinatorSeesOnlyTheRankingsTheyMayEdit()
    {
        $this->_insertRankingCreatedAt(self::OTHER_RANKING, '2026-01-01 10:00:00');
        $this->_assignToNonAdmin(RankingsRole::RANKING_COORDINATOR, RankingDomain::collection());
        $this->_assignToNonAdmin(RankingsRole::RANKING_COORDINATOR, RankingDomain::of(RankingsTable::FIRST_RANKING));

        $this->skipNextRequestInSwagger();
        $this->get($this->_getEndpoint());

        $ids = array_column($this->assertJsonResponseOK()['data'], 'id');
        $this->assertSame([RankingsTable::FIRST_RANKING], $ids);
    }

    public function testAddNew_coordinatorCannotCreateARanking()
    {
        $this->_assignToNonAdmin(RankingsRole::RANKING_COORDINATOR, RankingDomain::collection());

        $this->skipNextRequestInSwagger();
        $this->post($this->_getEndpoint(), $this->_validCreateData());

        $this->assertException('Forbidden', 403);
    }

    public function testAddNew_managerCreatesTheEventStageAndRankingAsTheFrontendDoes()
    {
        $this->_assignToNonAdmin(RankingsRole::RANKING_MANAGER, RankingDomain::collection());
        $this->_assignToNonAdmin(ResultsRole::EVENT_MANAGER, EventDomain::collection());

        $this->skipNextRequestInSwagger();
        $this->post(ApiController::ROUTE_PREFIX . '/events/', [
            'description' => 'Regional ranking',
            'initial_date' => '2026-03-01',
            'final_date' => '2026-03-01',
            'federation_id' => Federation::FEDO,
        ]);
        $eventId = $this->assertJsonResponseOK()['data']['id'];
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $this->skipNextRequestInSwagger();
        $this->post(ApiController::ROUTE_PREFIX . '/events/' . $eventId . '/stages/', ['description' => 'Totals']);
        $stageId = $this->assertJsonResponseOK()['data']['id'];
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $this->skipNextRequestInSwagger();
        $this->post($this->_getEndpoint(), ['event_id' => $eventId, 'stage_id' => $stageId] + $this->_validCreateData());
        $newId = $this->assertJsonResponseOK()['data']['id'];
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $this->skipNextRequestInSwagger();
        $this->delete($this->_getEndpoint() . $newId);

        $this->assertResponse204NoContent();
    }

    public function testAddNew_managerCannotLinkAnEventTheyDoNotManage()
    {
        $this->_assignToNonAdmin(RankingsRole::RANKING_MANAGER, RankingDomain::collection());

        $this->skipNextRequestInSwagger();
        $this->post($this->_getEndpoint(), $this->_validCreateData());

        $this->assertException('Forbidden', 403);
        $this->assertSame(1, RankingsTable::load()->find()->count());
    }

    public function testAddNew_managerCannotLinkAStageOfAnotherEvent()
    {
        $this->_assignToNonAdmin(RankingsRole::RANKING_MANAGER, RankingDomain::collection());
        $rankingEvent = EventDomain::of(EventsFixture::EVENT_TOMORROW_RANKING);
        $this->_assignToNonAdmin(ResultsRole::EVENT_MANAGER, $rankingEvent);

        $this->skipNextRequestInSwagger();
        $this->post($this->_getEndpoint(), ['stage_id' => Stage::FIRST_STAGE] + $this->_validCreateData());

        $this->assertExceptionMessage('The stage is not from this event', 403);
        $this->assertSame(1, RankingsTable::load()->find()->count());
    }

    public function testEdit_coordinatorCannotRepointTheRankingAtAnotherEvent()
    {
        $this->_assignToNonAdmin(RankingsRole::RANKING_COORDINATOR, RankingDomain::of(RankingsTable::FIRST_RANKING));

        $this->skipNextRequestInSwagger();
        $this->patch($this->_getEndpoint() . RankingsTable::FIRST_RANKING, [
            'event_id' => Event::FIRST_EVENT,
            'stage_id' => Stage::FIRST_STAGE,
        ]);

        $this->assertException('Forbidden', 403);
        $stored = RankingsTable::load()->get(RankingsTable::FIRST_RANKING);
        $this->assertSame(EventsFixture::EVENT_TOMORROW_RANKING, $stored->getEventId());
        $this->assertSame(StagesFixture::STAGE_RANKING, $stored->getStageId());
    }

    public function testEdit_clearingTheStageIsAValidationErrorNotACrash()
    {
        $this->skipNextRequestInSwagger();
        $this->patch($this->_getEndpoint() . RankingsTable::FIRST_RANKING, ['stage_id' => null]);

        $this->assertResponseCode(400);
        $this->assertSame(StagesFixture::STAGE_RANKING, RankingsTable::load()->get(RankingsTable::FIRST_RANKING)->getStageId());
    }

    public function testEdit_coordinatorEditsTheRankingWhenItsEventAndStageStayTheSame()
    {
        $this->_assignToNonAdmin(RankingsRole::RANKING_COORDINATOR, RankingDomain::of(RankingsTable::FIRST_RANKING));

        $this->skipNextRequestInSwagger();
        $this->patch($this->_getEndpoint() . RankingsTable::FIRST_RANKING, [
            'title' => 'Renamed by its coordinator',
            'event_id' => EventsFixture::EVENT_TOMORROW_RANKING,
            'stage_id' => StagesFixture::STAGE_RANKING,
        ]);

        $this->assertSame('Renamed by its coordinator', $this->assertJsonResponseOK()['data']['title']);
    }

    public function testEdit_managerOfOneRankingCannotEditAnother()
    {
        $this->_insertRankingCreatedAt(self::OTHER_RANKING, '2026-01-01 10:00:00');
        $this->_assignToNonAdmin(RankingsRole::RANKING_MANAGER, RankingDomain::collection());
        $this->_assignToNonAdmin(RankingsRole::RANKING_MANAGER, RankingDomain::of(RankingsTable::FIRST_RANKING));

        $this->skipNextRequestInSwagger();
        $this->patch($this->_getEndpoint() . self::OTHER_RANKING, ['title' => 'Not mine']);

        $this->assertException('Forbidden', 403);
    }

    private function _assignToNonAdmin(string $role, Domain $domain): void
    {
        AssignmentsTable::load()->assign(UsersFixture::USER_NON_ADMIN_ID, $role, $domain, false);
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
    }

    public function testAddNew_refusesTheIdOfAnExistingRanking()
    {
        $anotherRanking = $this->_insertAnotherRanking();
        $this->_assignToNonAdmin(RankingsRole::RANKING_MANAGER, RankingDomain::collection());
        $this->skipNextRequestInSwagger();
        $this->post($this->_getEndpoint(), ['id' => $anotherRanking, 'title' => 'Taken'] + $this->_validCreateData());

        $this->assertResponseCode(409);
        $this->assertSame('Another ranking', RankingsTable::load()->get($anotherRanking)->title);
        $mayManageIt = (new Authorizer())->can(
            UsersFixture::USER_NON_ADMIN_ID,
            RankingDomain::of($anotherRanking),
            RankingsTable::AUTHORIZATION_OBJECT,
            Action::FULL
        );
        $this->assertFalse($mayManageIt);
    }
}
