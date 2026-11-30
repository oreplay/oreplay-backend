<?php

declare(strict_types = 1);

namespace Results\Test\TestCase\Controller;

use App\Controller\ApiController;
use App\Test\Fixture\OauthAccessTokensFixture;
use App\Test\Fixture\UsersFixture;
use App\Test\TestCase\Controller\ApiCommonErrorsTest;
use Cake\Cache\Cache;
use Results\Lib\Consts\StatusCode;
use Results\Lib\UploadMetrics;
use Results\Model\Entity\ClassEntity;
use Results\Model\Entity\Event;
use Results\Model\Entity\ResultType;
use Results\Model\Entity\Runner;
use Results\Model\Table\ClassesTable;
use Results\Model\Table\RunnerResultsTable;
use Results\Model\Table\RunnersTable;
use Results\Model\Table\SplitsTable;
use Results\Model\Table\TeamsTable;
use Results\Test\Fixture\ClassesFixture;
use Results\Test\Fixture\ClubsFixture;
use Results\Test\Fixture\ControlsFixture;
use Results\Test\Fixture\ControlTypesFixture;
use Results\Test\Fixture\CoursesFixture;
use Results\Test\Fixture\EventsFixture;
use Results\Test\Fixture\RawUploadsFixture;
use Results\Test\Fixture\ResultTypesFixture;
use Results\Test\Fixture\RunnerResultsFixture;
use Results\Test\Fixture\RunnersFixture;
use Results\Test\Fixture\SplitsFixture;
use Results\Test\Fixture\StagesFixture;
use Results\Test\Fixture\StageTypesFixture;
use Results\Test\Fixture\TeamResultsFixture;
use Results\Test\Fixture\TeamsFixture;
use Results\Test\Fixture\TokensFixture;
use Results\Test\Fixture\UsersEventsFixture;

class UploadsV2RelayLegChangesTest extends ApiCommonErrorsTest
{
    use UploadResponseTrait;

    private const string TEAM_BIB = '1001';
    private const string OTHER_TEAM_BIB = '1002';
    private const string ANA = 'ana';
    private const string BEA = 'bea';
    private const string CRIS = 'cris';
    private const string NOBODY = 'nobody';
    private const string START_TIME = '2001-01-01T10:00:00.000+01:00';
    private const int LEG_TIME_SECONDS = 1800;
    private const int LEG_OF_A_TEAM_THAT_RUNS_TOGETHER = 1;
    private const int OTHER_LEG_TIME_SECONDS = 1900;
    private const array WITH_OTHER_TIMES = ['leg_time_seconds' => self::OTHER_LEG_TIME_SECONDS];
    private const array WITHOUT_PERSON_IDS = ['without_db_id' => true];
    private const array PEOPLE = [
        self::ANA => ['first_name' => 'Ana', 'last_name' => 'Prado', 'sicard' => '8100001', 'db_id' => '6201'],
        self::BEA => ['first_name' => 'Bea', 'last_name' => 'Pardo', 'sicard' => '8100002', 'db_id' => '6202'],
        self::CRIS => ['first_name' => 'Cris', 'last_name' => 'Torres', 'sicard' => '8100003', 'db_id' => '6203'],
        self::NOBODY => ['first_name' => '', 'last_name' => 'N.N.', 'sicard' => ''],
    ];

    protected array $fixtures = [
        EventsFixture::LOAD,
        StagesFixture::LOAD,
        ClubsFixture::LOAD,
        ClassesFixture::LOAD,
        RunnersFixture::LOAD,
        ResultTypesFixture::LOAD,
        RunnerResultsFixture::LOAD,
        SplitsFixture::LOAD,
        ControlsFixture::LOAD,
        ControlTypesFixture::LOAD,
        TokensFixture::LOAD,
        StageTypesFixture::LOAD,
        CoursesFixture::LOAD,
        TeamsFixture::LOAD,
        TeamResultsFixture::LOAD,
        OauthAccessTokensFixture::LOAD,
        UsersFixture::LOAD,
        UsersEventsFixture::LOAD,
        RawUploadsFixture::LOAD,
    ];

