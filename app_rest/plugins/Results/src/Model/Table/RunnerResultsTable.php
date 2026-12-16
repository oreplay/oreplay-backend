<?php

declare(strict_types = 1);

namespace Results\Model\Table;

use App\Model\Table\AppTable;
use Cake\Database\TypeFactory;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\ResultSetInterface;
use Cake\ORM\Behavior\TimestampBehavior;
use RestApi\Model\Entity\RestApiEntity;
use Results\Lib\Consts\StatusCode;
use Results\Lib\UploadContext;
use Results\Model\Entity\ResultType;
use Results\Model\Entity\RunnerResult;
use Results\Model\Entity\StageOrder;
use Results\Model\Traits\TimingTrait;

/**
 * @property ResultTypesTable $ResultTypes
 * @property RunnersTable $Runners
 * @property SplitsTable $Splits
 */
class RunnerResultsTable extends AppTable
{
    use TimingTrait;

    private ?array $_cachedResetValues = null;

    public function initialize(array $config): void
    {
        $this->addBehavior(TimestampBehavior::class);
        RunnersTable::addHasMany($this);
        SplitsTable::addBelongsTo($this)->setSort(SplitsTable::defaultOrder());
        ResultTypesTable::addHasMany($this);
        ClassesTable::addHasMany($this);
    }

    public static function load(): self
    {
        /** @var RunnerResultsTable $table */
        $table = parent::load();
        return $table;
    }

    public function softDeletePartialOveralls(StageOrder $stageOrder, array $narrowingConditions = []): int
    {
        return $this->softDeleteAll([
            'event_id' => $stageOrder->event_id,
            'stage_id' => $stageOrder->stage_id,
            'stage_order' => $stageOrder->stage_order,
            'result_type_id' => ResultType::PARTIAL_OVERALL,
            'deleted IS' => null,
        ] + $narrowingConditions);
    }

    public function getNotClassesStats(string $eventId, string $stageId, array $classNames, string $sex): array
    {
        $classCondition = [ClassesTable::field('short_name') . ' not in' => $classNames];
        return $this->_getFedoClassStats($classCondition, $eventId, $stageId, $sex);
    }

    private function _caseWhenStatusCode(string $code): string
    {
        return 'CASE WHEN ' . RunnerResultsTable::field('status_code') . " = '" . $code . "' THEN 1 ELSE 0 END";
    }

    public function getClassesStats(string $eventId, string $stageId): array
    {
        $query = $this->find();

        $query
            ->select([
                'class' => 'Classes.short_name',
                'total' => $query->func()->count('*'),

                'ok' => $query->func()->sum(
                    $this->_caseWhenStatusCode(StatusCode::OK)
                ),
                'mp' => $query->func()->sum(
                    $this->_caseWhenStatusCode(StatusCode::MP)
                ),
                'dnf' => $query->func()->sum(
                    $this->_caseWhenStatusCode(StatusCode::DNF)
                ),
                'ot' => $query->func()->sum(
                    $this->_caseWhenStatusCode(StatusCode::OT)
                ),
                'dsq' => $query->func()->sum(
                    $this->_caseWhenStatusCode(StatusCode::DQF)
                ),
                'dns' => $query->func()->sum(
                    $this->_caseWhenStatusCode(StatusCode::DNS)
                ),
                'bestTime' => $query->func()->min(
                    "CASE WHEN " . RunnerResultsTable::field('time_seconds') . " > 0 THEN "
                    . RunnerResultsTable::field('time_seconds') . " ELSE NULL END"
                )

            ])
            ->where([
                RunnerResultsTable::field('event_id') => $eventId,
                RunnerResultsTable::field('stage_id') => $stageId,
            ])
            ->contain(['Classes']) // assuming relation RunnerResults.belongsTo('Classes')
            ->groupBy(['Classes.short_name','Classes.oe_key'])
            ->orderBy(['CAST(Classes.oe_key AS UNSIGNED)' => 'ASC','Classes.short_name' => 'ASC'])
            ->enableHydration(false);

        $toRet = [];
        foreach ($query->all() as $class) {
            $class[RestApiEntity::CLASS_NAME] = 'StatsInClass';
            $toRet[] = $class;
        }
        return $toRet;
    }

    public function getFedoClassesStats(string $eventId, string $stageId, array $classNames, string $sex): array
    {
        $classCondition = [ClassesTable::field('short_name') . ' in' => $classNames];
        return $this->_getFedoClassStats($classCondition, $eventId, $stageId, $sex);
    }

