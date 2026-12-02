<?php

declare(strict_types = 1);

namespace Results\Model\Table;

use App\Model\Table\AppTable;
use App\Model\Table\UsersTable;
use Cake\Database\Expression\QueryExpression;
use Cake\Http\Exception\NotFoundException;
use Cake\I18n\FrozenTime;
use Cake\ORM\Behavior\TimestampBehavior;
use Cake\ORM\Query;
use Rankings\Model\Table\ParticipantInterface;
use RestApi\Lib\Exception\DetailedException;
use RestApi\Model\ORM\RestApiSelectQuery;
use Results\Lib\ResultsSorter;
use Results\Model\Entity\ClassEntity;
use Results\Model\Entity\Runner;
use Results\Model\Entity\Team;
use Results\Model\Traits\StoredParticipantTrait;

/**
 * @property UsersTable $Users
 * @property RunnerResultsTable $RunnerResults
 * @property StagesTable $Stages
 * @property ClassesTable $Classes
 * @property ClubsTable $Clubs
 * @property TeamsTable $Teams
 */
class RunnersTable extends AppTable
{
    use StoredParticipantTrait;

    public function initialize(array $config): void
    {
        $this->addBehavior(TimestampBehavior::class);
        RunnerResultsTable::addBelongsTo($this)->setSort(['time_seconds' => 'DESC']);
        StagesTable::addHasMany($this);
        UsersTable::addHasMany($this);
        ClassesTable::addHasMany($this);
        ClubsTable::addHasMany($this);
        TeamsTable::addHasMany($this);
    }

    public static function load(): self
    {
        /** @var RunnersTable $table */
        $table = parent::load();
        return $table;
    }

    public function createIfNotExists(string $eventId, string $stageId, array $data): Runner
    {
        /** @var Runner $class */
        $class = parent::createIfNotExists($eventId, $stageId, $data);
        return $class;
    }

    public function findByCard($siCard, $eventId, $stageId): Query
    {
        return $this->find()
            ->where([
                'sicard' => $siCard,
                'event_id' => $eventId,
                'stage_id' => $stageId,
            ])
            ->contain(RunnerResultsTable::name())
            ->orderBy(['modified' => 'DESC']);
    }

    public function assertRunnerExists(string $runnerId, string $eventId, string $stageId): void
    {
        $runner = $this->find()->where([
            self::field('id') => $runnerId,
            'event_id' => $eventId,
            'stage_id' => $stageId,
        ])->first();
        if (!$runner) {
            throw new DetailedException('Invalid runner_id');
        }
    }

    public function matchRunner(array $runnerData, ClassEntity $class): Runner
    {
        // db_id identifies the runner in the client's own database, so it outranks a bib that a
        // later upload may have reassigned. Matching is a scan, so it needs a pass of its own:
        // inside the second loop the first runner holding that bib would answer first.
        Runner::assertEnoughToMatch($runnerData);
        foreach ($this->_candidatesFor('db_id', $runnerData['db_id'] ?? null) as $runner) {
            $matchedRunner = $runner->getMatchedRunnerByDbId($runnerData);
            if ($matchedRunner) {
                return $matchedRunner;
            }
        }
        foreach ($this->_matchableCandidates($runnerData) as $runner) {
            $matchedRunner = $runner->getMatchedRunner($runnerData, $class);
            if ($matchedRunner) {
                return $matchedRunner;
            }
        }
        if ($runnerData['db_id'] ?? null) {
            throw new NotFoundException('Not found runner by db_id');
        }
        if ($runnerData['bib_number'] ?? null) {
            throw new NotFoundException('Not found runner by bib_number');
        }
        throw new NotFoundException('Not found runner by name');
    }

    /**
     * @return Runner[]
     */
    private function _matchableCandidates(array $runnerData): array
    {
        $fullName = trim(implode(' ', [$runnerData['first_name'] ?? '', $runnerData['last_name'] ?? '']));
        return array_merge(
            $this->_candidatesFor('db_id', $runnerData['db_id'] ?? null),
            $this->_candidatesFor('bib', $runnerData['bib_number'] ?? null),
            $this->_candidatesFor('name', $fullName)
        );
    }