    protected function _getEndpoint(): string
    {
        $this->skipNextRequestInSwagger();
        return ApiController::ROUTE_PREFIX . '/events/' . Event::FIRST_EVENT . '/uploads/v2/';
    }

    public function setUp(): void
    {
        $this->flushMemcached();
        parent::setUp();
        Cache::clear();
        ClassesTable::load()->updateAll(['stage_id' => StagesFixture::STAGE_FEDO_2], ['id' => ClassEntity::ME]);
    }

    public function testAddNew_shouldUpdateTheSameRunnersWhenTheTeamComesAgainUnchanged()
    {
        $this->_upload([1 => self::ANA, 2 => self::BEA]);
        $runners = $this->_runnerOfEachLeg();

        $this->_upload([1 => self::ANA, 2 => self::BEA], self::WITH_OTHER_TIMES);

        $this->assertSame($runners, $this->_runnerOfEachLeg());
        $this->assertSame([1 => self::ANA, 2 => self::BEA], $this->_personOfEachLeg());
        $this->assertSame([self::OTHER_LEG_TIME_SECONDS], $this->_resultTimesOf($runners[1]));
    }

    public function testAddNew_shouldKeepOneRunnerPerLegWhenAPersonRunsTwoLegs()
    {
        $team = [1 => self::ANA, 2 => self::BEA, 3 => self::ANA, 4 => self::BEA];
        $this->_upload($team, self::WITHOUT_PERSON_IDS);
        $runners = $this->_runnerOfEachLeg();

        $this->_upload($team, self::WITHOUT_PERSON_IDS + self::WITH_OTHER_TIMES);

        $this->assertCount(4, array_unique($runners));
        $this->assertSame($runners, $this->_runnerOfEachLeg());
        $this->assertSame($team, $this->_personOfEachLeg());
    }

    public function testAddNew_shouldMoveBothRunnersWithTheirRadioPunchesWhenTheySwapLegs()
    {
        $this->_upload([1 => self::ANA, 2 => self::BEA]);
        [1 => $ana, 2 => $bea] = $this->_runnerOfEachLeg();
        $this->_radioPunchOf($ana, '31');
        $this->_radioPunchOf($bea, '32');

        $this->_upload([1 => self::BEA, 2 => self::ANA]);

        $this->assertSame([1 => $bea, 2 => $ana], $this->_runnerOfEachLeg());
        $this->assertSame([1 => self::BEA, 2 => self::ANA], $this->_personOfEachLeg());
        $this->assertSame(['31'], $this->_radioStationsOf($ana));
        $this->assertSame(['32'], $this->_radioStationsOf($bea));
    }

    public function testAddNew_shouldLeaveOneResultOnTheNewLegWhenARunnerChangesLeg()
    {
        $this->_upload([1 => self::ANA, 2 => self::BEA]);
        [1 => $ana] = $this->_runnerOfEachLeg();

        $this->_upload([1 => self::BEA, 2 => self::ANA], self::WITH_OTHER_TIMES);

        $this->assertSame([2], $this->_resultLegsOf($ana));
        $this->assertSame([self::OTHER_LEG_TIME_SECONDS], $this->_resultTimesOf($ana));
    }

    public function testAddNew_shouldGiveTheRunnerTheCardOfTheNewLegWhenTheCardsStayWithTheLegs()
    {
        $cards = [1 => self::PEOPLE[self::ANA]['sicard'], 2 => self::PEOPLE[self::BEA]['sicard']];
        $this->_upload([1 => self::ANA, 2 => self::BEA]);

        $this->_upload([1 => self::BEA, 2 => self::ANA], ['card_of_each_leg' => $cards]);

        $this->assertSame([1 => self::BEA, 2 => self::ANA], $this->_personOfEachLeg());
        $this->assertSame($cards, $this->_cardOfEachLeg());
    }

