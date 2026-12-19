<?php

declare(strict_types = 1);

namespace Results\Test\TestCase\Lib\Rbac\Access;

use RestApi\Controller\RestApiController;
use Results\Lib\Rbac\Access\EventSecret;
use Results\Lib\Rbac\Access\EventToken;

abstract class EventCredentialsController extends RestApiController
{
    #[EventToken]
    protected function addNew($data)
    {
    }

    #[EventSecret]
    protected function getList()
    {
    }
}
