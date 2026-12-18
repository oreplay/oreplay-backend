<?php

declare(strict_types = 1);

namespace Results\Controller;

use App\Lib\Rbac\Access\PublicAccess;
use Results\Model\Table\ClassesTable;

class StageClassesController extends ApiController
{
    private ClassesTable $Classes;

    public function isPublicController(): bool
    {
        return true;
    }

    public function initialize(): void
    {
        parent::initialize();
        $this->Classes = ClassesTable::load();
    }

    #[PublicAccess]
    protected function getList()
    {
        $eventId = $this->request->getParam('eventID');
        $stageId = $this->request->getParam('stageID');
        $this->return = $this->Classes->getByStageWithRadios($eventId, $stageId);
    }
}
