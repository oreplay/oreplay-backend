<?php

declare(strict_types = 1);

namespace Rankings\Model\Table;

use App\Lib\Exception\RankingStageException;
use App\Lib\Rbac\DomainReach;
use App\Model\Table\AppTable;
use Cake\Cache\Cache;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Http\Exception\InternalErrorException;
use Cake\ORM\Behavior\TimestampBehavior;
use Cake\ORM\RulesChecker;
use Cake\ORM\Query\SelectQuery;
use Cake\Validation\Validator;
use Rankings\Lib\RankingUploadConfigChecker;
use Rankings\Lib\ScoringAlgorithms\SimpleScoreCalculator;
use Rankings\Lib\ScoringAlgorithms\ScoringAlgorithm;
use Rankings\Model\Entity\Ranking;
use RestApi\Lib\Exception\DetailedException;
use Results\Lib\Consts\StatusCode;
use Results\Lib\Consts\UploadTypes;
use Results\Lib\Import\RunnerResultImporter;
use Results\Lib\UploadHelper;
use Results\Lib\UploadMetrics;
use Results\Model\Entity\ClassEntity;
use Results\Model\Entity\ResultType;
use Results\Model\Entity\RunnerResult;
use Results\Model\Table\ClassesTable;
use Results\Model\Table\ClubsTable;
use Results\Model\Table\RunnerResultsTable;
use Results\Model\Table\RunnersTable;
use Results\Model\Table\StageOrdersTable;
use Results\Model\Table\StagesTable;
use Results\Lib\UploadConfigChecker;

/**
 * @property StagesTable $Stages
 */
class RankingsTable extends AppTable
{
    public const string AUTHORIZATION_OBJECT = 'rankings';
    public const string AUTHORIZATION_DOMAIN = 'ranking';
    public const FIRST_RANKING = 'regional100pts';
    private const CLASS_NAMES_COLUMN_LENGTH = 510;

    public function initialize(array $config): void
    {
        $this->addBehavior(TimestampBehavior::class);
        StagesTable::addBelongsToMany($this);
        $this->getSchema()->setColumnType('included_class_names', 'json');
    }

    public function beforeSave(EventInterface $event, Ranking $ranking): void
    {
        if ($ranking->isNew()) {
            $ranking->set('included_class_names', $ranking->getIncludedClassNames());
        }
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(
            fn (Ranking $ranking) => !$ranking->isDirty('stage_id') || !$this->_otherRankingHoldsTheStageOf($ranking),
            'oneRankingPerStage',
            ['errorField' => 'stage_id', 'message' => 'The stage already holds another ranking']
        );
        return $rules;
    }

    private function _otherRankingHoldsTheStageOf(Ranking $ranking): bool
    {
        $query = $this->find()->where([$this->aliasField('stage_id') => $ranking->stage_id]);
        if (!$ranking->isNew()) {
            $query->where([$this->aliasField('id') . ' !=' => $ranking->id]);
        }
        return $query->count() > 0;
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->requirePresence('scoring_algorithm', 'create')
            ->notEmptyString('scoring_algorithm')
            ->maxLength('scoring_algorithm', 150)
            ->requirePresence('event_id', 'create')
            ->notEmptyString('event_id')
            ->maxLength('event_id', 36)
            ->requirePresence('stage_id', 'create')
            ->notEmptyString('stage_id')
            ->maxLength('stage_id', 36)
            ->allowEmptyString('title')
            ->maxLength('title', 255)
            ->requirePresence('max_points', 'create')
            ->numeric('max_points')
            ->requirePresence('round_precision', 'create')
            ->integer('round_precision')
            ->allowEmptyString('nc_true')
            ->numeric('nc_true')
            ->allowEmptyString('nc_false')
            ->numeric('nc_false')
            ->allowEmptyString('status_scores')
            ->allowEmptyString('excluded_class_names')
            ->maxLength('excluded_class_names', 510)
            ->allowEmptyArray('included_class_names')
            ->add('included_class_names', 'isArray', [
                'rule' => 'isArray',
                'message' => 'The provided value must be a list of class names',
            ])
            ->add('included_class_names', 'maxLength', [
                'rule' => fn ($classNames) => $this->_fitsInClassNamesColumn($classNames),
                'message' => 'The provided value is too long',
            ])
            ->allowEmptyString('overall_settings');
        return $validator;
    }