    public function testAddNew_shouldMoveEveryRunnerWithTheirRadioPunchesWhenTwoPeopleSwapTheirTwoLegsEach()
    {
        $this->_upload([1 => self::ANA, 2 => self::BEA, 3 => self::ANA, 4 => self::BEA], self::WITHOUT_PERSON_IDS);
        [1 => $anaFirst, 2 => $beaFirst, 3 => $anaSecond, 4 => $beaSecond] = $this->_runnerOfEachLeg();
        $this->_radioPunchOf($anaFirst, '31');
        $this->_radioPunchOf($anaSecond, '33');

        $this->_upload([1 => self::BEA, 2 => self::ANA, 3 => self::BEA, 4 => self::ANA], self::WITHOUT_PERSON_IDS);

        $this->assertSame(
            [1 => $beaFirst, 2 => $anaFirst, 3 => $beaSecond, 4 => $anaSecond],
            $this->_runnerOfEachLeg()
        );
        $this->assertSame(
            [1 => self::BEA, 2 => self::ANA, 3 => self::BEA, 4 => self::ANA],
            $this->_personOfEachLeg()
        );
        $this->assertSame(['31'], $this->_radioStationsOf($anaFirst));
        $this->assertSame(['33'], $this->_radioStationsOf($anaSecond));
    }

    public function testAddNew_shouldReplaceTheRunnerAndDropTheirRadioPunchesWhenSomeoneElseTakesTheirLeg()
    {
        $this->_upload([1 => self::ANA, 2 => self::BEA]);
        [1 => $ana, 2 => $bea] = $this->_runnerOfEachLeg();
        $this->_radioPunchOf($ana, '31');

        $json = $this->_upload([1 => self::CRIS, 2 => self::BEA]);

        [1 => $cris, 2 => $runnerOfLeg2] = $this->_runnerOfEachLeg();
        $this->assertSame([1 => self::CRIS, 2 => self::BEA], $this->_personOfEachLeg());
        $this->assertNotSame($ana, $cris);
        $this->assertSame($bea, $runnerOfLeg2);
        $this->assertSame([], $this->_radioStationsOf($cris));
        $this->assertSame([], $this->_radioStationsOf($ana));
        $this->assertSame([], $this->_resultLegsOf($ana));
        $this->assertContains(
            UploadMetrics::CODE_TEAM_MEMBER_REPLACED,
            array_column($json['meta']['messages'], 'code')
        );
    }

    public function testAddNew_shouldReplaceTheVacantRunnerWhenAPersonTakesTheVacantLeg()
    {
        $this->_upload([1 => self::ANA, 2 => self::NOBODY]);
        [1 => $ana] = $this->_runnerOfEachLeg();

        $this->_upload([1 => self::ANA, 2 => self::BEA]);

        $this->assertSame([1 => self::ANA, 2 => self::BEA], $this->_personOfEachLeg());
        $this->assertSame($ana, $this->_runnerOfEachLeg()[1]);
    }

    public function testAddNew_shouldKeepTheOtherRunnersWhenTheUploadCarriesOnlyOneLegOfTheTeam()
    {
        $this->_upload([1 => self::ANA, 2 => self::BEA, 3 => self::CRIS]);
        $runners = $this->_runnerOfEachLeg();

        $this->_upload([2 => self::BEA]);

        $this->assertSame($runners, $this->_runnerOfEachLeg());
    }

    public function testAddNew_shouldKeepBothRunnersOfAPersonWhenTheLegsOfTheTeamArriveOneAtATime()
    {
        $this->_upload([1 => self::ANA]);
        $this->_upload([2 => self::BEA]);
        $this->_upload([3 => self::ANA]);
        $runners = $this->_runnerOfEachLeg();

        $this->_upload([1 => self::ANA]);
        $this->_upload([3 => self::ANA]);

        $this->assertSame($runners, $this->_runnerOfEachLeg());
        $this->assertSame([1 => self::ANA, 2 => self::BEA, 3 => self::ANA], $this->_personOfEachLeg());
    }

