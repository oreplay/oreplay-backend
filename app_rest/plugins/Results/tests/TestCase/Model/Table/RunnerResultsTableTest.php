<?php

declare(strict_types = 1);

namespace Results\Test\TestCase\Model\Table;

use Cake\TestSuite\TestCase;
use Results\Model\Entity\Event;
use Results\Model\Entity\ResultType;
use Results\Model\Entity\Runner;
use Results\Model\Entity\RunnerResult;
use Results\Model\Entity\Split;
use Results\Model\Entity\Stage;
use Results\Model\Table\RunnerResultsTable;
use Results\Model\Table\SplitsTable;
use Results\Test\Fixture\EventsFixture;
use Results\Test\Fixture\ResultTypesFixture;
use Results\Test\Fixture\RunnerResultsFixture;
use Results\Test\Fixture\RunnersFixture;
use Results\Test\Fixture\SplitsFixture;
use Results\Test\Fixture\StagesFixture;
use Results\Test\Fixture\TeamResultsFixture;

class RunnerResultsTableTest extends TestCase
{
    protected array $fixtures = [
        RunnersFixture::LOAD,
        RunnerResultsFixture::LOAD,
        TeamResultsFixture::LOAD,
        SplitsFixture::LOAD,
        EventsFixture::LOAD,
        StagesFixture::LOAD,
        ResultTypesFixture::LOAD,
    ];
    private RunnerResultsTable $RunnerResults;

    public function setUp(): void
    {
        parent::setUp();
        $this->RunnerResults = RunnerResultsTable::load();
    }

    public function testFillNewWithStage()
    {
        $data = [
            'id' => '',
            'stage_order' => '1',
            'start_time' => '2014-07-06T13:09:01.523',
            'status_code' => '0',
            'leg_number' => '1',
            'result_type' => [
                'id' => 'e4ddfa9d-3347-47e4-9d32-c6c119aeac0e',
                'description' => 'Stage'
            ]
        ];
        $res = $this->RunnerResults->fillNewWithStage($data, Event::FIRST_EVENT, StagesFixture::STAGE_FEDO_2);
        $this->assertEquals($data['stage_order'], $res->stage_order);
        $this->assertEquals($data['leg_number'], $res->leg_number);
        $this->assertEquals($data['status_code'], $res->status_code);
        $this->assertEquals('2014-07-06T13:09:01+00:00', $res->start_time->toIso8601String());
        //$this->assertEquals('2014-07-06T13:09:01+00:00', $res->start_time->toIso8601String());
    }

    public function testHasFinishTimes(): void
    {
        $runners = $this->RunnerResults->hasFinishTimes(Event::FIRST_EVENT, Stage::FIRST_STAGE);
        $this->assertTrue($runners);

        $runners = $this->RunnerResults->hasFinishTimes(Event::FIRST_EVENT, StagesFixture::STAGE_FEDO_2);
        $this->assertFalse($runners);
    }

