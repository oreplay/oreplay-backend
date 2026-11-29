<?php

declare(strict_types = 1);

namespace Results\Lib;

use Cake\Datasource\ResultSetInterface;
use Results\Model\Entity\ParticipantResultsEntity;

class StorageHelper
{
    private ?array $_existingData = null;
    private string $_foreignKey;

    public function __construct(string $foreignKey)
    {
        $this->_foreignKey = $foreignKey;
    }

    public function isLoaded(): bool
    {
        return $this->_existingData !== null;
    }

    public function setExistingData(ResultSetInterface $existingRunnerResults): void
    {
        $this->_existingData = [];
        foreach ($existingRunnerResults as $runnerResult) {
            $this->_existingData[$runnerResult[$this->_foreignKey]][] = $runnerResult;
        }
    }

    /**
     * @param string $id
     * @return ParticipantResultsEntity[]
     */
    private function _getExistingDataById(string $id): array
    {
        return $this->_existingData[$id] ?? [];
    }

    /**
     * @return ParticipantResultsEntity[]
     */
    public function getAllExistingDataForThisId(string $id): array
    {
        return $this->_getExistingDataById($id);
    }

    public function moveToLeg(string $id, mixed $fromLeg, int $toLeg): void
    {
        foreach ($this->_getExistingDataById($id) as $participantResult) {
            if ($participantResult->leg_number == $fromLeg) {
                $participantResult->leg_number = $toLeg;
            }
        }
    }

    public function getExistingDbDataForThisId(string $id, $dataToSave): array
    {
        $toRet = [];
        $resForRunner = $this->_getExistingDataById($id);
        foreach ($resForRunner as $participantResult) {
            if ($participantResult->isSameResult($dataToSave)) {
                $toRet[] = $participantResult;
            }
        }
        return $toRet;
    }
}
