<?php

declare(strict_types = 1);

namespace Results\Model\Entity;

interface ParticipantResultsEntity
{
    public const array FIELDS_A_DOWNLOAD_REPLACES = [
        'start_time',
        'finish_time',
        'position',
        'status_code',
        'time_seconds',
        'time_behind',
        'time_adjusted',
        'time_penalty',
        'time_bonus',
        'time_neutralization',
        'points_final',
        'points_adjusted',
        'points_penalty',
        'points_bonus',
    ];

    public function getId(): string;
    public function getSplitsForeignKey(): string;
    public function isSameResult(RunnerResult $runnerResultToSave): bool;
    public function hasSameSplits(array $compareArray): bool;
    public function setHash(array $resultData);
    public function addSplit(Split $split);
}
