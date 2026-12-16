<?php

declare(strict_types = 1);

namespace Results\Test\TestCase\Controller;

use App\Controller\ApiController;
use Results\Model\Entity\Event;
use Results\Model\Entity\Runner;
use Results\Model\Entity\RunnerResult;
use Results\Model\Entity\Team;
use Results\Model\Table\ClubsTable;
use Results\Model\Table\RunnerResultsTable;
use Results\Model\Table\RunnersTable;
use Results\Model\Table\TeamsTable;
use Results\Test\Fixture\StagesFixture;

trait ReuploadTrait
{
    private const CLUB = 'club';

    private function _ncReuploadAsset(string $name): string
    {
        return dirname(__DIR__, 2) . '/assets/nc-reupload/' . $name;
    }

    private function _ncReuploadJson(string $name): array
    {
        $json = str_replace(['<EVENT_ID>', '<STAGE_ID>'], [Event::FIRST_EVENT, StagesFixture::STAGE_FEDO_2],
            file_get_contents($this->_ncReuploadAsset($name)));
        return json_decode($json, true);
    }

    private function _storedRunnerNamed(string $firstName, string $lastName): Runner
    {
        /** @var Runner $runner */
        $runner = RunnersTable::load()->find()
            ->where([
                'stage_id' => StagesFixture::STAGE_FEDO_2,
                'first_name' => $firstName,
                'last_name' => $lastName,
            ])
            ->firstOrFail();
        return $runner;
    }

    private function _assertNcEverywhere(string $firstName, string $lastName, bool $expected): void
    {
        $runner = $this->_storedRunnerNamed($firstName, $lastName);
        $this->assertSame($expected, (bool)$runner->is_nc, "runners.is_nc of $firstName");

        $resultFlags = RunnerResultsTable::load()->find()
            ->where(['runner_id' => $runner->id])
            ->all()->extract('is_nc')->toList();
        $this->assertNotEmpty($resultFlags);
        foreach ($resultFlags as $isNc) {
            $this->assertSame($expected, (bool)$isNc, "runner_results.is_nc of $firstName");
        }

        $this->assertSame($expected, (bool)$this->_stageShownByTheApi($runner)['is_nc'],
            "stage.is_nc of $firstName in the public results");
    }

    private function _stageShownByTheApi(Runner $runner): array
    {
        return $this->_participantShownByTheApi($runner)['stage'];
    }

    private function _participantShownByTheApi(Runner|Team $participantToFind): array
    {
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);
        $this->skipNextRequestInSwagger();
        $this->get(ApiController::ROUTE_PREFIX . '/events/' . Event::FIRST_EVENT . '/stages/'
            . StagesFixture::STAGE_FEDO_2 . '/results/?class_id=' . $participantToFind->class_id);
        $body = $this->assertJsonResponseOK();
        foreach ($body['data'] as $participant) {
            if (($participant['id'] ?? null) === $participantToFind->id) {
                return $participant;
            }
        }
        $this->fail('Participant ' . $participantToFind->id . ' not found in the public results');
    }

    private function _assertRunnerDetailsEverywhere(string $dbId, array $expectedStored, array $expectedShown): void
    {
        $runner = $this->_assertStoredRunnerDetails($dbId, $expectedStored);

        $shownDetails = $this->_shownDetailsOf($this->_participantShownByTheApi($runner), array_keys($expectedShown));
        $this->assertSame($expectedShown, $shownDetails, 'runner details in the public results');
    }

    private function _assertStoredRunnerDetails(string $dbId, array $expected): Runner
    {
        $runnersWithTheDbId = RunnersTable::load()->find()
            ->where(['Runners.stage_id' => StagesFixture::STAGE_FEDO_2, 'Runners.db_id' => $dbId])
            ->contain(ClubsTable::name())
            ->all()->toList();
        $storedDetails = array_map(
            fn(Runner $runner) => $this->_storedDetailsOf($runner, array_keys($expected)),
            $runnersWithTheDbId
        );
        $this->assertSame([$expected], $storedDetails,
            "the re-upload must update the one runner with db_id $dbId, not keep its old details or add another");
        return $runnersWithTheDbId[0];
    }

    private function _assertTeamDetailsEverywhere(string $bibNumber, array $expectedStored, array $expectedShown): void
    {
        $teamsWithTheBib = TeamsTable::load()->find()
            ->where(['Teams.stage_id' => StagesFixture::STAGE_FEDO_2, 'Teams.bib_number' => $bibNumber])
            ->contain(ClubsTable::name())
            ->all()->toList();
        $storedDetails = array_map(
            fn(Team $team) => $this->_storedDetailsOf($team, array_keys($expectedStored)),
            $teamsWithTheBib
        );
        $this->assertSame([$expectedStored], $storedDetails,
            "the re-upload must update the one team with bib $bibNumber, not keep its old details or add another");

        $shownDetails = $this->_shownDetailsOf($this->_participantShownByTheApi($teamsWithTheBib[0]),
            array_keys($expectedShown));
        $this->assertSame($expectedShown, $shownDetails, 'team details in the public results');
    }

    private function _storedDetailsOf(Runner|Team $participant, array $fields): array
    {
        $details = [];
        foreach ($fields as $field) {
            $details[$field] = $field === self::CLUB ? $participant->club?->short_name : $participant->get($field);
        }
        return $details;
    }

    private function _shownDetailsOf(array $participant, array $fields): array
    {
        $details = [];
        foreach ($fields as $field) {
            $details[$field] = $field === self::CLUB ? ($participant['club']['short_name'] ?? null)
                : ($participant[$field] ?? null);
        }
        return $details;
    }

    private function _assertStageEverywhere(Runner $runner, array $expected): void
    {
        $storedResults = RunnerResultsTable::load()->find()
            ->where(['runner_id' => $runner->id])
            ->all()->toList();
        $storedStages = array_map(
            fn(RunnerResult $result) => $this->_fieldsOf($result->toArray(), array_keys($expected)),
            $storedResults
        );
        $this->assertSame([$expected], $storedStages, "runner_results of $runner->first_name");

        $shownStage = $this->_fieldsOf($this->_stageShownByTheApi($runner), array_keys($expected));
        $this->assertSame($expected, $shownStage, "stage of $runner->first_name in the public results");
    }

    private function _fieldsOf(array $row, array $fields): array
    {
        $picked = [];
        foreach ($fields as $field) {
            $value = $row[$field] ?? null;
            $picked[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s') : $value;
        }
        return $picked;
    }
}
