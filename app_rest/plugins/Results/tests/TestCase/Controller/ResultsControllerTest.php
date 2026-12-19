<?php

declare(strict_types = 1);

namespace Results\Test\TestCase\Controller;

use App\Controller\ApiController;
use App\Test\Fixture\AssignmentsFixture;
use App\Test\Fixture\OauthAccessTokensFixture;
use App\Test\Fixture\UsersFixture;
use App\Test\TestCase\Controller\ApiCommonErrorsTest;
use Cake\Datasource\ResultSetInterface;
use Cake\I18n\FrozenTime;
use Rankings\Model\Table\RankingsTable;
use Rankings\Test\Fixture\RankingsFixture;
use Rankings\Test\TestCase\Controller\RankingManagersTrait;
use Results\Controller\ResultsController;
use Results\Lib\Consts\StatusCode;
use Results\Lib\Consts\UploadTypes;
use Results\Model\Entity\ClassEntity;
use Results\Model\Entity\Club;
use Results\Model\Entity\Control;
use Results\Model\Entity\ControlType;
use Results\Model\Entity\Event;
use Results\Model\Entity\ResultType;
use Results\Model\Entity\Runner;
use Results\Model\Entity\RunnerResult;
use Results\Model\Entity\Split;
use Results\Model\Entity\Stage;
use Results\Model\Entity\UploadLog;
use Results\Model\Entity\Team;
use Results\Model\Entity\TeamResult;
use Results\Model\Table\RunnersTable;
use Results\Model\Table\SplitsTable;
use Results\Model\Table\UploadLogsTable;
use Results\Test\Fixture\ClassesFixture;
use Results\Test\Fixture\ClubsFixture;
use Results\Test\Fixture\ControlsFixture;
use Results\Test\Fixture\ControlTypesFixture;
use Results\Test\Fixture\EventsFixture;
use Results\Test\Fixture\RunnerResultsFixture;
use Results\Test\Fixture\RunnersFixture;
use Results\Test\Fixture\SplitsFixture;
use Results\Test\Fixture\StagesFixture;
use Results\Test\Fixture\StageTypesFixture;
use Results\Test\Fixture\TeamResultsFixture;
use Results\Test\Fixture\UploadLogsFixture;
use Results\Test\Fixture\TeamsFixture;

class ResultsControllerTest extends ApiCommonErrorsTest
{
    use RankingManagersTrait;

    private const DUPLICATED_RUNNER = 'e1f2a3b4-0000-4000-8000-00000000d0d1';
    private const DUPLICATED_RUNNER_TWIN = 'e1f2a3b4-0000-4000-8000-00000000d0d2';
    private const DUPLICATED_BIB = 7777;

    protected array $fixtures = [
        EventsFixture::LOAD,
        ClubsFixture::LOAD,
        ClassesFixture::LOAD,
        RunnersFixture::LOAD,
        RunnerResultsFixture::LOAD,
        SplitsFixture::LOAD,
        ControlsFixture::LOAD,
        ControlTypesFixture::LOAD,
        TeamsFixture::LOAD,
        TeamResultsFixture::LOAD,
        UploadLogsFixture::LOAD,
        StagesFixture::LOAD,
        StageTypesFixture::LOAD,
        UsersFixture::LOAD,
        AssignmentsFixture::LOAD,
        OauthAccessTokensFixture::LOAD,
        RankingsFixture::LOAD,
    ];

    protected function _getEndpoint(): string
    {
        return ApiController::ROUTE_PREFIX . '/events/' . Event::FIRST_EVENT . '/stages/'
            . Stage::FIRST_STAGE . '/results/';
    }

    public function testGetList()
    {
        $splits = $this->_getAllSplits()->count();
        $this->get($this->_getEndpoint());

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals(2, count($bodyDecoded['data']));
        $this->assertEquals($this->_getFirstTeam(), $bodyDecoded['data'][0]);
        $this->assertEquals($this->_getSecondRunner(), $bodyDecoded['data'][1]);

        $this->assertEquals($splits - 1, $this->_getAllSplits()->count());
    }

    private function _getAllSplits(): ResultSetInterface
    {
        return SplitsTable::load()->find()->all();
    }

