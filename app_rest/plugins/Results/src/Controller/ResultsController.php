<?php

declare(strict_types = 1);

namespace Results\Controller;

use App\Lib\Rbac\Access\ChecksAccessItself;
use App\Lib\Rbac\Action;
use Rankings\Lib\Rbac\RankingDomain;
use Rankings\Model\Table\RankingsTable;
use RestApi\Lib\Exception\DetailedException;
use RestApi\Lib\RestRenderer;
use RestApi\Model\Table\RestApiTable;
use Results\Lib\Output\AgeGroupClubs;
use Results\Lib\Output\DuplicatedRunners;
use Results\Lib\Output\ReadablePointsCsv;
use Results\Model\Entity\Runner;
use Results\Model\Entity\Team;
use Results\Model\Table\RunnersTable;
use Results\Model\Table\UploadLogsTable;
use Results\Model\Table\TeamsTable;

class ResultsController extends ApiController
{
    public const string OUTPUT_AGE_GROUP_CLUBS = 'AgeGroupClubs';

    protected RestApiTable $Teams;
    protected RunnersTable $Runners;

    public function initialize(): void
    {
        parent::initialize();
        $this->Teams = TeamsTable::load();
        $this->Runners = RunnersTable::load();
    }

    public function isPublicController(): bool
    {
        return true;
    }

    #[ChecksAccessItself('removing a runner from a ranking needs rankings:f')]
    public function getList()
    {
        $eventId = $this->request->getParam('eventID');
        $stageId = $this->request->getParam('stageID');
        $filters = $this->request->getQueryParams();
        $this->_assertOutputNeedsNoClassGrouping($filters);
        $toRet = $this->_getResults($eventId, $stageId, $filters);
        $results = $this->_parseOutput($toRet, $filters);
        $this->return = $this->_withLastDates($results, $eventId, $stageId);
    }

    private function _assertOutputNeedsNoClassGrouping(array $filters): void
    {
        if (($filters['output'] ?? null) === self::OUTPUT_AGE_GROUP_CLUBS) {
            $message = 'Output ' . self::OUTPUT_AGE_GROUP_CLUBS . ' is only available in resultsByClass';
            throw new DetailedException($message);
        }
    }

    protected function _withLastDates(array|RestRenderer $results, mixed $eventId, mixed $stageId): array|RestRenderer
    {
        if ($results instanceof RestRenderer) {
            return $results;
        }
        $this->flatResponse = true;
        return [
            'data' => $results,
            'last_dates' => UploadLogsTable::load()->getLastDatesInStage($eventId, $stageId),
        ];
    }

    protected function _getResults(mixed $eventId, mixed $stageId, array $filters): RestRenderer|array
    {
        // uncomment next line after upgrade rest api plugin 0.7.12
        //$filters = \RestApi\Lib\Helpers\PaginatorHelper::processQueryFiltersStatic($filters);
        $teams = $this->Teams->findTeamsInStage($eventId, $stageId, $filters)->toArray();
        $runners = $this->Runners->findRunnersInStage($eventId, $stageId, $filters)->toArray();
        $isSameDay = (bool)($filters['forceSameDay'] ?? false);
        $toRet = array_merge($teams, $runners);

        $splitsToRemove = [];
        $isAllTotals = true;
        /** @var Team|Runner $res */
        foreach ($toRet as $res) {
            $stage = $res->_getStage();
            if ($stage) {
                $stage->setCompareWithoutDay($isSameDay);
                $splitsToRemove = array_merge($splitsToRemove, $stage->getSplitsToRemove());
            }
            $isAllTotals = $isAllTotals && $res->isTotals();
        }
        $this->Runners->RunnerResults->Splits->softDeleteMany($splitsToRemove);
        if ($isAllTotals) {
            $toRet = RunnersTable::sortTotals($toRet);
        }
        return $toRet;
    }

    protected function _parseOutput(array $results, array $filters): RestRenderer|array
    {
        $outputType = $filters['output'] ?? null;
        if ($outputType) {
            switch ($outputType) {
                case 'ReadablePointsCsv':
                    $renderer = new ReadablePointsCsv($filters['contrib_text'] ?? null);
                    return $renderer->setResults($results);
                case self::OUTPUT_AGE_GROUP_CLUBS:
                    $calculator = RankingsTable::getCalculatorByStage($this->request->getParam('stageID'));
                    $renderer = new AgeGroupClubs($calculator);
                    return $renderer->setResults($results);
                case 'DuplicatedRunners':
                    if (isset($filters[DuplicatedRunners::PARAM_REMOVE_FROM_RANKING])) {
                        $this->_assertMayManageRankingOfStage();
                    }
                    return DuplicatedRunners::setResults($results, $filters);
            }
        }
        return $results;
    }

    private function _assertMayManageRankingOfStage(): void
    {
        $userId = $this->getManualOauth()->verifyAuthorizationAndGetToken()->getUserId();
        $ranking = RankingsTable::load()->getCachedByStage($this->request->getParam('stageID'));
        $this->authorizer()->authorize(
            (string)$userId,
            RankingDomain::of($ranking->id),
            RankingsTable::AUTHORIZATION_OBJECT,
            Action::FULL
        );
    }
}
