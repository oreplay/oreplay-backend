<?php

declare(strict_types = 1);

namespace Rankings\Test\TestCase\Lib\Rbac\Access;

use App\Test\TestCase\Lib\Rbac\Access\EnforcesAccessRules;
use App\Test\TestCase\Lib\Rbac\Access\RecordingAuthorizer;
use Cake\Http\Exception\ForbiddenException;
use Cake\TestSuite\TestCase;
use Rankings\Lib\Rbac\Access\InternalRankingSecret;

class InternalRankingSecretTest extends TestCase
{
    use EnforcesAccessRules;

    public function setUp(): void
    {
        parent::setUp();
        $this->authorizer = new RecordingAuthorizer();
    }

    public function testAcceptsABodyCarryingTheInternalSecret(): void
    {
        $this->_postSecret([InternalRankingSecret::FIELD => InternalRankingSecret::value()]);

        $this->assertSame([], $this->authorizer->asked, 'the internal call is trusted without any role');
    }

    public function testRefusesAnyOtherSecret(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('Invalid internal ranking secret');
        $this->_postSecret([InternalRankingSecret::FIELD => 'auth']);
    }

    public function testRefusesABodyWithoutSecret(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->_postSecret([]);
    }

    private function _postSecret(array $body): void
    {
        $this->_enforce(
            InternalCallController::class,
            'addNew',
            'POST',
            null,
            authenticates: false,
            requestConfig: ['post' => $body]
        );
    }
}