    public function testFindWithSplits()
    {
        $splitId = '3t3b5adc-23b9-4790-a116-c83Af4760ad9';
        $split = new Split([
            'id' => $splitId,
            'event_id' => Event::FIRST_EVENT,
            'stage_id' => Stage::FIRST_STAGE,
            'stage_order' => 1,
            'sicard' => null,
            'station' => 81,
            'order_number' => 1,
            'reading_time' => '2024-01-02 10:00:12',
            'runner_result_id' => RunnerResult::FIRST_RES,
            'runner_id' => Runner::FIRST_RUNNER,
            'created' => '2024-05-02 10:00:10',
            'modified' => '2024-05-02 10:00:10',
        ]);
        $this->RunnerResults->Splits->save($split);
        $this->RunnerResults->Splits->updateAll(['order_number' => 2], ['id' => SplitsFixture::SPLIT_1]);
        /** @var RunnerResult $res */
        $res = $this->RunnerResults->find()
            ->where(['id' => RunnerResult::FIRST_RES])
            ->contain(SplitsTable::name())
            ->firstOrFail();
        $array = json_decode(json_encode($res), true);
        $expected = [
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
            'time_neutralization' => null,
            'time_adjusted' => null,
            'time_penalty' => null,
            'time_bonus' => null,
            'points_final' => null,
            'points_behind' => null,
            'points_adjusted' => null,
            'points_penalty' => null,
            'points_bonus' => null,
            'note' => null,
            'leg_number' => null,
            'created' => '2024-01-02T10:05:05.000+00:00',
            'splits' => [
                [
                    'id' => SplitsFixture::SPLIT_1,
                    'reading_time' => '2024-01-02T10:00:10.321+00:00',
                    'points' => null,
                    'is_intermediate' => false,
                    'order_number' => 2,
                    'created' => '2024-01-02T10:00:10.000+00:00',
                ],
                [
                    'id' => SplitsFixture::SPLIT_1_RADIO,
                    'reading_time' => '2024-01-02T10:00:10.321+00:00',
                    'points' => null,
                    'is_intermediate' => true,
                    'order_number' => null,
                    'created' => '2024-01-02T09:00:09.000+00:00',
                ],
                [
                    'id' => $splitId,
                    'reading_time' => '2024-01-02T10:00:12.000+00:00',
                    'points' => null,
                    'is_intermediate' => false,
                    'order_number' => 1,
                    'created' => '2024-05-02T10:00:10.000+00:00',
                ],
            ],
        ];
        $this->assertEquals($expected, $array);
    }

    public function testFindWithSplits_andMP()
    {
        $splitId = '3t3b5adc-23b9-4790-a116-c83Af4760ad9';
        $split = new Split([
            'id' => $splitId,
            'event_id' => Event::FIRST_EVENT,
            'stage_id' => Stage::FIRST_STAGE,
            'stage_order' => 1,
            'sicard' => null,
            'station' => 81,
            'order_number' => 1,
            'reading_time' => null, // MP
            'runner_result_id' => RunnerResult::FIRST_RES,
            'runner_id' => Runner::FIRST_RUNNER,
            'created' => '2024-05-02 10:00:10',
            'modified' => '2024-05-02 10:00:10',
        ]);
        $this->RunnerResults->Splits->save($split);
        $this->RunnerResults->Splits->updateAll(['order_number' => 2], ['id' => SplitsFixture::SPLIT_1]);
        /** @var RunnerResult $res */
        $res = $this->RunnerResults->find()
            ->where(['id' => RunnerResult::FIRST_RES])
            ->contain(SplitsTable::name())
            ->firstOrFail();
        $array = json_decode(json_encode($res), true);
        $expected = [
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
            'time_neutralization' => null,
            'time_adjusted' => null,
            'time_penalty' => null,
            'time_bonus' => null,
            'points_final' => null,
            'points_behind' => null,
            'points_adjusted' => null,
            'points_penalty' => null,
            'points_bonus' => null,
            'note' => null,
            'leg_number' => null,
            'created' => '2024-01-02T10:05:05.000+00:00',
            'splits' => [
                [
                    'id' => $splitId,
                    'reading_time' => null, // MP
                    'points' => null,
                    'is_intermediate' => false,
                    'order_number' => 1,
                    'created' => '2024-05-02T10:00:10.000+00:00',
                ],
                [
                    'id' => SplitsFixture::SPLIT_1,
                    'reading_time' => '2024-01-02T10:00:10.321+00:00',
                    'points' => null,
                    'is_intermediate' => false,
                    'order_number' => 2,
                    'created' => '2024-01-02T10:00:10.000+00:00',
                ],
                [
                    'id' => SplitsFixture::SPLIT_1_RADIO,
                    'reading_time' => '2024-01-02T10:00:10.321+00:00',
                    'points' => null,
                    'is_intermediate' => true,
                    'order_number' => null,
                    'created' => '2024-01-02T09:00:09.000+00:00',
                ],
            ],
        ];
        $this->assertEquals($expected, $array);
    }

