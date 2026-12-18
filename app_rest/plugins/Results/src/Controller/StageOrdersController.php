<?php

declare(strict_types = 1);

namespace Results\Controller;

use App\Lib\Rbac\Access\AnyOf;
use App\Lib\Rbac\Access\Granted;
use Cake\Http\Exception\ForbiddenException;
use Rankings\Lib\Rbac\Access\GrantedOnRankingOfStage;
use Results\Model\Entity\StageOrder;
use Results\Model\Table\EventsTable;
use Results\Model\Table\StagesTable;

/**
 * @property \Results\Model\Table\StageOrdersTable $StageOrders
 */
class StageOrdersController extends ApiController
{
    #[AnyOf(new Granted(EventsTable::AUTHORIZATION_OBJECT, 'eventID'), new GrantedOnRankingOfStage())]
    protected function getList()
    {
        $eventId = $this->_getRouteEvent()->id;
        $stageId = $this->request->getParam('stageID');
        $this->_assertStageOfEvent($eventId, $stageId);

        $this->StageOrders->deleteCache($stageId);
        $this->return = $this->StageOrders->getAllInStage($stageId)
            ->sortBy('stage_order', SORT_ASC)
            ->map(function (StageOrder $stageOrder) {
                return $stageOrder->toArrayManagement();
            })
            ->toList();
    }

    #[AnyOf(new Granted(EventsTable::AUTHORIZATION_OBJECT, 'eventID'), new GrantedOnRankingOfStage())]
    protected function addNew($data)
    {
        $eventId = $this->_getRouteEvent()->id;
        $stageId = $this->request->getParam('stageID');
        $this->_assertStageOfEvent($eventId, $stageId);

        $stageOrder = $this->StageOrders->createInStage($data, $eventId, $stageId);
        $this->return = $this->StageOrders->get($stageOrder->id)->toArrayManagement();
    }

    #[AnyOf(new Granted(EventsTable::AUTHORIZATION_OBJECT, 'eventID'), new GrantedOnRankingOfStage())]
    protected function edit($id, $data)
    {
        $eventId = $this->_getRouteEvent()->id;
        $stageId = $this->request->getParam('stageID');
        $this->_assertStageOfEvent($eventId, $stageId);

        /** @var StageOrder $stageOrder */
        $stageOrder = $this->StageOrders->find()
            ->where(['id' => $id, 'stage_id' => $stageId])
            ->firstOrFail();
        $stageOrder = $this->StageOrders->patchEntity($stageOrder, $data, [
            'accessibleFields' => $this->_editableOriginalIds($stageOrder),
        ]);
        $saved = $this->StageOrders->saveOrFail($stageOrder);
        $this->StageOrders->deleteCache($stageId);
        $this->return = $this->StageOrders->get($saved->id)->toArrayManagement();
    }

    #[AnyOf(new Granted(EventsTable::AUTHORIZATION_OBJECT, 'eventID'), new GrantedOnRankingOfStage())]
    protected function delete($id)
    {
        $eventId = $this->_getRouteEvent()->id;
        $stageId = $this->request->getParam('stageID');
        $this->_assertStageOfEvent($eventId, $stageId);

        /** @var StageOrder $stageOrder */
        $stageOrder = $this->StageOrders->find()
            ->where(['id' => $id, 'stage_id' => $stageId])
            ->firstOrFail();
        $this->StageOrders->softDeleteWithComputedResults($stageOrder);
        $this->return = false;
    }

    private function _editableOriginalIds(StageOrder $stageOrder): array
    {
        return [
            'original_event_id' => $stageOrder->original_event_id === null,
            'original_stage_id' => $stageOrder->original_stage_id === null,
        ];
    }

    private function _assertStageOfEvent(string $eventId, string $stageId): void
    {
        $stage = StagesTable::load()->find()->where(['id' => $stageId, 'event_id' => $eventId])->first();
        if (!$stage) {
            throw new ForbiddenException('The stage is not from this event');
        }
    }
}