    public function createRunnerIfNotExists(
        string $eventId,
        string $stageId,
        array $runnerData,
        ClassEntity $class
    ): Runner {
        $this->getStoredAllParticipantsInClass($eventId, $stageId, $class->id);
        try {
            $runner = $this->matchRunner($runnerData, $class);
            if ($this->claimParticipant($runner)) {
                $keysBeforeUpdate = $runner->matchingKeys();
                $runner->updateFromUpload($runnerData);
                $this->reindexParticipant($runner, $keysBeforeUpdate);
            }
        } catch (NotFoundException $e) {
            $runner = $this->_createInClass($runnerData, $eventId, $stageId, $class);
        }
        return $runner;
    }

    /**
     * A ranking copies the participants of each source stage into its own stage. The copy is not an upload:
     * a runner already copied from an earlier stage keeps its fields, since the NC flag or bib of one stage
     * must not overwrite those of another.
     */
    public function duplicateIfNotExists(
        string $eventId,
        string $stageId,
        ParticipantInterface $participant,
        ClassEntity $class
    ): Runner {
        $runnerData = $participant->toArrayWithoutID();
        $this->getStoredAllParticipantsInClass($eventId, $stageId, $class->id);
        try {
            return $this->matchRunner($runnerData, $class);
        } catch (NotFoundException $e) {
            return $this->_createInClass($runnerData, $eventId, $stageId, $class);
        }
    }

    private function _createInClass(array $runnerData, string $eventId, string $stageId, ClassEntity $class): Runner
    {
        /** @var Runner $runner */
        $runner = $this->fillNewWithStage($runnerData, $eventId, $stageId);
        $this->addParticipantInClass($runner, $class->id ?: '');
        return $runner;
    }

    /**
     * @return Runner[]
     */
    public function searchByName(string $text, ?string $eventId = null, ?string $stageId = null): array
    {
        $query = $this->find()
            ->where(function (QueryExpression $exp, RestApiSelectQuery $query) use ($text) {
                return $this->_nameMatches($exp, $query, $text);
            })
            ->where([self::field('created') . ' >=' => new FrozenTime('-1 year')])
            ->contain([ClassesTable::name() => ['fields' => ['id', 'short_name', 'long_name']]]);
        if ($eventId) {
            $query->where([self::field('event_id') => $eventId]);
        }
        if ($stageId) {
            $query->where([self::field('stage_id') => $stageId]);
        }
        return $query->orderByDesc(self::field('created'))->limit(20)->all()->toList();
    }

    private function _nameMatches(QueryExpression $exp, RestApiSelectQuery $query, string $text): QueryExpression
    {
        $pattern = '%' . $text . '%';
        if (!self::_spansFirstAndLastName($text)) {
            return $exp->or([
                self::field('first_name') . ' LIKE' => $pattern,
                self::field('last_name') . ' LIKE' => $pattern,
            ]);
        }
        $fullName = $query->func()->concat_ws([
            ' ',
            self::field('first_name') => 'identifier',
            self::field('last_name') => 'identifier',
        ]);
        return $exp->like($fullName, $pattern);
    }

    private static function _spansFirstAndLastName(string $text): bool
    {
        return str_contains($text, ' ');
    }

    private function _findRunnersInStage(string $eventId, string $stageId): RestApiSelectQuery
    {
        /** @var RestApiSelectQuery $res */
        $res = $this->find()
            ->where([$this->_alias . '.event_id' => $eventId, $this->_alias . '.stage_id' => $stageId]);
        return $res;
    }

    public static function sortTotals(array $toRet): array
    {
        usort($toRet, ResultsSorter::sortTotals());

        /** @var Team|Runner $value */
        foreach ($toRet as $i => $value) {
            $value->addPositionIfNeeded($i + 1);
        }
        return $toRet;
    }