    public function testFastPatch()
    {
        $timezone = $this->RunnerResults->getConnection()->config()['timezone'];
        $data = [
            'leg_number' => 3,
            'start_time' => '2014-07-06T11:09:14.523+01:00'
        ];
        $runnerResult = new RunnerResult();
        $runnerResult->id = 'newRunnerTest';
        $runnerResult->event_id = Event::FIRST_EVENT;
        $runnerResult->stage_id = Stage::FIRST_STAGE;
        $runnerResult->runner_id = RunnersFixture::RUNNER_RAID_ID;
        $runnerResult->result_type_id = ResultType::STAGE;
        $res = $runnerResult->fastPatch($data, $this->RunnerResults->getSchema(), $timezone);
        $this->assertEquals($data['leg_number'], $res->leg_number);
        $this->assertEquals('2014-07-06T10:09:14+00:00', $res->start_time->toIso8601String());

        $this->RunnerResults->save($runnerResult);

        $db = $this->RunnerResults->get($runnerResult->id);
        $this->assertEquals($data['leg_number'], $db->leg_number);
        $this->assertEquals('2014-07-06T10:09:14+00:00', $db->start_time->toIso8601String());
    }

    public function testFillNewWithUuuid()
    {
        $data = [
            'leg_number' => 3,
            'start_time' => '2014-07-06T11:09:14.523+01:00'
        ];
        /** @var RunnerResult $runnerResult */
        $runnerResult = $this->RunnerResults->fillNewWithUuid($data);
        $runnerResult->id = 'newRunnerTest';
        $runnerResult->event_id = Event::FIRST_EVENT;
        $runnerResult->stage_id = Stage::FIRST_STAGE;
        $runnerResult->runner_id = RunnersFixture::RUNNER_RAID_ID;
        $runnerResult->result_type_id = ResultType::STAGE;
        $this->assertEquals($data['leg_number'], $runnerResult->leg_number);
        $this->assertEquals('2014-07-06T10:09:14+00:00', $runnerResult->start_time->toIso8601String());

        $this->RunnerResults->save($runnerResult);

        $db = $this->RunnerResults->get($runnerResult->id);
        $this->assertEquals($data['leg_number'], $db->leg_number);
        $this->assertEquals('2014-07-06T10:09:14+00:00', $db->start_time->toIso8601String());
    }

    public function testDefaultWhatTheDownloadLeavesOut_holdsTheValuesAReadReturns()
    {
        $firstUpload = new RunnerResult([
            'id' => '5a1d2f86-6c64-4d6e-9d8f-0b7c4e2a9f31',
            'event_id' => Event::FIRST_EVENT,
            'stage_id' => Stage::FIRST_STAGE,
            'runner_id' => Runner::FIRST_RUNNER,
            'result_type_id' => ResultType::STAGE,
        ], ['guard' => false]);
        $this->RunnerResults->saveOrFail($firstUpload);
        $readBack = $this->RunnerResults->get($firstUpload->id)->extract(RunnerResult::FIELDS_A_DOWNLOAD_REPLACES);

        $reset = $this->RunnerResults->defaultWhatTheDownloadLeavesOut(new RunnerResult())
            ->extract(RunnerResult::FIELDS_A_DOWNLOAD_REPLACES);

        $this->assertSame($readBack, $reset,
            'a download that leaves a field out must store and push what a first upload reads back');
    }

    public function testRunnerIdsByResultId_mapsEachKnownResultToItsRunner()
    {
        $resultIds = [RunnerResult::FIRST_RES, 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'];

        $runnerIds = $this->RunnerResults->runnerIdsByResultId($resultIds);

        $this->assertSame([RunnerResult::FIRST_RES => Runner::FIRST_RUNNER], $runnerIds);
    }
}
