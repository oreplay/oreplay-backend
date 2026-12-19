<?php

declare(strict_types = 1);

namespace Rankings\Test\TestCase\Lib\Rbac\Access;

use Rankings\Lib\Rbac\Access\InternalRankingSecret;
use RestApi\Controller\RestApiController;

abstract class InternalCallController extends RestApiController
{
    #[InternalRankingSecret]
    protected function addNew($data)
    {
    }
}