    public function findRunnersInStage(string $eventId, string $stageId, array $filters = []): Query
    {
        $q = $this->_findRunnersInStage($eventId, $stageId);
        if ($filters['class_id'] ?? null) {
            $q->where(['class_id' => $filters['class_id']]);
        }
        if ($filters['club_id'] ?? null) {
            $q->where(['team_id is NULL']);
            $q->where(['club_id' => $filters['club_id']]);
        }
        if ($filters['text'] ?? null) {
            $q->where([
                'OR' => [
                    'first_name LIKE' => '%'.$filters['text'].'%',
                    'last_name like' => '%'.$filters['text'] .'%',
                    'sicard' => $filters['text'],
                    'bib_number' => $filters['text']
                ]
            ]);
        }
        return $this->mainRunnerContain($q, RunnerResultsTable::name(), $filters);
    }

    /**
     * @param string[] $runnerIds
     */
    public function findInStageByIds(string $eventId, string $stageId, array $runnerIds): Query
    {
        $q = $this->_findRunnersInStage($eventId, $stageId)
            ->where([$this->aliasField('id') . ' IN' => $runnerIds]);
        return self::summaryRunnerContain($q, RunnerResultsTable::name());
    }

    public static function summaryRunnerContain(Query $q, string $resultsTableName): Query
    {
        return $q->contain(ClubsTable::name())
            ->contain(ClassesTable::name())
            ->contain($resultsTableName);
    }

    public static function mainRunnerContain($q, string $resultsTableName, array $filters = [])
    {
        return $q->contain(ClubsTable::name())
            ->contain(ClassesTable::name())
            ->contain($resultsTableName, function (Query $q) use ($filters) {
                // We may need to refactor this, if this contains results in:
                // from splits join controls join control types where Splits.runner_result_id in many ids
                return $q->contain(SplitsTable::name(), function (Query $q) use ($filters) {
                    $order = [
                        //'order_number' => 'DESC', // order number will change from splits or radios export
                        'reading_time' => 'DESC', // 1st punch time (latest first, null last)
                        SplitsTable::field('is_intermediate') => 'ASC', // 2nd no radio before radio
                        SplitsTable::field('created') => 'DESC' // 4th db created
                    ];
                    if ($filters['forceSameDay'] ?? null) {
                        // station order should be reverted when fixing jwlNAilf/197
                        $order = array_merge(
                            [SplitsTable::field('station') => 'ASC'], // 1st exclude bad days on reading times
                            $order
                        );
                    }
                    $station = $filters['station'] ?? null;
                    if ($station) {
                        if (is_array($station)) {
                            $in = ' in';
                        } else {
                            $in = '';
                        }
                        $q->where([SplitsTable::field('station') . $in => $station]);
                    }
                    return $q
                        ->orderBy($order, true)
                        ->contain(ControlsTable::name(), function (Query $q) {
                            return $q->contain(ControlTypesTable::name());
                        });
                });
            });
    }

    public function removeFromRanking(string $id, string $note): int
    {
        $fields = [
            'points_final = points_final * -1',
            'note' => $note,
            'is_nc' => true
        ];
        $resUpdated = $this->RunnerResults->updateAll($fields, ['runner_id' => $id]);
        $runnersUpdated = $this->updateAll(['bib_number = bib_number * -1', 'is_nc' => true], ['id' => $id]);
        return $resUpdated + $runnersUpdated;
    }

    /**
     * @param Runner[] $runnersFrom
     * @param Runner[] $runnersTo
     * @return int
     */
    public function moveRunnerResultsFromClassTo(array $runnersFrom, array $runnersTo): int
    {
        $matchedRunners = 0;
        foreach ($runnersFrom as $runnerFrom) {
            foreach ($runnersTo as $runnerTo) {
                if ($runnerFrom->isSameDbIdOrBib($runnerTo)) {
                    $fields = ['class_id' => $runnerTo->class_id, 'runner_id' => $runnerTo->id];
                    $conditions = ['runner_id' => $runnerFrom->id];
                    $this->RunnerResults->updateAll($fields, $conditions);
                    $this->softDelete($runnerFrom->id);
                    $matchedRunners++;
                }
            }
        }
        return $matchedRunners;
    }

    public function moveRunnersFromClassTo(string $fromClassId, string $toClassId): int
    {
        $fields = ['class_id' => $toClassId];
        $conditions = ['class_id' => $fromClassId];
        $run = $this->updateAll($fields, $conditions);
        $res = $this->RunnerResults->updateAll($fields, $conditions);
        return $run + $res;
    }
}