    public function testGetList_anonymousCannotRemoveADuplicatedRunnerFromTheRanking()
    {
        $this->skipNextRequestInSwagger();
        $this->_addTwoRunnersWithTheSameBibInClassFE();
        $this->_request['headers'] = ['Accept' => 'application/json'];
        $this->get($this->_removeFromRankingUrl(self::DUPLICATED_RUNNER));

        $this->assertNotEquals(200, $this->_response->getStatusCode(), $this->_getBodyAsString());
        $runner = RunnersTable::load()->get(self::DUPLICATED_RUNNER);
        $this->assertEquals(self::DUPLICATED_BIB, $runner->bib_number);
        $this->assertFalse((bool)$runner->is_nc);
    }

    public function testGetList_managerRemovesADuplicatedRunnerFromTheRanking()
    {
        $this->skipNextRequestInSwagger();
        $this->_showTheRankingInTheEndpointStage();
        $this->_addTwoRunnersWithTheSameBibInClassFE();
        $this->get($this->_removeFromRankingUrl(self::DUPLICATED_RUNNER));

        $this->assertJsonResponseOK();
        $runner = RunnersTable::load()->get(self::DUPLICATED_RUNNER);
        $this->assertEquals(-self::DUPLICATED_BIB, $runner->bib_number);
        $this->assertTrue((bool)$runner->is_nc);
    }

    public function testGetList_managerOfAnotherRankingCannotRemoveARunner()
    {
        $this->_showTheRankingInTheEndpointStage();
        $this->_addTwoRunnersWithTheSameBibInClassFE();
        $this->_signInAsManagerOfRanking($this->_insertAnotherRanking());

        $this->skipNextRequestInSwagger();
        $this->get($this->_removeFromRankingUrl(self::DUPLICATED_RUNNER));

        $this->assertResponseCode(403);
        $runner = RunnersTable::load()->get(self::DUPLICATED_RUNNER);
        $this->assertEquals(self::DUPLICATED_BIB, $runner->bib_number);
        $this->assertFalse((bool)$runner->is_nc);
    }

    public function testGetList_nonAdminManagerOfTheShownRankingRemovesARunner()
    {
        $this->_showTheRankingInTheEndpointStage();
        $this->_addTwoRunnersWithTheSameBibInClassFE();
        $this->_signInAsManagerOfRanking(RankingsTable::FIRST_RANKING);

        $this->skipNextRequestInSwagger();
        $this->get($this->_removeFromRankingUrl(self::DUPLICATED_RUNNER));

        $this->assertJsonResponseOK();
        $runner = RunnersTable::load()->get(self::DUPLICATED_RUNNER);
        $this->assertEquals(-self::DUPLICATED_BIB, $runner->bib_number);
        $this->assertTrue((bool)$runner->is_nc);
    }

    private function _showTheRankingInTheEndpointStage(): void
    {
        RankingsTable::load()->updateAll(
            ['event_id' => Event::FIRST_EVENT, 'stage_id' => Stage::FIRST_STAGE],
            ['id' => RankingsTable::FIRST_RANKING]
        );
    }

    private function _removeFromRankingUrl(string $runnerId): string
    {
        return $this->_getEndpoint() . '?class_id=' . ClassEntity::FE
            . '&output=DuplicatedRunners&remove_from_ranking_runner_id=' . $runnerId;
    }

    private function _addTwoRunnersWithTheSameBibInClassFE(): void
    {
        $fixtureRunner = RunnersTable::load()->find()
            ->where(['id' => Runner::FIRST_RUNNER])
            ->disableHydration()
            ->firstOrFail();
        foreach ([self::DUPLICATED_RUNNER, self::DUPLICATED_RUNNER_TWIN] as $id) {
            $record = $fixtureRunner;
            $record['id'] = $id;
            $record['class_id'] = ClassEntity::FE;
            $record['bib_number'] = self::DUPLICATED_BIB;
            RunnersTable::load()->insertQuery()
                ->insert(array_keys($record))
                ->values($record)
                ->execute();
        }
    }

