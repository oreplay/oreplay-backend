<?php

declare(strict_types = 1);

namespace Results\Controller;

use App\Lib\Consts\CacheGrp;
use App\Lib\Rbac\Access\Granted;
use App\Lib\Rbac\Access\PublicAccess;
use Cake\Cache\Cache;
use Cake\Http\Exception\ForbiddenException;
use Cake\I18n\FrozenTime;
use Results\Model\Entity\Stage;
use Results\Model\Entity\StageType;
use Results\Model\Table\AnswersTable;
use Results\Model\Table\ClassesTable;
use Results\Model\Table\ClubsTable;
use Results\Model\Table\ControlsTable;
use Results\Model\Table\CoursesTable;
use Results\Model\Table\EventsTable;
use Results\Model\Table\RawUploadsTable;
use Results\Model\Table\RunnerResultsTable;
use Results\Model\Table\RunnersTable;
use Results\Model\Table\SplitsTable;
use Results\Model\Table\StageOrdersTable;
use Results\Model\Table\StagesTable;
use Results\Model\Table\TeamResultsTable;
use Results\Model\Table\TeamsTable;
use Results\Model\Table\UploadLogsTable;

/**
 * @property StagesTable $Stages
 */
class StagesController extends ApiController
{
    public function isPublicController(): bool
    {
        return true;
    }

    #[PublicAccess]
    public function getList()
    {
        $eventId = $this->request->getParam('eventID');
        $this->return = $this->Stages->findAllInEvent($eventId)->all();
    }

    #[PublicAccess]
    protected function getData($id)
    {
        $eventId = $this->request->getParam('eventID');
        $this->return = $this->Stages->getByEvent($id, $eventId);
    }

    #[Granted(EventsTable::AUTHORIZATION_OBJECT, 'eventID')]
    protected function addNew($data)
    {
        $eventId = $this->_getRouteEvent()->id;
        /** @var Stage $stage */
        $stage = $this->Stages->patchFromNewWithUuid($data);
        $stage->event_id = $eventId;
        if ($data['stage_type_id'] ?? null) {
            $stageType = $data['stage_type_id'];
        } else {
            $stageType = StageType::CLASSIC;
        }
        $stage->stage_type = $this->Stages->StageTypes->get($stageType);
        $this->return = $this->Stages->saveOrFail($stage);
        RawUploadsTable::load()->hardDeleteOld(); // this should be removed when implemented in front
    }

    #[Granted(EventsTable::AUTHORIZATION_OBJECT, 'eventID')]
    protected function delete($id)
    {
        $eventId = $this->_getRouteEvent()->id;
        $this->_assertStageOfEvent($eventId, $id);
        UploadLogsTable::load()->assertResultsAreNotFinal($eventId, $id);

        $clean = $this->getRequest()->getQuery('clean');

        $tables = [
            ClubsTable::load(),
            CoursesTable::load(),
            ClassesTable::load(),
            TeamsTable::load(),
            RunnersTable::load(),
            ControlsTable::load(),
            RunnerResultsTable::load(),
            TeamResultsTable::load(),
            SplitsTable::load(),
            AnswersTable::load(),
            StageOrdersTable::load(),
        ];
        $now = new FrozenTime();
        foreach ($tables as $table) {
            $table->updateAll(['deleted' => $now], ['stage_id' => $id, 'deleted is null']);
        }

        if (!$clean) {
            $this->Stages->updateAll(['deleted' => $now], ['id' => $id, 'deleted is null']);
        }
        $this->_forgetCachesOfTheDeletedStage($id);
        $this->return = false;
        UploadLogsTable::load()->saveClearLog($eventId, $id);
    }

    private function _forgetCachesOfTheDeletedStage(string $stageId): void
    {
        Cache::clearGroup(CacheGrp::UPLOAD_ENTITIES_GROUP, CacheGrp::UPLOAD);
        StageOrdersTable::load()->deleteCache($stageId);
    }

    #[Granted(EventsTable::AUTHORIZATION_OBJECT, 'eventID')]
    protected function edit($id, $data)
    {
        $eventId = $this->_getRouteEvent()->id;
        $this->_assertStageOfEvent($eventId, $id);

        $stage =$this->Stages->get($id);
        $stage = $this->Stages->patchEntity($stage, $data);
        $hasState = array_key_exists('state_end', $data);
        $makesResultsProvisional = $hasState && !$this->_isStateEnd($data);
        if (!$makesResultsProvisional) {
            $this->Stages->UploadLogs->assertResultsAreNotFinal($eventId, $id);
        }
        $saved = $this->Stages->saveOrFail($stage);
        if ($hasState) {
            if ($this->_isStateEnd($data)) {
                $this->Stages->UploadLogs->saveStateEnded($eventId, $id);
            } else {
                $this->Stages->UploadLogs->deleteStateEnded($eventId, $id);
            }
        }
        $this->return = $this->Stages->getWithLastDates($saved->id, $eventId);
    }

    private function _isStateEnd(array $data): bool
    {
        return filter_var($data['state_end'], FILTER_VALIDATE_BOOLEAN);
    }

    private function _assertStageOfEvent(string $eventId, string $stageId): void
    {
        $stage = $this->Stages->find()->where(['id' => $stageId, 'event_id' => $eventId])->first();
        if (!$stage) {
            throw new ForbiddenException('The stage is not from this event');
        }
    }
}
