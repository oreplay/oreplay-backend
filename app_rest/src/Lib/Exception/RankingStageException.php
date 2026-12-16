<?php

declare(strict_types = 1);

namespace App\Lib\Exception;

use RestApi\Lib\Exception\DetailedException;

class RankingStageException extends DetailedException
{
    protected int $_defaultCode = 409;

    public function __construct()
    {
        parent::__construct('This stage holds a ranking, which is calculated from other stages and takes no uploads');
    }
}