    public function _getFedoClassStats(array $classCondition, string $eId, string $stageId, string $sex = null): array
    {
        $query = $this->find()
            ->where([
                RunnerResultsTable::field('event_id') => $eId,
                RunnerResultsTable::field('stage_id') => $stageId,
            ])
            ->matching(RunnersTable::name() . '.' . ClassesTable::name(), function ($q) use ($classCondition) {
                return $q->where($classCondition);
            })
            ->orderBy([RunnerResultsTable::field('runner_id') => 'ASC']);
        if ($sex) {
            $query->matching(RunnersTable::name(), function ($q) use ($sex) {
                return $q->where([RunnersTable::field('sex') => $sex]);
            });
        }
        $results = $query->toArray();

        $classes = [];
        $previousRunnerId = '';
        $total = 0;
        $dns = 0;
        $mp = 0;
        $dnf = 0;
        $ot = 0;
        $dqf = 0;
        $notYetFinished = 0;
        $finished = 0;
        $others = 0;
        $otherValues = [];
        /** @var RunnerResult $res */
        foreach ($results as $res) {
            if ($res->runner_id !== $previousRunnerId) {
                $previousRunnerId = $res->runner_id;
                $total++;
                $classes[$res->getMatchingClass()->short_name] = null;
                if ($res->isDNS()) {
                    $dns++;
                } else if ($res->isMP()) {
                    $mp++;
                } else if ($res->isDNF()) {
                    $dnf++;
                } else if ($res->isOT()) {
                    $ot++;
                } else if ($res->isDQF()) {
                    $dqf++;
                } else if ($res->isNotYetFinished()) {
                    $notYetFinished++;
                } else if ($res->isFinished()) {
                    $finished++;
                } else {
                    $others++;
                    $otherValues[$res->status_code] = null;
                }
            }
        }
        return [
            RestApiEntity::CLASS_NAME => 'Stats',
            'classes' => array_keys($classes),
            'total' => $total,
            'dns' => $dns,
            'mp' => $mp,
            'dnf' => $dnf,
            'ot' => $ot,
            'dqf' => $dqf,
            'notYetFinished' => $notYetFinished,
            'finished' => $finished,
            'others' => $others,
            'otherValues' => array_keys($otherValues),
        ];
    }

    protected function _insert(EntityInterface $entity, array $data): EntityInterface|false
    {
        return parent::_insert($entity, $data);
    }

    /**
     * @param string[] $resultIds
     * @return array<string, string>
     */
    public function runnerIdsByResultId(array $resultIds): array
    {
        return $this->find()
            ->select(['id', 'runner_id'])
            ->where([$this->aliasField('id') . ' IN' => $resultIds])
            ->all()
            ->combine('id', 'runner_id')
            ->toArray();
    }

    public function fillNewWithStage(array $data, string $eventId, string $stageId): RunnerResult
    {
        /** @var RunnerResult $res */
        $res = parent::fillNewWithStage($data, $eventId, $stageId);
        return $res;
    }

    public function defaultWhatTheDownloadLeavesOut(RunnerResult $result): RunnerResult
    {
        foreach ($this->_valuesADownloadResetsTo() as $field => $columnDefault) {
            if (!$result->has($field)) {
                $result->set($field, $columnDefault);
            }
        }
        return $result;
    }

    private function _valuesADownloadResetsTo(): array
    {
        if ($this->_cachedResetValues === null) {
            $schema = $this->getSchema();
            $driver = $this->getConnection()->getDriver();
            $this->_cachedResetValues = [];
            foreach (RunnerResult::FIELDS_A_DOWNLOAD_REPLACES as $field) {
                $this->_cachedResetValues[$field] = TypeFactory::build($schema->getColumnType($field))
                    ->toPHP($schema->getColumn($field)['default'] ?? null, $driver);
            }
        }
        return $this->_cachedResetValues;
    }

    public function hasFinishTimes(string $eventId, string $stageId): bool
    {
        $res = $this->find()->where([
            'event_id' => $eventId,
            'stage_id' => $stageId,
            'finish_time is not null'
        ])->first();
        return (bool)$res;
    }

    public function getAllResults(UploadContext $context): ResultSetInterface
    {
        return $this->findWhereEventAndStage($context)
            ->orderByAsc('runner_id')
            ->all();
    }
}
