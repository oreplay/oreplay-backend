<?php

declare(strict_types = 1);

namespace Results\Test\TestCase\Lib\Rbac\Access;

use App\Test\TestCase\Lib\Rbac\Access\EnforcesAccessRules;
use App\Test\TestCase\Lib\Rbac\Access\RecordingAuthorizer;
use Cake\Http\Exception\ForbiddenException;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RestApi\Lib\Exception\DetailedException;
use Results\Lib\Rbac\Access\EventSecret;
use Results\Model\Entity\Event;
use Results\Test\Fixture\EventsFixture;
use Results\Test\Fixture\FederationsFixture;
use Results\Test\Fixture\OrganizersFixture;
use Results\Test\Fixture\TokensFixture;

class EventCredentialsTest extends TestCase
{
    use EnforcesAccessRules;

    protected array $fixtures = [
        FederationsFixture::LOAD,
        OrganizersFixture::LOAD,
        EventsFixture::LOAD,
        TokensFixture::LOAD,
    ];

    public function setUp(): void
    {
        parent::setUp();
        $this->authorizer = new RecordingAuthorizer();
    }

    public function testEventTokenAcceptsATokenOfTheEventInTheRoute(): void
    {
        $this->_postWithBearer(Event::FIRST_EVENT, 'Bearer ' . TokensFixture::FIRST_TOKEN);

        $this->assertSame([], $this->authorizer->asked, 'an event token is checked without any role');
    }

    public static function refusedBearers(): array
    {
        return [
            'no authorization header' => [Event::FIRST_EVENT, ''],
            'an expired token' => [Event::FIRST_EVENT, 'Bearer ' . TokensFixture::EXPIRED_TOKEN],
            'a token of another event' => [EventsFixture::EVENT_TODAY, 'Bearer ' . TokensFixture::FIRST_TOKEN],
            'a token sent without the bearer scheme' => [Event::FIRST_EVENT, TokensFixture::FIRST_TOKEN],
        ];
    }

    #[DataProvider('refusedBearers')]
    public function testEventTokenRefusesAnyOtherBearer(string $eventId, string $authorization): void
    {
        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage('Invalid Bearer token');
        $this->_postWithBearer($eventId, $authorization);
    }

    public function testEventSecretAcceptsTheEventIdFollowedByAValidToken(): void
    {
        $this->_listWithSecret(Event::FIRST_EVENT . TokensFixture::FIRST_TOKEN);

        $this->assertSame([], $this->authorizer->asked, 'an event secret is checked without any role');
    }

    public function testEventSecretRefusesAnExpiredToken(): void
    {
        $secret = Event::FIRST_EVENT . TokensFixture::EXPIRED_TOKEN;

        $this->expectException(DetailedException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('Invalid event secret ' . $secret);
        $this->_listWithSecret($secret);
    }

    public function testEventSecretRefusesATokenOfAnotherEvent(): void
    {
        $this->expectException(DetailedException::class);
        $this->_listWithSecret(EventsFixture::EVENT_TODAY . TokensFixture::FIRST_TOKEN);
    }

    public function testEventIdInASecretIsItsLeadingUuid(): void
    {
        $this->assertSame(Event::FIRST_EVENT, EventSecret::eventIdIn(Event::FIRST_EVENT . TokensFixture::FIRST_TOKEN));
    }

    private function _postWithBearer(string $eventId, string $authorization): void
    {
        $headers = $authorization === '' ? [] : ['HTTP_AUTHORIZATION' => $authorization];
        $this->_enforce(
            EventCredentialsController::class,
            'addNew',
            'POST',
            null,
            ['eventID' => $eventId],
            authenticates: false,
            requestConfig: ['environment' => $headers]
        );
    }

    private function _listWithSecret(string $secret): void
    {
        $this->_enforce(
            EventCredentialsController::class,
            'getList',
            'GET',
            null,
            ['eventID' => $secret],
            authenticates: false
        );
    }
}
