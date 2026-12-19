<?php

declare(strict_types = 1);

namespace Results\Controller;

use App\Lib\Rbac\Access\ChecksAccessItself;
use Results\Model\Entity\ClassEntity;

class ResultsByClassController extends ResultsController
{
    #[ChecksAccessItself('removing a runner from a ranking needs rankings:f')]
    public function getList()
    {
        $eventId = $this->request->getParam('eventID');
        $stageId = $this->request->getParam('stageID');
        $filters = $this->request->getQueryParams();
        $classes = $this->Runners->Classes->getAllInStage($eventId, $stageId);
        $toRet = [];
        /** @var ClassEntity $class */
        foreach ($classes as $class) {
            $filters['class_id'] = $class->id;
            $toRet[$class->short_name] = $this->_getResults($eventId, $stageId, $filters);
        }
        $results = $this->_parseOutput($toRet, $filters);
        $this->return = $this->_withLastDates($results, $eventId, $stageId);
    }
}
