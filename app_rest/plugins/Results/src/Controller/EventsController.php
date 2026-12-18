<?php

declare(strict_types = 1);

namespace Results\Controller;

use App\Lib\FullBaseUrl;
use App\Lib\Rbac\Access\ChecksAccessItself;
use App\Lib\Rbac\Access\Granted;
use App\Lib\Rbac\Access\SignedIn;
use App\Lib\Rbac\Action;
use App\Lib\Validator\ValidationException;
use App\Model\Table\AssignmentsTable;
use RestApi\Lib\Helpers\PaginationHelper;
use Results\Lib\Rbac\EventDomain;
use Results\Lib\Rbac\ResultsRole;
use Results\Model\Entity\Event;
use Results\Model\Table\EventsTable;
use Results\Model\Table\TokensTable;

/**
 * @property EventsTable $Events
 */
class EventsController extends ApiController
{
    private const string DESKTOP_CLIENT_USER_AGENT = 'Java-http-client/';

    public function isPublicController(): bool
    {
        return true;
    }

    #[ChecksAccessItself('hidden events are listed only to who may read them')]
    public function getList()
    {
        $paginator = new PaginationHelper($this->request);
        $filters = $paginator->processQueryFilters();

        $userId = null;
        if ($this->_getBearer()) {
            $userId = (string)$this->getManualOauth()->verifyAuthorizationAndGetToken()->getUserId();
        }

        $query = $this->Events->findPaginatedEvents($filters, $this->authorizer(), $userId);

        $this->flatResponse = true;
        $this->return = $paginator->getReturnArray($query, FullBaseUrl::host());
    }

    #[ChecksAccessItself('a hidden event needs its event token or events:r on it')]
    protected function getData($id)
    {
        $rootEntity = 'data';
        $token = $this->_getBearer();
        $isDesktopClientAuthenticated = TokensTable::load()->isValidEventToken($id, $token);
        if ($token) {
            if ($isDesktopClientAuthenticated) {
                $rootEntity = 'event';
            } else {
                $this->getManualOauth()->verifyAuthorizationAndGetToken();
            }
        }
        $this->flatResponse = true;
        /** @var Event $res */
        $res = $this->Events->getEventWithRelations($id);
        if (!$isDesktopClientAuthenticated && $res->is_hidden === true) {
            $this->_getAuthorizedEvent($id, Action::READ);
        }
        if ($isDesktopClientAuthenticated) {
            $res = $res->getVerySimplified();
        } elseif ($this->_isRequestedByTheDesktopClient()) {
            $res->shapedForTheDesktopClient();
        }
        $this->return = [
            $rootEntity => $res
        ];
    }

    private function _isRequestedByTheDesktopClient(): bool
    {
        return str_starts_with($this->getRequest()->getHeaderLine('User-Agent'), self::DESKTOP_CLIENT_USER_AGENT);
    }

    private function _getBearer(): ?string
    {
        $auth = $this->getRequest()->getHeader('Authorization')[0] ?? null;
        if (!$auth) {
            return null;
        }
        return substr($auth, strlen('Bearer '));
    }

    #[SignedIn]
    protected function addNew($data)
    {
        $userId = $this->getManualOauth()->verifyAuthorizationAndGetToken()->getUserId();
        /** @var Event $event */
        $event = $this->Events->patchFromNewValidatingFederation($data);
        if ($event->getErrors()) {
            throw new ValidationException($event, 400);
        }
        $event->users = [$this->Events->Users->get($userId)];
        $this->return = $this->Events->getConnection()->transactional(function () use ($event, $userId) {
            $saved = $this->Events->saveOrFail($event, ['associated' => true]);
            AssignmentsTable::load()->assign($userId, ResultsRole::EVENT_MANAGER, EventDomain::of($saved->id), false);
            return $saved;
        });
    }

    #[Granted(EventsTable::AUTHORIZATION_OBJECT)]
    protected function edit($id, $data)
    {
        $event = $this->Events->patchEntity($this->Events->get($id), $data);
        $saved = $this->Events->saveOrFail($event);
        $this->return = $this->Events->get($saved->id);
    }

    #[Granted(EventsTable::AUTHORIZATION_OBJECT)]
    protected function delete($id)
    {
        $this->Events->softDelete($this->Events->get($id)->id);
        $this->return = false;
    }

    private function _getAuthorizedEvent(string $id, string $action): Event
    {
        $userId = $this->getManualOauth()->verifyAuthorizationAndGetToken()->getUserId();
        return $this->Events->getAuthorizedEvent($id, (string)$userId, $action, $this->authorizer());
    }
}