    private function _fitsInClassNamesColumn(mixed $classNames): bool
    {
        return strlen((string)json_encode($classNames)) <= self::CLASS_NAMES_COLUMN_LENGTH;
    }

    public static function load(): self
    {
        /** @var RankingsTable $table */
        $table = parent::load();
        return $table;
    }

    public function deleteCache(string $rankingId): void
    {
        Cache::delete($this->_getCacheKey($rankingId));
    }

    public function deleteCacheByStage(string $stageId): void
    {
        Cache::delete($this->_getCacheKeyByStage($stageId));
    }

    private function _getCacheKeyByStage(string $rankingId): string
    {
        return '_getRankingSettingsByStage_' . $rankingId;
    }

    public function getCachedByStage(string $stageId): Ranking
    {
        $cacheKey = $this->_getCacheKeyByStage($stageId);
        $res = Cache::read($cacheKey);
        if ($res) {
            return $res;
        }
        /** @var Ranking $res */
        $res = $this->find()
            ->where(['stage_id' => $stageId])
            ->firstOrFail();
        Cache::write($cacheKey, $res);
        return $res;
    }

    public function assertIsNotARankingStage(string $stageId): void
    {
        if ($this->exists(['stage_id' => $stageId])) {
            throw new RankingStageException();
        }
    }

    public static function getCalculatorByStage(string $stageId)
    {
        $settings = RankingsTable::load()->getCachedByStage($stageId);
        return self::getCalculator($settings->id);
    }

    private function _getCacheKey(string $rankingId): string
    {
        return '_getRankingSettings_' . $rankingId;
    }

    public function findWithin(DomainReach $reach): SelectQuery
    {
        $query = $this->find();
        if (!$reach->coversEveryDomain) {
            $query->where([$this->aliasField('id') . ' IN' => $reach->assignedIds]);
        }
        return $query;
    }

    public function getCached(string $rankingId): Ranking
    {
        $cacheKey = $this->_getCacheKey($rankingId);
        $res = Cache::read($cacheKey);
        if ($res) {
            return $res;
        }
        /** @var Ranking $res */
        $res = $this->find()
            ->where(['id' => $rankingId])
            ->firstOrFail();
        Cache::write($cacheKey, $res);
        return $res;
    }

    public static function getCalculator(string $rankingId): ScoringAlgorithm
    {
        $settings = RankingsTable::load()->getCached($rankingId);
        if ($settings->scoring_algorithm == SimpleScoreCalculator::class) {
            return new SimpleScoreCalculator($settings);
        }
        throw new InternalErrorException('Scoring algothm not supported');
    }

    public function saveAsOrganizer(Ranking $rk, string $runnerId, string $classId, int $stageOrder): RunnerResult
    {
        $resultData = [
            'stage_order' => $stageOrder,
            'note' => 'ORG',
            'position' => null,
            'points_final' => null,
            'time_seconds' => null,
            'status_code' => StatusCode::OK,
        ];

        $RunnerResults = RunnerResultsTable::load();
        $runnerResult = $RunnerResults->fillNewWithStage($resultData, $rk->getEventId(), $rk->getStageId());
        $runnerResult->upload_type = UploadTypes::COMPUTABLE_ORGANIZER;
        $runnerResult->class_id = $classId;
        $runnerResult->runner_id = $runnerId;
        $runnerResult->result_type_id = ResultType::PARTIAL_OVERALL;
        /** @var RunnerResult $res */
        $res = $RunnerResults->saveOrFail($runnerResult);
        return $res;
    }

