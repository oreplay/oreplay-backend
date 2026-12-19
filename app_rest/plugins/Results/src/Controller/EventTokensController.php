<?php

declare(strict_types = 1);

namespace Results\Controller;

use App\Lib\Rbac\Access\Granted;
use App\Lib\Rbac\Action;
use Cake\Http\Exception\BadRequestException;
use Results\Model\Table\EventsTable;
use Results\Model\Table\TokensTable;

class EventTokensController extends ApiController
{
    private TokensTable $EventTokens;

    public function initialize(): void
    {
        parent::initialize();
        $this->EventTokens = TokensTable::load();
    }

    #[Granted(EventsTable::AUTHORIZATION_OBJECT, 'eventID', Action::FULL)]
    protected function addNew($data)
    {
        $event = $this->_getRouteEvent();
        $expires = $data['expires'] ?? null;
        if (!$expires) {
            throw new BadRequestException('Expires is mandatory');
        }
        $this->return = $this->EventTokens->createTokenForEvent($event->id, $data);
    }

    #[Granted(EventsTable::AUTHORIZATION_OBJECT, 'eventID', Action::FULL)]
    protected function getList()
    {
        $event = $this->_getRouteEvent();
        $this->return = $this->EventTokens->findTokensForEvent($event->id)->all();
    }

    #[Granted(EventsTable::AUTHORIZATION_OBJECT, 'eventID', Action::FULL)]
    protected function delete($id)
    {
        $event = $this->_getRouteEvent();
        $this->log('Token deleted: ' . $id . ' in event ' . $event->id);
        $this->EventTokens->expireTokenForEvent($id, $event->id);
        $this->return = false;
    }
}
