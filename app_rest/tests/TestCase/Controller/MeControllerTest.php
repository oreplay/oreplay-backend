<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Controller;

use App\Controller\ApiController;
use App\Test\Fixture\AssignmentsFixture;
use App\Test\Fixture\OauthAccessTokensFixture;
use App\Test\Fixture\OauthClientsFixture;
use App\Test\Fixture\UsersFixture;

class MeControllerTest extends ApiCommonErrorsTest
{
    public array $fixtures = [
        OauthClientsFixture::LOAD,
        OauthAccessTokensFixture::LOAD,
        UsersFixture::LOAD,
        AssignmentsFixture::LOAD,
    ];

    protected function _getEndpoint(): string
    {
        return ApiController::ROUTE_PREFIX . '/me/';
    }

    public function setUp(): void
    {
        parent::setUp();
        $this->clearUserCache();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
    }

    public function testGetList_shouldGetUserAuthenticatedWithCookie()
    {
        $this->get(ApiController::ROUTE_PREFIX . '/me');

        $expected = [
            'data' => [
                '_c' => 'User',
                'id' => '8186ef35-e8c1-4e5c-bcc4-42bb362f050b',
                'email' => 'admin@example.com',
                'first_name' => 'My Name',
                'last_name' => 'My Surname',
                'scope' => '*',
                'created' => '2021-01-18T10:39:23.000+00:00',
                'modified' => '2021-01-18T10:41:31.000+00:00',
            ]
        ];
        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals($expected, $bodyDecoded);
        $headers = $this->_response->getHeaders();
        $expectedHeaders = [
            'Content-Type' => ['application/json'],
            'Access-Control-Allow-Origin' => ['http://dev.example.com'],
            'Access-Control-Allow-Credentials' => ['true'],
        ];
        $this->assertEquals($expectedHeaders, $headers);
    }

    public function testGetList_nonAdmin_hasEmptyScope()
    {
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $this->get(ApiController::ROUTE_PREFIX . '/me');

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertSame('', $bodyDecoded['data']['scope']);
    }
}