    public function testGetList_filteredByExistingClass()
    {
        $this->get($this->_getEndpoint() . '?class_id='.ClassEntity::ME);

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals(2, count($bodyDecoded['data']));
        $this->assertEquals($this->_getFirstTeam(), $bodyDecoded['data'][0]);
        $this->assertEquals($this->_getSecondRunner(), $bodyDecoded['data'][1]);
    }

    public function testGetList_filteredByNotExistingClass()
    {
        $this->skipNextRequestInSwagger();
        $this->get($this->_getEndpoint() . '?class_id=NOT_EXISTING_CLASS');

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals([], $bodyDecoded['data']);
    }

    public function testGetList_rejectsTheAgeGroupClubsOutputThatNeedsResultsGroupedByClass()
    {
        $this->skipNextRequestInSwagger();
        $this->get($this->_getEndpoint() . '?output=' . ResultsController::OUTPUT_AGE_GROUP_CLUBS);

        $this->assertException('DetailedException', 400, 'Output AgeGroupClubs is only available in resultsByClass');
    }

    public function testGetList_filteredByExistingClubAndStation()
    {
        $this->get($this->_getEndpoint() . '?club_id='.ClubsFixture::CLUB_1 . '&station=31&output=json');

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals(2, count($bodyDecoded['data']));
        $this->assertEquals($this->_getFirstTeam(), $bodyDecoded['data'][0]);
        $this->assertEquals($this->_getSecondRunner(), $bodyDecoded['data'][1]);
    }

    public function testGetList_filteredByStation()
    {
        $this->skipNextRequestInSwagger();
        $this->get($this->_getEndpoint() . '?&station=3145');

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals(2, count($bodyDecoded['data']));
        $expectedTeam = $this->_getFirstTeam();
        $expectedTeam['stage']['splits'] = [];
        $this->assertEquals($expectedTeam, $bodyDecoded['data'][0]);
        $expected = $this->_getSecondRunner();
        $expected['stage']['splits'] = [];
        $this->assertEquals($expected, $bodyDecoded['data'][1]);
    }

    public function testGetList_filteredByName()
    {
        $this->get($this->_getEndpoint() . '?text=Runner');

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals(1, count($bodyDecoded['data']));
        $this->assertEquals($this->_getSecondRunner(), $bodyDecoded['data'][0]);
    }

    public function testGetList_filteredByNotExistingClub()
    {
        $this->skipNextRequestInSwagger();
        $this->get($this->_getEndpoint() . '?club_id=NOT_EXISTING_CLUB');

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals([], $bodyDecoded['data']);
    }

    private function _getFirstTeam(): array
    {
        $now = new FrozenTime();
        $year = $now->format('Y');
        $stage = [
            '_c' => TeamResult::C_NAME,
            'id' => TeamResultsFixture::TEAM_RESULT_1,
            'result_type_id' => ResultType::STAGE,
            'start_time' => '2024-01-03T10:10:00.000+00:00',
            'finish_time' => '2024-01-03T10:15:10.000+00:00',
            'time_seconds' => 310,
            'position' => 1,
            'status_code' => null,
            'is_nc' => false,
            'contributory' => null,
            'time_behind' => 0,
            'points_final' => null,
            'time_neutralization' => null,
            'time_adjusted' => null,
            'time_penalty' => null,
            'time_bonus' => null,
            'points_adjusted' => null,
            'points_penalty' => null,
            'points_bonus' => null,
            'leg_number' => 0,
            'note' => null,
            'upload_type' => null,
            //'leg_number' => null,
            'created' => '2024-01-03T10:15:05.000+00:00',
            'splits' => [
                [
                    '_c' => Split::class,
                    'id' => SplitsFixture::SPLIT_2,
                    'points' => null,
                    'reading_time' => '2024-01-03T11:00:20.321+00:00',
                    'order_number' => null,
                    'is_intermediate' => false,
                    //'position' => 0,
                    //'time_behind' => 0,
                    'created' => '2024-01-03T10:00:10.000+00:00',
                    'control' => [
                        '_c' => Control::class,
                        'id' => ControlsFixture::CONTROL_31,
                        'station' => '31',
                        'control_type' => [
                            '_c' => ControlType::class,
                            'id' => ControlType::NORMAL,
                            'description' => 'Normal Control',
                        ]
                    ]
                ]
            ],
        ];
        return [
            '_c' => Team::C_NAME,
            'id' => Team::FIRST_TEAM,
            'full_name' => 'First Team',
            'legs' => null,
            'bib_number' => '301',
            'is_nc' => false,
            'eligibility' => '',
            'club' => [
                '_c' => Club::class,
                'id' => ClubsFixture::CLUB_1,
                'short_name' => 'Club A',
            ],
            'class' => [
                '_c' => ClassEntity::class,
                'id' => ClassEntity::ME,
                'short_name' => 'ME',
                'long_name' => 'M Elite',
            ],
            'runners' => [
                [
                    '_c' => Runner::C_NAME,
                    'id' => '3c3b3cb5-1b86-491f-a6ef-f7d12e3d41b7',
                    'bib_number' => '4445',
                    'is_nc' => false,
                    'eligibility' => '',
                    'sicard' => '2009944',
                    'sex' => null,
                    'leg_number' => null,
                    'created' => $year . '-01-03T10:00:05.000+00:00',
                    'class' => null,
                    'club' => [
                        '_c' => Club::class,
                        'id' => ClubsFixture::CLUB_1,
                        'short_name' => 'Club A',
                    ],
                    'full_name' => 'Second Raider',
                    'stage' => [
                        '_c' => 'Result',
                        'result_type_id' => '',
                        'upload_type' => UploadTypes::ENTRY_LIST,
                        'status_code' => StatusCode::OK,
                        'time_seconds' => 0,
                        'position' => 0,
                        'is_nc' => false,
                        'time_behind' => 0,
                        'splits' => [],
                    ],
                    'overalls' => null,
                ]
            ],
            'overalls' => null,
            'stage' => $stage,
            'created' => '2024-01-03T10:00:06.000+00:00',
        ];
    }

