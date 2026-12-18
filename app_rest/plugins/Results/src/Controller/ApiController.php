<?php

declare(strict_types = 1);

namespace Results\Controller;

use App\Controller\ApiController as BaseController;
use Results\Model\Entity\Event;
use Results\Model\Table\EventsTable;

abstract class ApiController extends BaseController
{
    protected function _getRouteEvent(): Event
    {
        return EventsTable::load()->get($this->request->getParam('eventID'));
    }
}
