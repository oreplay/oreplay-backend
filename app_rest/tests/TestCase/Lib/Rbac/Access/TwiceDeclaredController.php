<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Lib\Rbac\Access;

use App\Lib\Rbac\Access\PublicAccess;
use App\Lib\Rbac\Access\SignedIn;
use RestApi\Controller\RestApiController;

abstract class TwiceDeclaredController extends RestApiController
{
    #[PublicAccess]
    #[SignedIn]
    protected function getList()
    {
    }
}
