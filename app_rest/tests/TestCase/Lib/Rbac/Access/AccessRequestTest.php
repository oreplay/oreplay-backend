<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Lib\Rbac\Access;

use App\Lib\Rbac\Access\AccessRequest;
use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class AccessRequestTest extends TestCase
{
    public static function authorizationHeaders(): array
    {
        return [
            'canonical scheme' => ['Bearer abc', 'abc'],
            'lower-case scheme' => ['bearer abc', 'abc'],
            'upper-case scheme' => ['BEARER abc', 'abc'],
            'another scheme' => ['Basic abc', null],
            'no header' => ['', null],
        ];
    }

    #[DataProvider('authorizationHeaders')]
    public function testBearerTokenReadsTheSchemeInAnyCase(string $header, ?string $token): void
    {
        $request = new ServerRequest(['environment' => ['HTTP_AUTHORIZATION' => $header]]);

        $this->assertSame($token, AccessRequest::bearerTokenOf($request));
    }
}
