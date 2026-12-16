<?php

declare(strict_types = 1);

namespace Results\Lib\Import;

use Results\Lib\UploadHelper;
use Results\Lib\UploadMetrics;
use Results\Model\Entity\ClassEntity;
use Results\Model\Entity\Runner;
use Results\Model\Entity\Team;
use Results\Model\Table\ClubsTable;
use Results\Model\Table\RunnersTable;
use Results\Model\Table\TeamResultsTable;
use Results\Model\Table\TeamsTable;

class TeamImporter
{
    private TeamsTable $_teams;
    private ClubsTable $_clubs;
    private TeamResultImporter $_results;
    private RunnerImporter $_runners;
    private RunnersTable $_runnersTable;
    /**
     * @var TeamMembersMatcher[]
     */
    private array $_matchersByTeamId = [];
    /**
     * @var Team[]
     */
    private array $_teamsById = [];
    private UploadHelper $_helper;

    public function __construct(TeamsTable $teams, UploadHelper $helper)
    {
        $this->_teams = $teams;
        /** @var ClubsTable $clubs */
        $clubs = $teams->Clubs->getTarget();
        $this->_clubs = $clubs;
        /** @var TeamResultsTable $teamResults */
        $teamResults = $teams->TeamResults->getTarget();
        $this->_results = new TeamResultImporter($teamResults, $helper);
        /** @var RunnersTable $runners */
        $runners = $teams->Runners->getTarget();
        $this->_runnersTable = $runners;
        $this->_runners = new RunnerImporter($runners, $helper);
        $this->_helper = $helper;
    }

    public static function getMissingLegs(mixed $runners, mixed $results): array
    {
        $totalResults = count($runners);
        $hasSameRunnersAsResults = count($runners) && $totalResults;
        if (!$hasSameRunnersAsResults) {
            return [];
        }
        $legs = [];
        foreach ($results as $current) {
            $currentLeg = $current['leg_number'] ?? null;
            if ($currentLeg) {
                $legs[$currentLeg] = $currentLeg;
            }
        }
        $missingLegs = [];
        for ($i = 1; $i <= $totalResults; $i++) {
            if (!isset($legs[$i])) {
                $missingLegs[] = $i;
            }
        }
        return $missingLegs;
    }

    /**
     * @return Team[]
     */
    public function importAll(array $teamArray, ClassEntity $class): array
    {
        $metrics = $this->_helper->getMetrics();
        $teams = [];
        foreach ($teamArray as $teamData) {
            $teams[] = $metrics->measure(
                UploadMetrics::PARTICIPANTS_IN_LOOP,
                fn() => $this->_import($teamData, $class)
            );
        }
        $this->_softDeleteReplacedMembers();
        return $teams;
    }

    private function _import(array $teamData, ClassEntity $class): Team
    {
        $metrics = $this->_helper->getMetrics();
        $context = $this->_helper->getContext();

        $team = $metrics->measure(UploadMetrics::CLUBS, fn() => $this->_teams
            ->createTeamIfNotExists($context->getEventId(), $context->getStageId(), $teamData, $class));
        $this->_teams->patchChangedFields($team, $teamData);

        $results = $teamData['team_results'] ?? [];
        if (!$results) {
            $metrics->setWarning('Team without team_results', UploadMetrics::CODE_TEAM_WITHOUT_RESULTS);
        }
        $runners = $teamData['runners'] ?? [];
        $missingLegs = self::getMissingLegs($runners, $results);
        foreach ($results as $resultData) {
            $resultData = $this->_withLegNumberWhenNotFinished($resultData, $missingLegs);
            $metrics->addOneTeamResultToCounter();
            $team = $this->_results->importInto($team, $resultData);
        }

        if (!$runners) {
            $metrics->setWarning('Team without runners ' . ($teamData['team_name'] ?? ''),
                UploadMetrics::CODE_TEAM_WITHOUT_RUNNERS, ['team' => $teamData['team_name'] ?? '']);
        }
        $team = $this->_importMembersInto($team, $runners);

        $team = $metrics->measure(
            UploadMetrics::CLUBS,
            fn() => $this->_addClub($team, $teamData['club'] ?? null)
        );

        $metrics->addToTeamCounter(1);
        return $team;
    }

    private function _importMembersInto(Team $team, array $uploadedMembers): Team
    {
        if (!$uploadedMembers) {
            return $team;
        }
        foreach ($this->_matcherOf($team)->pair($uploadedMembers) as $key => $storedMember) {
            $team->addRunner($this->_runners->importTeamMember($uploadedMembers[$key], $storedMember));
        }
        return $team;
    }

    private function _matcherOf(Team $team): TeamMembersMatcher
    {
        if (!isset($this->_matchersByTeamId[$team->id])) {
            $context = $this->_helper->getContext();
            $this->_teamsById[$team->id] = $team;
            $this->_matchersByTeamId[$team->id] = new TeamMembersMatcher($this->_runnersTable
                ->storedMembersOfTeam($context->getEventId(), $context->getStageId(), $team->id));
        }
        return $this->_matchersByTeamId[$team->id];
    }

    private function _softDeleteReplacedMembers(): void
    {
        foreach ($this->_matchersByTeamId as $teamId => $matcher) {
            $team = $this->_teamsById[$teamId];
            foreach ($matcher->replaced() as $replaced) {
                $team->addRunner($this->_softDeleted($replaced, $team));
            }
        }
        $this->_matchersByTeamId = [];
        $this->_teamsById = [];
    }

    private function _softDeleted(Runner $replaced, Team $team): Runner
    {
        $this->_helper->getMetrics()->setWarning(
            'Runner ' . $replaced->_getFullName() . ' is no longer in team ' . $team->team_name,
            UploadMetrics::CODE_TEAM_MEMBER_REPLACED,
            ['team' => $team->team_name, 'runner' => $replaced->_getFullName(), 'leg' => $replaced->leg_number]
        );
        return $this->_helper->softDeleteWithItsResults($replaced);
    }

    private function _withLegNumberWhenNotFinished(array $resultData, array &$missingLegs): array
    {
        $isRelayLegNotFinished = $missingLegs
            && !($resultData['time_seconds'] ?? null)
            && !($resultData['points_final'] ?? null)
            && !($resultData['leg_number'] ?? null);
        if ($isRelayLegNotFinished) {
            $resultData['leg_number'] = array_pop($missingLegs);
        }
        return $resultData;
    }

    private function _addClub(Team $team, ?array $club): Team
    {
        if (!$club) {
            return $team;
        }
        $context = $this->_helper->getContext();
        $created = $this->_clubs->createIfNotExists($context->getEventId(), $context->getStageId(), $club);
        return $team->addClub($created);
    }
}