    public function testAddNew_shouldLeaveATeamAsItIsWhenTheUploadDoesNotCarryIt()
    {
        $this->_uploadTeams([
            self::TEAM_BIB => [1 => self::ANA, 2 => self::BEA],
            self::OTHER_TEAM_BIB => [1 => self::CRIS, 2 => self::NOBODY],
        ]);
        $runnersOfTheOtherTeam = $this->_runnerOfEachLeg(self::OTHER_TEAM_BIB);

        $this->_uploadTeams([self::TEAM_BIB => [1 => self::BEA, 2 => self::ANA]]);

        $this->assertSame($runnersOfTheOtherTeam, $this->_runnerOfEachLeg(self::OTHER_TEAM_BIB));
    }

    public function testAddNew_shouldKeepEveryMemberWhenATeamThatRunsTogetherComesAgain()
    {
        $this->_uploadTogether([self::ANA, self::BEA, self::CRIS]);
        $runners = $this->_runnerOfEachPerson();

        $this->_uploadTogether([self::ANA, self::BEA, self::CRIS]);

        $this->assertSame([self::ANA, self::BEA, self::CRIS], array_keys($runners));
        $this->assertSame($runners, $this->_runnerOfEachPerson());
    }

    public function testAddNew_shouldRemoveTheMemberWhenTheyLeaveATeamThatRunsTogether()
    {
        $this->_uploadTogether([self::ANA, self::BEA, self::CRIS]);
        [self::ANA => $ana, self::BEA => $bea] = $this->_runnerOfEachPerson();

        $this->_uploadTogether([self::ANA, self::BEA]);

        $this->assertSame([self::ANA => $ana, self::BEA => $bea], $this->_runnerOfEachPerson());
    }

    public function testAddNew_shouldKeepOneVacantRunnerPerTeamWhenTwoTeamsHaveAVacantLeg()
    {
        $teams = [
            self::TEAM_BIB => [1 => self::ANA, 2 => self::NOBODY],
            self::OTHER_TEAM_BIB => [1 => self::BEA, 2 => self::NOBODY],
        ];
        $this->_uploadTeams($teams);

        $this->_uploadTeams($teams);

        $this->assertSame($teams[self::TEAM_BIB], $this->_personOfEachLeg(self::TEAM_BIB));
        $this->assertSame($teams[self::OTHER_TEAM_BIB], $this->_personOfEachLeg(self::OTHER_TEAM_BIB));
        $this->assertNotSame(
            $this->_runnerOfEachLeg(self::TEAM_BIB)[2],
            $this->_runnerOfEachLeg(self::OTHER_TEAM_BIB)[2]
        );
    }

    public function testAddNew_shouldKeepEveryRunnerWhenTwoTeamsShareABibAndAreStoredAsOne()
    {
        $this->_post($this->_transferWithTwoTeamsSharingABib());
        $runners = $this->_runnersOfTheTeam();

        $this->_post($this->_transferWithTwoTeamsSharingABib());

        $this->assertCount(4, $runners);
        $this->assertSame($runners, $this->_runnersOfTheTeam());
    }

    private function _upload(array $personOfEachLeg, array $options = []): array
    {
        return $this->_uploadTeams([self::TEAM_BIB => $personOfEachLeg], $options);
    }

    private function _uploadTeams(array $personOfEachLegByTeamBib, array $options = []): array
    {
        $membersByTeamBib = array_map(fn(array $team) => self::_membersOnTheirLegs($team), $personOfEachLegByTeamBib);
        return $this->_post($this->_dataTransfer($membersByTeamBib, $options));
    }

