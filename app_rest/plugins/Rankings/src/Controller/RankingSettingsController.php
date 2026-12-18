<?php

declare(strict_types = 1);

namespace Rankings\Controller;

use App\Lib\FullBaseUrl;
use App\Lib\Rbac\Access\Granted;
use App\Lib\Rbac\Access\GrantedOnCollection;
use App\Lib\Rbac\Action;
use App\Lib\Validator\ValidationException;
use App\Model\Table\AssignmentsTable;
use Cake\Http\Exception\ForbiddenException;
use Rankings\Lib\Rbac\RankingDomain;
use Rankings\Lib\Rbac\RankingsRole;
use Rankings\Model\Entity\Ranking;
use Rankings\Model\Table\RankingsTable;
use RestApi\Lib\Helpers\PaginationHelper;
use Results\Controller\ApiController;
use Results\Model\Table\EventsTable;
use Results\Model\Table\StagesTable;

class RankingSettingsController extends ApiController
{
    private RankingsTable $Rankings;

    public function isPublicController(): bool
    {
        return false;
    }

    public function initialize(): void
    {
        parent::initialize();
        $this->Rankings = RankingsTable::load();
    }

    #[GrantedOnCollection(RankingsTable::AUTHORIZATION_OBJECT, Action::EDIT)]
    protected function getList()
    {
        $paginator = new PaginationHelper($this->request);
        $editable = $this->authorizer()->reach(
            (string)$this->OAuthServer->getUserID(),
            RankingsTable::AUTHORIZATION_OBJECT,
            Action::EDIT
        );
        $query = $this->Rankings->findWithin($editable)->orderByDesc('created');

        $this->flatResponse = true;
        $this->return = $paginator->getReturnArray($query, FullBaseUrl::host());
    }

    #[Granted(RankingsTable::AUTHORIZATION_OBJECT)]
    protected function getData($id)
    {
        $this->return = $this->Rankings->get($id);
    }

    #[GrantedOnCollection(RankingsTable::AUTHORIZATION_OBJECT)]
    protected function addNew($data)
    {
        $ranking = $this->Rankings->patchFromNewWithUuid($data);
        $creatorId = (string)$this->OAuthServer->getUserID();
        if ($ranking->event_id !== null && $ranking->stage_id !== null) {
            $this->_assertMayWriteIntoStage($creatorId, $ranking->event_id, $ranking->stage_id);
        }
        $this->return = $this->Rankings->getConnection()->transactional(function () use ($ranking, $creatorId) {
            $saved = $this->_saveOrRefuse($ranking);
            $newRanking = RankingDomain::of($saved->id);
            AssignmentsTable::load()->assign($creatorId, RankingsRole::RANKING_MANAGER, $newRanking, false);
            return $saved;
        });
    }

    #[Granted(RankingsTable::AUTHORIZATION_OBJECT)]
    protected function edit($id, $data)
    {
        /** @var Ranking $ranking */
        $ranking = $this->Rankings->get($id);
        $oldEventId = $ranking->getEventId();
        $oldStageId = $ranking->getStageId();
        unset($data['id']);
        $ranking = $this->Rankings->patchEntity($ranking, $data);
        $linksAnotherStage = $ranking->event_id !== $oldEventId || $ranking->stage_id !== $oldStageId;
        if ($linksAnotherStage && $ranking->event_id !== null && $ranking->stage_id !== null) {
            $userId = (string)$this->OAuthServer->getUserID();
            $this->_assertMayWriteIntoStage($userId, $ranking->event_id, $ranking->stage_id);
        }
        $saved = $this->_saveOrRefuse($ranking);
        $this->Rankings->deleteCache($id);
        $this->Rankings->deleteCacheByStage($oldStageId);
        $this->Rankings->deleteCacheByStage($saved->getStageId());
        $this->return = $this->Rankings->get($saved->id);
    }

    #[Granted(RankingsTable::AUTHORIZATION_OBJECT)]
    protected function put($id, $data)
    {
        $this->edit($id, $data);
    }

    #[Granted(RankingsTable::AUTHORIZATION_OBJECT)]
    protected function delete($id)
    {
        /** @var Ranking $ranking */
        $ranking = $this->Rankings->get($id);
        $this->Rankings->softDelete($id);
        $this->Rankings->deleteCache($id);
        $this->Rankings->deleteCacheByStage($ranking->getStageId());
        $this->return = false;
    }

    private function _saveOrRefuse(Ranking $ranking): Ranking
    {
        /** @var Ranking|false $saved */
        $saved = $this->Rankings->save($ranking);
        if (!$saved) {
            throw new ValidationException($ranking, 400);
        }
        return $saved;
    }

    private function _assertMayWriteIntoStage(string $userId, string $eventId, string $stageId): void
    {
        EventsTable::load()->getAuthorizedEvent($eventId, $userId, Action::FULL, $this->authorizer());
        if (!StagesTable::load()->exists(['id' => $stageId, 'event_id' => $eventId])) {
            throw new ForbiddenException('The stage is not from this event');
        }
    }
}
