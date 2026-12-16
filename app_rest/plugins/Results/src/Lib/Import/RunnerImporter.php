<?php

declare(strict_types = 1);

namespace Results\Lib\Import;

use Results\Lib\UploadContext;
use Results\Lib\UploadHelper;
use Results\Lib\UploadMetrics;
use Results\Model\Entity\ClassEntity;
use Results\Model\Entity\Runner;
use Results\Model\Table\ClubsTable;
use Results\Model\Table\CoursesTable;
use Results\Model\Table\RunnerResultsTable;
use Results\Model\Table\RunnersTable;

class RunnerImporter
{
    private RunnersTable $_runners;
    private ClubsTable $_clubs;
    private RunnerResultImporter $_results;
    private UploadHelper $_helper;

    public function __construct(RunnersTable $runners, UploadHelper $helper)
    {
        $this->_runners = $runners;
        /** @var ClubsTable $clubs */
        $clubs = $runners->Clubs->getTarget();
        $this->_clubs = $clubs;
        /** @var RunnerResultsTable $runnerResults */
        $runnerResults = $runners->RunnerResults->getTarget();
        $this->_results = new RunnerResultImporter($runnerResults, $helper);
        $this->_helper = $helper;
    }

    /**
     * A forked class declares each runner's variant on the runner rather than on the class, as
     * '#14 aBaB'. Those courses reach the database only through here: runner_results carries the id
     * as a plain column, with no association to cascade the save. See upload-courses.md 8.2.
     */
    private function _declaredCourseIdOf(array $runnerData, UploadContext $context): ?string
    {
        $courseArray = $runnerData['course'] ?? [];
        if (!$courseArray) {
            return null;
        }
        $courses = CoursesTable::load();
        $course = $courses->createIfNotExists($context->getEventId(), $context->getStageId(), $courseArray);
        if ($course->isNew()) {
            $courses->saveOrFail($course);
        }
        return $course->id;
    }

    public function import(array $runnerData, ClassEntity $class): Runner
    {
        $runnerData = $this->_withTheLegItDeclares($runnerData);
        $context = $this->_helper->getContext();

        $runner = $this->_helper->getMetrics()->measure(UploadMetrics::CLUBS, fn() => $this->_runners
            ->createRunnerIfNotExists($context->getEventId(), $context->getStageId(), $runnerData, $class));
        $this->_runners->patchChangedFields($runner, $runnerData);

        return $this->_importResultsAndClubInto($runner, $runnerData);
    }

    public function importTeamMember(array $runnerData, ?Runner $storedMember): Runner
    {
        $runnerData = $this->_withTheLegItDeclares($runnerData);
        Runner::assertEnoughToMatch($runnerData);
        $context = $this->_helper->getContext();

        $runner = $storedMember
            ? $this->_onTheLegOf($storedMember, $runnerData)
            : $this->_runners->newTeamMember($context->getEventId(), $context->getStageId(), $runnerData);
        $this->_runners->patchChangedFields($runner, $runnerData);

        return $this->_importResultsAndClubInto($runner, $runnerData);
    }

    private function _onTheLegOf(Runner $storedMember, array $runnerData): Runner
    {
        if ($storedMember->runsTheLegOf($runnerData)) {
            return $storedMember;
        }
        $leg = Runner::legDeclaredBy($runnerData);
        $this->_helper->getExistingResults()->moveResultsOfRunnerToLeg($storedMember, $leg);
        $storedMember->takeTheLegOf($leg, $runnerData);
        return $storedMember;
    }

    private function _importResultsAndClubInto(Runner $runner, array $runnerData): Runner
    {
        $metrics = $this->_helper->getMetrics();
        $context = $this->_helper->getContext();

        $results = $runnerData['runner_results'] ?? [];
        if (!$results) {
            $metrics->setWarning('Runner without runner_results',
                UploadMetrics::CODE_RUNNER_WITHOUT_RESULTS);
        }
        $variantCourseId = $this->_declaredCourseIdOf($runnerData, $context);
        foreach ($results as $resultData) {
            $metrics->addOneRunnerResultToCounter();
            $runner = $this->_results->importInto($runner, $resultData, $variantCourseId);
        }

        $runner = $metrics->measure(
            UploadMetrics::CLUBS,
            fn() => $this->_addClub($runner, $runnerData['club'] ?? null)
        );

        $metrics->addToRunnerCounter(1);
        return $runner;
    }

    private function _withTheLegItDeclares(array $runnerData): array
    {
        $leg = Runner::legDeclaredBy($runnerData);
        if ($leg) {
            $runnerData['leg_number'] = $leg;
        }
        return $runnerData;
    }

    private function _addClub(Runner $runner, ?array $club): Runner
    {
        if (!$club || $this->_helper->isArrayWithoutValues($club)) {
            return $runner;
        }
        $context = $this->_helper->getContext();
        $created = $this->_clubs->createIfNotExists($context->getEventId(), $context->getStageId(), $club);
        return $runner->addClub($created);
    }
}