    /**
     * @param ParticipantInterface[] $participants
     * @param string $classId
     * @return ParticipantInterface
     */
    public function getFirstParticipant(array $participants, string $classId = ''): ParticipantInterface
    {
        if (!$participants) {
            $err = 'Class without participants ' . $classId . ' ' . json_encode($participants);
            throw new DetailedException($err);
        }
        $first = $participants[0];
        // maybe we actually do not care about this, and the position 1 should always be the first one
        // (lets check if this causes issues in the future, otherwise we could remove the following if)
        if (!$first->isLeader()) {
            foreach ($participants as $participant) {
                if ($participant->isStatusOk()) {
                    $err = 'Class without position one participant ' . $classId . ' ' . json_encode($participants);
                    throw new DetailedException($err);
                }
            }
        }
        return $first;
    }

    public function saveRanking(
        string $rankingName,
        string $srcStageId,
        string $classId,
        array $participants
    ): EntityInterface {
        $first = $this->getFirstParticipant($participants);
        $rk = $this->getCached($rankingName);

        $classesTable = ClassesTable::load();
        $class = $classesTable->duplicateIfNotExists($classId, $rk->getEventId(), $rk->getStageId());
        $stageOrder = StageOrdersTable::load()->getCreatingOne($srcStageId, $rk->getEventId(), $rk->getStageId());
        $runners = [];

        $clubTable = ClubsTable::load();

        /** @var ParticipantInterface $participant */
        foreach ($participants as $participant) {
            $participant->setSettings($rk);
            $participant->setLeader($first);

            $resultData = [
                'id' => '',
                'stage_order' => $stageOrder->stage_order,
                'position' => $participant->_getStage()->position,
                'points_final' => $participant->_getRankingPoints(),
                'time_seconds' => null,
                'status_code' => StatusCode::OK,
                'result_type' => [
                    'id' => ResultType::PARTIAL_OVERALL,
                ]
            ];

            $Runners = RunnersTable::load();
            $runner = $Runners->duplicateIfNotExists($rk->getEventId(), $rk->getStageId(), $participant, $class);
            /** @var RunnerResultsTable $runnerResults */
            $runnerResults = $Runners->RunnerResults->getTarget();
            $importer = new RunnerResultImporter($runnerResults, $this->_getHelper($rk, $class));
            $runner = $importer->importSimpleInto($runner, $resultData);

            if ($participant->_getClub()) {
                $club = $participant->_getClub()->toArray();
                unset($club['id']);
                $runner->addClub($clubTable->createIfNotExists($rk->getEventId(), $rk->getStageId(), $club));
            }
            $runners[] = $runner;
        }
        $class->addRunners($runners);
        RunnerResultsTable::load()->softDeletePartialOveralls($stageOrder, [
            'class_id' => $class->id,
            'upload_type' => UploadTypes::TOTAL_POINTS,
        ]);
        return $classesTable->saveOrFailRetrying($class);
    }

    private function _getHelper(Ranking $rk, ClassEntity $class): UploadHelper
    {
        $data['event']['stages'][0]['id'] = $rk->getEventId();
        $uploadHelper = new UploadHelper([
            UploadConfigChecker::ENVELOPE_KEY => $data
        ], $rk->getEventId(), new UploadMetrics());
        $checker = new RankingUploadConfigChecker($rk);
        $uploadHelper->setConfigChecker($checker);
        return $uploadHelper->inClass($class->id);
    }

    /**
     * @param string $eventId
     * @param string $stageId
     * @param string $rankingId
     * @return ClassEntity[]
     */
    public function getClassIds(string $eventId, string $stageId, string $rankingId): array
    {
        $config = $this->getCached($rankingId);
        $res = ClassesTable::load()
            ->find()
            ->where(['event_id' => $eventId, 'stage_id' => $stageId])
            ->all()->toArray();
        $includedCategoryNames = $config->getIncludedClassNames();
        if ($includedCategoryNames) {
            return array_filter($res, function (ClassEntity $class) use ($includedCategoryNames) {
                return $class->isShortNameIn($includedCategoryNames);
            });
        }
        $excludedCategoryNames = $config->getExcludedClassNames();
        return array_filter($res, function (ClassEntity $class) use ($excludedCategoryNames) {
            return !$class->isShortNameIn($excludedCategoryNames);
        });
    }
}