    private function _uploadTogether(array $people): array
    {
        $members = array_map(fn(string $person) => [self::LEG_OF_A_TEAM_THAT_RUNS_TOGETHER, $person], $people);
        return $this->_post($this->_dataTransfer([self::TEAM_BIB => $members], self::WITHOUT_PERSON_IDS));
    }

    private function _post(array $dataTransfer): array
    {
        $this->loadAuthToken(TokensFixture::FIRST_TOKEN);
        $this->post($this->_getEndpoint(), ['oreplay_data_transfer' => $dataTransfer]);
        return $this->assertUploadOk();
    }

    private static function _membersOnTheirLegs(array $personOfEachLeg): array
    {
        $members = [];
        foreach ($personOfEachLeg as $legNumber => $person) {
            $members[] = [$legNumber, $person];
        }
        return $members;
    }

    private function _transferWithTwoTeamsSharingABib(): array
    {
        $transfer = $this->_dataTransfer([self::TEAM_BIB => [[1, self::ANA], [2, self::BEA]]], []);
        $transfer['event']['stages'][0]['classes'][0]['teams'][] = ['team_name' => 'Another team']
            + $this->_team(self::TEAM_BIB, [[1, self::CRIS], [2, self::NOBODY]], []);
        return $transfer;
    }

    private function _dataTransfer(array $membersByTeamBib, array $options): array
    {
        $teams = [];
        foreach ($membersByTeamBib as $teamBib => $members) {
            $teams[] = $this->_team((string)$teamBib, $members, $options);
        }
        return [
            'configuration' => [
                'source' => 'OSv12',
                'contents' => 'ResultList',
                'results_type' => 'Totals',
                'one_stage' => true,
            ],
            'event' => [
                'id' => Event::FIRST_EVENT,
                'description' => 'Relay leg changes',
                'stages' => [[
                    'id' => StagesFixture::STAGE_FEDO_2,
                    'description' => 'Relay',
                    'classes' => [[
                        'id' => '',
                        'uuid' => '',
                        'oe_key' => '1',
                        'short_name' => 'SENIOR FEM',
                        'long_name' => 'SENIOR FEM',
                        'teams' => $teams,
                    ]],
                ]],
            ],
        ];
    }

    private function _team(string $teamBib, array $members, array $options): array
    {
        $legTimeSeconds = $options['leg_time_seconds'] ?? self::LEG_TIME_SECONDS;
        $runners = [];
        $teamResults = [];
        foreach ($members as [$legNumber, $person]) {
            $runners[] = $this->_runner($legNumber, $person, $options);
            $teamResults[$legNumber] = $this->_result($legNumber, $legTimeSeconds * $legNumber);
        }
        return [
            'id' => '',
            'uuid' => '',
            'legs' => count($teamResults),
            'bib_number' => $teamBib,
            'team_name' => 'CMA-SENIOR FEM-' . $teamBib,
            'team_results' => array_values($teamResults),
            'runners' => $runners,
        ];
    }

    private function _runner(int $legNumber, string $person, array $options): array
    {
        $runner = self::PEOPLE[$person];
        $runner['sicard'] = $options['card_of_each_leg'][$legNumber] ?? $runner['sicard'];
        if ($options['without_db_id'] ?? false) {
            unset($runner['db_id']);
        }
        $legTimeSeconds = $options['leg_time_seconds'] ?? self::LEG_TIME_SECONDS;
        return $runner + [
            'id' => '',
            'uuid' => '',
            'runner_results' => [$this->_result($legNumber, $legTimeSeconds)],
        ];
    }

    private function _radioPunchOf(string $runnerId, string $station): void
    {
        $splits = SplitsTable::load();
        $punch = $splits->fillNewWithStage(
            ['is_intermediate' => true, 'station' => $station, 'reading_time' => self::START_TIME],
            Event::FIRST_EVENT,
            StagesFixture::STAGE_FEDO_2
        );
        $punch->runner_id = $runnerId;
        $punch->runner_result_id = $this->_resultsOf($runnerId)[0]->id;
        $punch->control_id = ControlsFixture::CONTROL_31;
        $splits->saveOrFail($punch);
    }