    private function _getSecondRunner(): array
    {
        $overall = [
            '_c' => RunnerResult::C_NAME,
            'id' => RunnerResult::FIRST_RES,
            'result_type_id' => ResultType::STAGE,
            'start_time' => '2024-01-02T10:00:00.000+00:00',
            'finish_time' => '2024-01-02T10:05:10.123+00:00',
            'upload_type' => null,
            'time_seconds' => 310,
            'position' => 1,
            'status_code' => null,
            'is_nc' => false,
            'contributory' => null,
            'time_behind' => 0,
            'points_final' => null,
            'time_neutralization' => null,
            'time_adjusted' => null,
            'time_penalty' => null,
            'time_bonus' => null,
            'points_behind' => null,
            'points_adjusted' => null,
            'points_penalty' => null,
            'points_bonus' => null,
            'note' => null,
            'leg_number' => null,
            'created' => '2024-01-02T10:05:05.000+00:00',
            'splits' => [
                [
                    '_c' => Split::class,
                    'id' => SplitsFixture::SPLIT_1,
                    'points' => null,
                    'reading_time' => '2024-01-02T10:00:10.321+00:00',
                    'order_number' => null,
                    'is_intermediate' => false,
                    //'position' => 0,
                    //'time_behind' => 0,
                    'created' => '2024-01-02T10:00:10.000+00:00',
                    'control' => [
                        '_c' => Control::class,
                        'id' => ControlsFixture::CONTROL_31,
                        'station' => '31',
                        'control_type' => [
                            '_c' => ControlType::class,
                            'id' => ControlType::NORMAL,
                            'description' => 'Normal Control',
                        ]
                    ]
                ]
            ],
        ];
        $year = date('Y');
        return [
            '_c' => Runner::C_NAME,
            'id' => Runner::FIRST_RUNNER,
            'full_name' => 'First Runner',
            'sicard' => '2009933',
            'bib_number' => '4444',
            'is_nc' => false,
            'eligibility' => '',
            'sex' => 'M',
            'leg_number' => null,
            'club' => [
                '_c' => Club::class,
                'id' => ClubsFixture::CLUB_1,
                'short_name' => 'Club A',
            ],
            'class' => [
                '_c' => ClassEntity::class,
                'id' => ClassEntity::ME,
                'short_name' => 'ME',
                'long_name' => 'M Elite',
            ],
            'overalls' => null,
            'stage' => $overall,
            'created' => $year . '-01-02T10:00:05.000+00:00',
        ];
    }

