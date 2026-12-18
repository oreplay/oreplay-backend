<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Lib\Rbac\Access;

use App\Lib\Rbac\Authorizer;
use App\Lib\Rbac\Domain;

class RecordingAuthorizer extends Authorizer
{
    /** @var string[] */
    public array $asked = [];

    public function authorize(string $userId, Domain $domain, string $object, string $action): void
    {
        $this->asked[] = "$userId $domain $object:$action";
    }
}