    private function _result(int $legNumber, int $timeSeconds): array
    {
        return [
            'id' => '',
            'start_time' => self::START_TIME,
            'time_seconds' => $timeSeconds,
            'status_code' => StatusCode::OK,
            'leg_number' => $legNumber,
            'result_type' => ['id' => ResultType::STAGE, 'description' => 'Stage'],
        ];
    }

    /**
     * @return Runner[]
     */
    private function _liveRunnersOfTheTeam(string $teamBib): array
    {
        $team = TeamsTable::load()->find()
            ->where(['stage_id' => StagesFixture::STAGE_FEDO_2, 'bib_number' => $teamBib])
            ->firstOrFail();
        return RunnersTable::load()->find()
            ->where(['team_id' => $team->id])
            ->orderByAsc('leg_number')
            ->orderByAsc('first_name')
            ->all()->toList();
    }

    /**
     * @return Runner[]
     */
    private function _liveRunnerOfEachLeg(string $teamBib): array
    {
        $runnerOfEachLeg = [];
        foreach ($this->_liveRunnersOfTheTeam($teamBib) as $runner) {
            $leg = $runner->leg_number;
            $this->assertArrayNotHasKey($leg, $runnerOfEachLeg, 'Two live runners on leg ' . $leg);
            $runnerOfEachLeg[$leg] = $runner;
        }
        return $runnerOfEachLeg;
    }

    private function _runnersOfTheTeam(): array
    {
        return array_column($this->_liveRunnersOfTheTeam(self::TEAM_BIB), 'id');
    }

    private function _runnerOfEachLeg(string $teamBib = self::TEAM_BIB): array
    {
        return array_map(fn(Runner $runner) => $runner->id, $this->_liveRunnerOfEachLeg($teamBib));
    }

    private function _personOfEachLeg(string $teamBib = self::TEAM_BIB): array
    {
        return array_map(fn(Runner $runner) => $this->_personThatIs($runner), $this->_liveRunnerOfEachLeg($teamBib));
    }

    private function _cardOfEachLeg(): array
    {
        return array_map(fn(Runner $runner) => $runner->sicard, $this->_liveRunnerOfEachLeg(self::TEAM_BIB));
    }

    private function _runnerOfEachPerson(): array
    {
        $runnerOfEachPerson = [];
        foreach ($this->_liveRunnersOfTheTeam(self::TEAM_BIB) as $runner) {
            $runnerOfEachPerson[$this->_personThatIs($runner)] = $runner->id;
        }
        return $runnerOfEachPerson;
    }

    private function _personThatIs(Runner $runner): string
    {
        foreach (self::PEOPLE as $person => $named) {
            if ($named['first_name'] === $runner->first_name && $named['last_name'] === $runner->last_name) {
                return $person;
            }
        }
        $this->fail('No person of these tests is called ' . $runner->first_name . ' ' . $runner->last_name);
    }

    private function _resultsOf(string $runnerId): array
    {
        return RunnerResultsTable::load()->find()
            ->where(['runner_id' => $runnerId])
            ->orderByAsc('leg_number')
            ->all()->toList();
    }

    private function _resultLegsOf(string $runnerId): array
    {
        return array_column($this->_resultsOf($runnerId), 'leg_number');
    }

    private function _resultTimesOf(string $runnerId): array
    {
        return array_column($this->_resultsOf($runnerId), 'time_seconds');
    }

    private function _radioStationsOf(string $runnerId): array
    {
        return SplitsTable::load()->find()
            ->where(['runner_id' => $runnerId])
            ->orderByAsc('station')
            ->all()
            ->extract('station')
            ->toList();
    }
}
