<?php

declare(strict_types = 1);

namespace Results\Model\Entity;

use Cake\I18n\FrozenTime;
use Results\Lib\Consts\UploadTypes;
use Results\Lib\UploadHelper;

trait ResultTraitMatcher
{
    public function getId(): string
    {
        return $this->id;
    }

    public function isSameResult(ParticipantResultsEntity $runnerResultToSave): bool
    {
        if ($runnerResultToSave->stage_order && $this->stage_order != $runnerResultToSave->stage_order) {
            return false;
        }
        if ($runnerResultToSave->leg_number && $this->leg_number != $runnerResultToSave->leg_number) {
            return false;
        }
        if ($this->result_type_id != $runnerResultToSave->result_type->id) {
            return false;
        }
        return true;
    }

    public function isIntermediates(): bool
    {
        return $this->upload_type === UploadTypes::INTERMEDIATES;
    }

    public function isSplits(): bool
    {
        return $this->upload_type === UploadTypes::SPLITS;
    }

    public function isDownload(): bool
    {
        return in_array($this->upload_type, [UploadTypes::SPLITS, UploadTypes::FINISH_TIMES], true);
    }

    public function addOnlyPunchesTo(TeamResult | RunnerResult $download): static
    {
        foreach (ParticipantResultsEntity::FIELDS_A_DOWNLOAD_REPLACES as $field) {
            $this->unset($field);
        }
        $this->upload_type = $download->upload_type;
        return $this;
    }

    public function setIDsToUpdate(TeamResult | RunnerResult $oldResult): static
    {
        $this->id = $oldResult->id;
        if ($this->_keepsTheStoredCourse($oldResult)) {
            $this->_carryOverSplitsHash($oldResult);
        }
        return $this;
    }

    private function _keepsTheStoredCourse(TeamResult | RunnerResult $oldResult): bool
    {
        return ($this->course_id ?? null) === ($oldResult->course_id ?? null);
    }

    private function _carryOverSplitsHash(TeamResult | RunnerResult $oldResult): void
    {
        $this->upload_hash = $oldResult->upload_hash;
        $this->setDirty('upload_hash');
    }

    public function setHash(array $resultData)
    {
        $hash = UploadHelper::md5Encode($resultData);
        $this->_fields['upload_hash'] = $hash;
        $this->setDirty('upload_hash');
    }

    public function hasSameSplits(array $compareArray): bool
    {
        $uploadHash = UploadHelper::md5Encode($compareArray);
        $existingHash = $this->_fields['upload_hash'] ?? 'hash_run_res_does_not_exist';
        return $existingHash == $uploadHash;
    }

    public function addSplit(Split $split)
    {
        if (!($this->_fields['splits'] ?? null)) {
            $this->replaceSplits([]);
        }
        $this->setDirty('splits');
        $this->_fields['splits'][] = $split;
    }

    public function setSoftDeleted(): void
    {
        $this->deleted = new FrozenTime();
    }
}