    private function _addLogInFirstStage(int $state, string $created): void
    {
        $log = UploadLogsTable::load()->newEmptyEntity();
        $log->id = \Cake\Utility\Text::uuid();
        $log->event_id = Event::FIRST_EVENT;
        $log->stage_id = Stage::FIRST_STAGE;
        $log->state = $state;
        $log->created = new \Cake\I18n\FrozenTime($created);
        UploadLogsTable::load()->saveOrFail($log);
    }

    public function testGetListSaysHowFreshTheResultsAre()
    {
        $this->skipNextRequestInSwagger();
        $this->get($this->_getEndpoint());

        $bodyDecoded = $this->assertJsonResponseOK();
        // the freshness travels with the rows it describes, so a viewer cannot be shown a time these
        // results do not have, which two separate requests cannot guarantee
        $onlyTheStartList = ['start_list' => '2024-01-02T10:00:05.000+00:00'] + UploadLogsFixture::NO_LAST_DATES;
        $this->assertEquals($onlyTheStartList, $bodyDecoded['last_dates']);
    }

    public function testLastDatesKeepOnlyTheNewestOfEachState()
    {
        $this->_addLogInFirstStage(UploadLog::STATE_START, '2024-01-02 11:00:00');
        $this->_addLogInFirstStage(2, '2024-01-02 12:00:00');
        $this->_addLogInFirstStage(2, '2024-01-02 13:00:00');

        $this->skipNextRequestInSwagger();
        $this->get($this->_getEndpoint());

        $this->assertEquals([
            'start_list' => '2024-01-02T11:00:00.000+00:00',
            'results' => '2024-01-02T13:00:00.000+00:00',
        ] + UploadLogsFixture::NO_LAST_DATES, $this->assertJsonResponseOK()['last_dates']);
    }

    public function testLastDatesSayWhenEachStateLastHappened()
    {
        $this->_addLogInFirstStage(2, '2024-01-02 12:00:00');
        $this->_addLogInFirstStage(UploadLog::STATE_ENDED, '2024-01-02 13:00:00');

        $this->skipNextRequestInSwagger();
        $this->get($this->_getEndpoint());

        $this->assertEquals([
            'start_list' => '2024-01-02T10:00:05.000+00:00',
            'results' => '2024-01-02T12:00:00.000+00:00',
            'final' => '2024-01-02T13:00:00.000+00:00',
        ] + UploadLogsFixture::NO_LAST_DATES, $this->assertJsonResponseOK()['last_dates']);
    }

    public function testASoftDeletedLogIsNotReported()
    {
        // clearing a stage soft deletes its logs, and a cleared stage must stop claiming it has results
        UploadLogsTable::load()->updateAll(
            ['deleted' => new \Cake\I18n\FrozenTime()],
            ['id' => UploadLogsFixture::FIRST]);

        $this->skipNextRequestInSwagger();
        $this->get($this->_getEndpoint());

        $this->assertEquals(UploadLogsFixture::NO_LAST_DATES, $this->assertJsonResponseOK()['last_dates']);
    }

    public function testADeletedNewerLogDoesNotHideTheSurvivingOne()
    {
        $this->_addLogInFirstStage(UploadLog::STATE_START, '2024-01-02 12:00:00');
        UploadLogsTable::load()->updateAll(
            ['deleted' => new \Cake\I18n\FrozenTime()],
            ['created >' => new \Cake\I18n\FrozenTime('2024-01-02 11:00:00')]);

        $this->skipNextRequestInSwagger();
        $this->get($this->_getEndpoint());

        $onlyTheStartList = ['start_list' => '2024-01-02T10:00:05.000+00:00'] + UploadLogsFixture::NO_LAST_DATES;
        $this->assertEquals($onlyTheStartList, $this->assertJsonResponseOK()['last_dates']);
    }

    public function testACsvDownloadIsNotWrappedInAnEnvelope()
    {
        $this->skipNextRequestInSwagger();
        $this->get($this->_getEndpoint() . '?output=ReadablePointsCsv');

        $body = $this->_getBodyAsString();
        $this->assertStringNotContainsString('last_dates', $body);
        $this->assertStringNotContainsString('"data"', $body);
    }
}
