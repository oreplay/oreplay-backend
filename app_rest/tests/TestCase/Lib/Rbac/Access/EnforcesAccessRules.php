<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Lib\Rbac\Access;

use App\Lib\Rbac\Access\AccessGuard;
use App\Lib\Rbac\Access\AccessRequest;
use Cake\Http\Exception\UnauthorizedException;
use Cake\Http\ServerRequest;

trait EnforcesAccessRules
{
    private const string USER = 'user-1';

    private RecordingAuthorizer $authorizer;

    private function _enforce(
        string $controller,
        string $handler,
        string $method,
        ?string $id,
        array $params = [],
        bool $authenticates = true,
        array $requestConfig = []
    ): void {
        $config = array_merge_recursive(
            ['environment' => ['REQUEST_METHOD' => $method], 'params' => $params],
            $requestConfig
        );
        $authenticate = function () use ($authenticates): string {
            if (!$authenticates) {
                throw new UnauthorizedException('No token');
            }
            return self::USER;
        };
        $request = new AccessRequest(new ServerRequest($config), $id, $authenticate);
        AccessGuard::enforce($controller, $handler, $request, $this->authorizer);
    }
}
