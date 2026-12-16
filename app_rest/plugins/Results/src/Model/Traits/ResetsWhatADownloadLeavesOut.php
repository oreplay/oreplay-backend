<?php

declare(strict_types = 1);

namespace Results\Model\Traits;

use Cake\Database\TypeFactory;
use Results\Model\Entity\ParticipantResultsEntity;
use Results\Model\Entity\RunnerResult;
use Results\Model\Entity\TeamResult;

trait ResetsWhatADownloadLeavesOut
{
    private ?array $_cachedResetValues = null;

    public function defaultWhatTheDownloadLeavesOut(RunnerResult|TeamResult $result): RunnerResult|TeamResult
    {
        foreach ($this->_valuesADownloadResetsTo() as $field => $columnDefault) {
            if (!$result->has($field)) {
                $result->set($field, $columnDefault);
            }
        }
        return $result;
    }

    private function _valuesADownloadResetsTo(): array
    {
        if ($this->_cachedResetValues === null) {
            $schema = $this->getSchema();
            $driver = $this->getConnection()->getDriver();
            $this->_cachedResetValues = [];
            foreach (ParticipantResultsEntity::FIELDS_A_DOWNLOAD_REPLACES as $field) {
                $this->_cachedResetValues[$field] = TypeFactory::build($schema->getColumnType($field))
                    ->toPHP($schema->getColumn($field)['default'] ?? null, $driver);
            }
        }
        return $this->_cachedResetValues;
    }
}
