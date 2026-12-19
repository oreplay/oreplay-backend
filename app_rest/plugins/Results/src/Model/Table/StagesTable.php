<?php

declare(strict_types = 1);

namespace Results\Model\Table;

use App\Model\Table\AppTable;
use Cake\Http\Exception\ForbiddenException;
use Cake\ORM\Behavior\TimestampBehavior;
use Cake\ORM\Query;
use Cake\ORM\Query\SelectQuery;
use Cake\Validation\Validator;
use Results\Lib\TrailOResultsUrl;
use Results\Model\Entity\Stage;
use Results\Model\Entity\StageType;

/**
 * @property EventsTable $Events
 * @property RunnersTable $Runners
 * @property StageTypesTable $StageTypes
 * @property UploadLogsTable $UploadLogs
 */
class StagesTable extends AppTable
{
    public function initialize(array $config): void
    {
        $this->addBehavior(TimestampBehavior::class);
        EventsTable::addHasMany($this);
        RunnersTable::addBelongsTo($this);
        StageTypesTable::addHasMany($this);
        UploadLogsTable::addBelongsTo($this)->setSort([UploadLogsTable::field('created') => 'ASC']);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $allowedHosts = implode(', ', TrailOResultsUrl::ALLOWED_HOSTS);
        return $validator
            ->allowEmptyString('external_url')
            ->maxLength('external_url', 255)
            ->add('external_url', 'trailOResultsUrl', [
                'rule' => fn ($url) => TrailOResultsUrl::isAllowed($url),
                'message' => 'Only results URLs from ' . $allowedHosts . ' are allowed',
            ]);
    }

    public static function load(): self
    {
        /** @var StagesTable $table */
        $table = parent::load();
        return $table;
    }

    public function findByEvent(string $stageId, string $eventId): Query
    {
        return $this->find()
            ->where([$this->_alias . '.id' => $stageId, 'event_id' => $eventId])
            ->contain(StageTypesTable::name());
    }

    public function getByEvent(string $stageId, string $eventId): Stage
    {
        /** @var Stage $res */
        $res = $this->_withLastDates($this->findByEvent($stageId, $eventId), $eventId)
            ->firstOrFail();
        return $res;
    }

    public function getWithLastDates(string $stageId, string $eventId): Stage
    {
        /** @var Stage $res */
        $res = $this->_withLastDates($this->find()->where([$this->aliasField('id') => $stageId]), $eventId)
            ->firstOrFail();
        return $res;
    }

    public function findAllInEvent(string $eventId): Query
    {
        return $this->_withLastDates($this->find()->where(['event_id' => $eventId]), $eventId)
            ->orderByAsc($this->aliasField('created'));
    }

    private function _withLastDates(Query $query, string $eventId): Query
    {
        return $query->contain(UploadLogsTable::name(), function (SelectQuery $logs) use ($eventId) {
            return UploadLogsTable::load()->keepOnlyNewestPerState($logs, $eventId);
        });
    }

    public function getOrCreateTotalsInEvent(string $eventId): Stage
    {
        /** @var Stage $stage */
        $stage = $this->find()
            ->where([
                'event_id' => $eventId,
                'stage_type_id' => StageType::TOTALS
            ])
            ->contain(StageTypesTable::name())
            ->orderByAsc(StageTypesTable::field('created'))
            ->first();
        if ($stage) {
            return $stage;
        }
        /** @var Stage $stage */
        $stage = $this->patchFromNewWithUuid(['description' => '']);
        $stage->event_id = $eventId;
        $stage->stage_type_id = StageType::TOTALS;
        $stage->stage_type = $this->StageTypes->get($stage->stage_type_id);
        /** @var Stage $stage */
        $stage = $this->saveOrFail($stage);
        return $stage;
    }

    public function getStageTypeId(string $stageId): string
    {
        /** @var Stage $stage */
        $stage = $this->get($stageId);
        return $stage->stage_type_id;
    }

    public function assertStageOfEvent(string $stageId, string $eventId): void
    {
        $liveStageOfEvent = $this->find()->where([
            $this->aliasField('id') => $stageId,
            $this->aliasField('event_id') => $eventId,
        ]);
        if ($liveStageOfEvent->count() === 0) {
            throw new ForbiddenException('The stage is not from this event');
        }
    }
}
