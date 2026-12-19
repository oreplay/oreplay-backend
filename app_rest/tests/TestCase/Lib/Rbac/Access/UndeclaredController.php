<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Lib\Rbac\Access;

use RestApi\Controller\RestApiController;

abstract class UndeclaredController extends RestApiController
{
    protected function getList()
    {
    }
}
