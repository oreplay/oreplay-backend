<?php

declare(strict_types = 1);

namespace Results\Test\TestCase\Controller;

use App\Controller\ApiController;
use App\Lib\Rbac\Action;
use App\Lib\Rbac\Authorizer;
use App\Lib\Rbac\CoreRole;
use App\Lib\Rbac\Domain;
use App\Model\Table\AssignmentsTable;
use App\Test\Fixture\AssignmentsFixture;
use App\Test\Fixture\OauthAccessTokensFixture;
use App\Test\Fixture\UsersFixture;
use App\Test\TestCase\Controller\ApiCommonErrorsTest;
use DateTime;
use RestApi\Model\Entity\LinkHref;
use RestApi\Model\Entity\LinkUri;
use Results\Lib\Rbac\EventDomain;
use Results\Lib\Rbac\ResultsRole;
use Results\Model\Entity\Event;
use Results\Model\Entity\Federation;
use Results\Model\Entity\Organizer;
use Results\Model\Entity\Stage;
use Results\Model\Entity\StageType;
use Results\Model\Table\EventsTable;
use Results\Model\Table\OrganizersTable;
use Results\Test\Fixture\EventsFixture;
use Results\Test\Fixture\FederationsFixture;
use Results\Test\Fixture\OrganizersFixture;
use Results\Test\Fixture\StagesFixture;
use Results\Test\Fixture\StageTypesFixture;
use Results\Test\Fixture\TokensFixture;
use Results\Test\Fixture\UploadLogsFixture;
use Results\Test\Fixture\UsersEventsFixture;

class EventsControllerTest extends ApiCommonErrorsTest
{
    private const ANOTHER_ORGANIZER = '9f1c2d3e-4a5b-4c6d-8e7f-0a1b2c3d4e5f';

    protected array $fixtures = [
        FederationsFixture::LOAD,
        OrganizersFixture::LOAD,
        EventsFixture::LOAD,
        StagesFixture::LOAD,
        OauthAccessTokensFixture::LOAD,
        UsersFixture::LOAD,
        AssignmentsFixture::LOAD,
        UsersEventsFixture::LOAD,
        TokensFixture::LOAD,
        StageTypesFixture::LOAD,
        UploadLogsFixture::LOAD,
    ];

    protected function _getEndpoint(): string
    {
        return ApiController::ROUTE_PREFIX . '/events/';
    }

    public function testGetList()
    {
        $this->get($this->_getEndpoint());

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals(4, count($bodyDecoded['data']));
        $this->assertEquals($this->_getSecondEvent(), $bodyDecoded['data'][2]);
        $this->assertEquals($this->_getFirstEvent(), $bodyDecoded['data'][3]);
    }

    public function testGetList_shouldFilterByUser()
    {
        $this->get($this->_getEndpoint() . '?user_id=' . UsersFixture::USER_ADMIN_ID);

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals(1, count($bodyDecoded['data']));
        $this->assertEquals($this->_getFirstEvent(), $bodyDecoded['data'][0]);
    }

    public function testGetList_showHidden_adminSeesHiddenEvents()
    {
        EventsTable::load()->updateAll(['is_hidden' => true], ['id' => EventsFixture::EVENT_TODAY]);

        $this->get($this->_getEndpoint() . '?show_hidden=1');

        $ids = array_column($this->assertJsonResponseOK()['data'], 'id');
        $this->assertContains(EventsFixture::EVENT_TODAY, $ids);
    }

    public function testGetList_showHidden_superadminByAssignmentSeesHiddenEvents()
    {
        $this->_assignToNonAdmin(CoreRole::SUPERADMIN, Domain::global(), true);
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        EventsTable::load()->updateAll(['is_hidden' => true], ['id' => EventsFixture::EVENT_TODAY]);

        $this->get($this->_getEndpoint() . '?show_hidden=1');

        $ids = array_column($this->assertJsonResponseOK()['data'], 'id');
        $this->assertContains(EventsFixture::EVENT_TODAY, $ids);
    }

    public function testGetList_shouldFilterByAnEventManagerFromAssignments()
    {
        $this->_assignToNonAdmin(ResultsRole::EVENT_MANAGER, EventDomain::of(EventsFixture::EVENT_TODAY), false);

        $this->get($this->_getEndpoint() . '?user_id=' . UsersFixture::USER_NON_ADMIN_ID);

        $ids = array_column($this->assertJsonResponseOK()['data'], 'id');
        $this->assertSame([EventsFixture::EVENT_TODAY], $ids);
    }

    public function testGetList_showHidden_eventManagerOnTheCollectionSeesNoHiddenEventOfOthers()
    {
        $this->_assignToNonAdmin(ResultsRole::EVENT_MANAGER, EventDomain::collection(), true);
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        EventsTable::load()->updateAll(['is_hidden' => true], ['id' => EventsFixture::EVENT_TODAY]);

        $this->get($this->_getEndpoint() . '?show_hidden=1');

        $ids = array_column($this->assertJsonResponseOK()['data'], 'id');
        $this->assertNotContains(EventsFixture::EVENT_TODAY, $ids);
    }

    public function testGetList_shouldFilterBySuperadminToTheEventsTheyManage()
    {
        $this->get($this->_getEndpoint() . '?user_id=' . UsersFixture::USER_ADMIN_ID);

        $ids = array_column($this->assertJsonResponseOK()['data'], 'id');
        $this->assertSame([Event::FIRST_EVENT], $ids);
    }

    public function testGetList_shouldFilterByAUserWithoutEventsToNoEvent()
    {
        $this->skipNextRequestInSwagger();
        $this->get($this->_getEndpoint() . '?user_id=' . UsersFixture::USER_NON_ADMIN_ID);

        $this->assertSame([], $this->assertJsonResponseOK()['data']);
    }

    private function _assignToNonAdmin(string $role, Domain $domain, bool $subtree): void
    {
        AssignmentsTable::load()->assign(UsersFixture::USER_NON_ADMIN_ID, $role, $domain, $subtree);
    }

    public function testGetList_showHidden_ignoredForNonAdminNonOwner()
    {
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        EventsTable::load()->updateAll(['is_hidden' => true], ['id' => EventsFixture::EVENT_TODAY]);

        $this->get($this->_getEndpoint() . '?show_hidden=1');

        $ids = array_column($this->assertJsonResponseOK()['data'], 'id');
        $this->assertNotContains(EventsFixture::EVENT_TODAY, $ids);
    }

    public function testGetList_showHidden_ownerSeesOwnHiddenButNotOthers()
    {
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $this->_assignToNonAdmin(ResultsRole::EVENT_MANAGER, EventDomain::of(Event::FIRST_EVENT), false);
        $events = EventsTable::load();
        $events->updateAll(['is_hidden' => true], ['id IN' => [Event::FIRST_EVENT, EventsFixture::EVENT_TODAY]]);

        $this->get($this->_getEndpoint() . '?show_hidden=1');

        $ids = array_column($this->assertJsonResponseOK()['data'], 'id');
        $this->assertContains(Event::FIRST_EVENT, $ids);
        $this->assertNotContains(EventsFixture::EVENT_TODAY, $ids);
    }

    public function testGetList_shouldFilterByDescription()
    {
        $this->get($this->_getEndpoint() . '?description=Foot-o');

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals(1, count($bodyDecoded['data']));
        $this->assertEquals($this->_getFirstEvent(), $bodyDecoded['data'][0]);
    }

    public function testGetList_paginated_NoParams()
    {
        $this->get($this->_getEndpoint() . '?page=3&limit=1');

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals(1, count($bodyDecoded['data']));
        $this->assertEquals($this->_getSecondEvent(), $bodyDecoded['data'][0]);
    }

    public function testGetList_paginated_WhenToday()
    {
        $today = (new DateTime('now'))->format('Y-m-d');
        $this->get($this->_getEndpoint() . '?when=today&show_hidden=1&initial_date:lte='
            . $today . '&final_date:gte=' . $today);

        $bodyDecoded = $this->assertJsonResponseOK();
        $expected = [
            '_c' => Event::class,
            'id' => EventsFixture::EVENT_TODAY,
            'description' => 'Today event',
            'initial_date' => $today,
            'final_date' => $today,
            'federation_id' => 'IOF',
            'organizer_id' => Organizer::ID,
            'picture' => null,
            'website' => null,
            'scope' => null,
            'location' => null,
            'country_code' => null,
            'timezone' => 'Europe/Madrid',
            'is_hidden' => false,
            'created' => '2022-03-10T10:01:00.000+00:00',
            'modified' => '2022-03-10T10:01:00.000+00:00',
            '_links' => [
                '_c' => LinkUri::class,
                'self' => [
                    '_c' => LinkHref::class,
                    'href' => 'http://dev.example.com/api/v1/events/' . EventsFixture::EVENT_TODAY,
                ]
            ],
            'organizer' => $this->_organizer(),
        ];

        $this->assertEquals($expected, $bodyDecoded['data'][0]);
    }

    public function testGetList_paginated_WhenFuture()
    {
        $this->get($this->_getEndpoint() . '?when=future');
        $tomorrow = (new DateTime('now'))->modify('+1 day')->format('Y-m-d');

        $bodyDecoded = $this->assertJsonResponseOK();
        $expected = [
            '_c' => Event::class,
            'id' => EventsFixture::EVENT_TOMORROW_RANKING,
            'description' => 'Tomorrow ranking event',
            'initial_date' => $tomorrow,
            'final_date' => $tomorrow,
            'federation_id' => 'IOF',
            'organizer_id' => Organizer::ID,
            'picture' => null,
            'website' => null,
            'scope' => null,
            'location' => null,
            'country_code' => null,
            'timezone' => 'Europe/Madrid',
            'is_hidden' => false,
            'created' => '2022-03-13T10:01:00.000+00:00',
            'modified' => '2022-03-13T10:01:00.000+00:00',
            '_links' => [
                '_c' => LinkUri::class,
                'self' => [
                    '_c' => LinkHref::class,
                    'href' => 'http://dev.example.com/api/v1/events/' . EventsFixture::EVENT_TOMORROW_RANKING,
                ]
            ],
            'organizer' => $this->_organizer(),
        ];
        $this->assertEquals($expected, $bodyDecoded['data'][0]);
    }

    public function testGetList_paginated_WhenPast()
    {
        $this->get($this->_getEndpoint() . '?when=past&page=1&limit=1');

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals($this->_getSecondEvent(), $bodyDecoded['data'][0]);
    }

    private function _firstEventAs(string $userAgent): array
    {
        $this->cleanup();
        $this->configRequest(['headers' => ['Accept' => 'application/json', 'User-Agent' => $userAgent]]);
        $this->skipNextRequestInSwagger();
        $this->get($this->_getEndpoint() . Event::FIRST_EVENT);
        return $this->assertJsonResponseOK()['data'];
    }

    private function _organizerOfTheFirstEventAs(string $userAgent): array
    {
        $organizer = $this->_firstEventAs($userAgent)['organizer'];
        unset($organizer['_c']);
        return $organizer;
    }

    private function _stagesOfTheFirstEventAs(string $userAgent): array
    {
        return $this->_firstEventAs($userAgent)['stages'];
    }

    /**
     * The desktop client connects anonymously to read the whole event, and parses it with a Jackson mapper
     * that refuses any property its model does not declare: its Organizer declares id, name, country and
     * region, as served up to 0.5.1, so the codes split out since then would stop it connecting at all.
     */
    public function testGetData_shouldServeTheDesktopClientTheOrganizerItCanRead()
    {
        $organizer = $this->_organizerOfTheFirstEventAs('Java-http-client/17.0.2');

        $this->assertEquals([
            'id' => Organizer::ID,
            'name' => Organizer::NAME,
            'country' => 'ES',
            'region' => 'ES-VC',
        ], $organizer);
    }

    /**
     * Its Stage declares only the properties served up to 0.5.1, so a property added to the stages since
     * then, such as external_url, would stop it connecting to every event.
     */
    public function testGetData_shouldServeTheDesktopClientTheStagesItCanRead()
    {
        $propertiesItsStageDeclares = [
            '_c', '_links', 'answers', 'base_date', 'base_time', 'classes', 'classes_controls', 'clubs',
            'controls', 'courses', 'description', 'event', 'id', 'order_number', 'runner_results', 'runners',
            'server_offset', 'splits', 'stage_discipline', 'stage_type', 'start', 'team_results', 'teams',
            'utc_value',
        ];

        $stages = $this->_stagesOfTheFirstEventAs('Java-http-client/17.0.2');

        $this->assertCount(2, $stages);
        foreach ($stages as $stage) {
            $this->assertEquals([], array_diff(array_keys($stage), $propertiesItsStageDeclares));
        }
        $this->assertEquals(Stage::FIRST_STAGE, $stages[0]['id']);
        $this->assertEquals('2023-11-01T10:01:00.000+00:00', $stages[0]['start']);
        $this->assertArrayHasKey('stage_type', $stages[0]);
    }

    public function testGetData_shouldServeEveryOtherCallerTheStagesWithTheirExternalUrl()
    {
        $stages = $this->_stagesOfTheFirstEventAs('Mozilla/5.0');

        $this->assertArrayHasKey('external_url', $stages[0]);
    }

    public function testGetData_shouldServeEveryOtherCallerTheOrganizerWithItsCodes()
    {
        $organizer = $this->_organizerOfTheFirstEventAs('Mozilla/5.0');

        $this->assertEquals('ES', $organizer['country_code']);
        $this->assertEquals('VC', $organizer['region_code']);
        $this->assertArrayNotHasKey('country', $organizer);
    }

    public function testGetData()
    {
        $this->cleanup();
        $this->get($this->_getEndpoint() . Event::FIRST_EVENT);

        $bodyDecoded = $this->assertJsonResponseOK();
        $expected = $this->_getFirstEvent();
        $expected['stages'] = [
            [
                '_c' => Stage::class,
                'id' => Stage::FIRST_STAGE,
                'description' => 'First stage',
                'start' => '2023-11-01T10:01:00.000+00:00',
                'external_url' => null,
                'stage_type' => [
                    '_c' => StageType::class,
                    'id' => '29d5050b-4769-4be5-ace4-7e5973f68e3c',
                    'description' => 'Foot-O, MTBO, Ski-O',
                ],
                'last_dates' => ['start_list' => '2024-01-02T10:00:05.000+00:00'] + UploadLogsFixture::NO_LAST_DATES,
                '_links' => [
                    '_c' => 'StageLinks',
                    'self' => [
                        '_c' => LinkHref::class,
                        'href' => 'http://dev.example.com/api/v1/events/8f3b542c-23b9-4790-a113-b83d476c0ad9/stages/51d63e99-5d7c-4382-a541-8567015d8eed',
                    ],
                    'results' => [
                        '_c' => LinkHref::class,
                        'href' => 'http://dev.example.com/api/v1/events/8f3b542c-23b9-4790-a113-b83d476c0ad9/stages/51d63e99-5d7c-4382-a541-8567015d8eed/results/',
                    ],
                    'classes' => [
                        '_c' => LinkHref::class,
                        'href' => 'http://dev.example.com/api/v1/events/8f3b542c-23b9-4790-a113-b83d476c0ad9/stages/51d63e99-5d7c-4382-a541-8567015d8eed/classes/',
                    ]
                ],
            ],
            [
                '_c' => Stage::class,
                'id' => StagesFixture::STAGE_FEDO_2,
                'description' => 'Second stage',
                'start' => '2023-11-01T10:02:00.000+00:00',
                'external_url' => null,
                'stage_type' => [
                    '_c' => StageType::class,
                    'id' => '29d5050b-4769-4be5-ace4-7e5973f68e3c',
                    'description' => 'Foot-O, MTBO, Ski-O',
                ],
                'last_dates' => UploadLogsFixture::NO_LAST_DATES,
                '_links' => [
                    '_c' => 'StageLinks',
                    'self' => [
                        '_c' => LinkHref::class,
                        'href' => 'http://dev.example.com/api/v1/events/8f3b542c-23b9-4790-a113-b83d476c0ad9/stages/8f45d409-72bc-4cdc-96e9-0a2c4504d964',
                    ],
                    'results' => [
                        '_c' => LinkHref::class,
                        'href' => 'http://dev.example.com/api/v1/events/8f3b542c-23b9-4790-a113-b83d476c0ad9/stages/8f45d409-72bc-4cdc-96e9-0a2c4504d964/results/',
                    ],
                    'classes' => [
                        '_c' => LinkHref::class,
                        'href' => 'http://dev.example.com/api/v1/events/8f3b542c-23b9-4790-a113-b83d476c0ad9/stages/8f45d409-72bc-4cdc-96e9-0a2c4504d964/classes/',
                    ]
                ],
            ],
        ];
        $expected['federation'] = [
            '_c' => Federation::class,
            'id' => Federation::FEDO,
            'description' => 'FEDO SICO',
        ];
        $expected['organizer'] = $this->_organizer();
        $this->assertEquals($expected, $bodyDecoded['data']);
    }

    private function _organizer(): array
    {
        return [
            '_c' => Organizer::class,
            'id' => Organizer::ID,
            'name' => Organizer::NAME,
            'country_code' => 'ES',
            'region_code' => 'VC',
            'province' => 'Valencia',
            'city' => 'Requena',
            'region' => 'Comunidad Valenciana',
        ];
    }

    private function _getFirstEvent(): array
    {
        return [
            '_c' => Event::class,
            'id' => Event::FIRST_EVENT,
            'description' => 'Test Foot-o',
            'initial_date' => '2024-01-25',
            'final_date' => '2024-01-25',
            'federation_id' => Federation::FEDO,
            'organizer_id' => Organizer::ID,
            'picture' => null,
            'website' => null,
            'scope' => null,
            'location' => null,
            'country_code' => null,
            'timezone' => 'Europe/Madrid',
            'is_hidden' => false,
            'created' => '2022-03-01T10:01:00.000+00:00',
            'modified' => '2022-03-01T10:01:00.000+00:00',
            '_links' => [
                '_c' => LinkUri::class,
                'self' => [
                    '_c' => LinkHref::class,
                    'href' => 'http://dev.example.com/api/v1/events/8f3b542c-23b9-4790-a113-b83d476c0ad9',
                ]
            ],
            'organizer' => $this->_organizer(),
        ];
    }

    private function _getSecondEvent(): array
    {
        return [
            '_c' => Event::class,
            'id' => EventsFixture::FIRST_RAID,
            'description' => 'Test Adventure Race',
            'initial_date' => '2024-01-26',
            'final_date' => '2024-01-26',
            'federation_id' => Federation::IOF,
            'organizer_id' => Organizer::ID,
            'picture' => null,
            'website' => null,
            'scope' => null,
            'location' => null,
            'country_code' => null,
            'timezone' => 'Europe/Madrid',
            'is_hidden' => false,
            'created' => '2022-03-07T10:01:00.000+00:00',
            'modified' => '2022-03-07T10:01:00.000+00:00',
            '_links' => [
                '_c' => LinkUri::class,
                'self' => [
                    '_c' => LinkHref::class,
                    'href' => 'http://dev.example.com/api/v1/events/1b10cfcc-b3f2-40bb-8dbe-8cb5d8b24c00'
                ]
            ],
            'organizer' => $this->_organizer(),
        ];
    }

    public function testGetData_shouldReturnRaid()
    {
        $this->cleanup();
        $this->get($this->_getEndpoint() . EventsFixture::FIRST_RAID);

        $bodyDecoded = $this->assertJsonResponseOK();
        $expected = $this->_getSecondEvent();
        $expected['stages'] = [
            [
                '_c' => Stage::class,
                'id' => StagesFixture::STAGE_RAID,
                'description' => 'Stage raid',
                'start' => null,
                'external_url' => null,
                'stage_type' => [
                    '_c' => StageType::class,
                    'id' => 'a30b2db1-5649-491a-b5a8-ca53e4e58461',
                    'description' => 'Raid',
                ],
                'last_dates' => UploadLogsFixture::NO_LAST_DATES,
                '_links' => [
                    '_c' => 'StageLinks',
                    'self' => [
                        '_c' => LinkHref::class,
                        'href' => 'http://dev.example.com/api/v1/events/1b10cfcc-b3f2-40bb-8dbe-8cb5d8b24c00/stages/91c54cd6-98de-441c-a71c-cda466c1abc3',
                    ],
                    'results' => [
                        '_c' => LinkHref::class,
                        'href' => 'http://dev.example.com/api/v1/events/1b10cfcc-b3f2-40bb-8dbe-8cb5d8b24c00/stages/91c54cd6-98de-441c-a71c-cda466c1abc3/results/',
                    ],
                    'classes' => [
                        '_c' => LinkHref::class,
                        'href' => 'http://dev.example.com/api/v1/events/1b10cfcc-b3f2-40bb-8dbe-8cb5d8b24c00/stages/91c54cd6-98de-441c-a71c-cda466c1abc3/classes/',
                    ]
                ],
            ],
        ];
        $expected['federation'] = [
            '_c' => Federation::class,
            'id' => Federation::IOF,
            'description' => 'IOF OEVENTOR',
        ];
        $expected['organizer'] = $this->_organizer();
        $this->assertEquals($expected, $bodyDecoded['data']);
    }

    public function testGetData_authenticatedAsDesktopClient()
    {
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(TokensFixture::FIRST_TOKEN);
        $this->get($this->_getEndpoint() . Event::FIRST_EVENT);

        $bodyDecoded = $this->assertJsonResponseOK();
        $expected = [
            'id' => Event::FIRST_EVENT,
            'description' => 'Test Foot-o',
        ];
        $expected['stages'] = [
            [
                'id' => Stage::FIRST_STAGE,
                'description' => 'First stage',
            ],
            [
                'id' => StagesFixture::STAGE_FEDO_2,
                'description' => 'Second stage',
            ],
        ];
        $this->assertEquals($expected, $bodyDecoded['event']);
    }

    public function testGetData_authenticatedAsUser()
    {
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
        $this->get($this->_getEndpoint() . Event::FIRST_EVENT);

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals(Event::FIRST_EVENT, $bodyDecoded['data']['id']);
    }

    public function testGetData_notAuthenticatedAsDesktopClient()
    {
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken('bad_fake_token');
        $this->get($this->_getEndpoint() . Event::FIRST_EVENT);

        $this->assertException('Unauthorized', 401, 'Verify authorization error: The access token provided is invalid');
    }

    public function testGetData_expiredDesktopClientToken()
    {
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(TokensFixture::EXPIRED_TOKEN);
        $this->get($this->_getEndpoint() . Event::FIRST_EVENT);

        $this->assertException('Unauthorized', 401, 'Verify authorization error: The access token provided is invalid');
    }

    public function testGetData_hiddenEventNeedsASession()
    {
        $this->_hideFirstEvent();
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);
        $this->skipNextRequestInSwagger();
        $this->get($this->_getEndpoint() . Event::FIRST_EVENT);

        $this->assertResponseCode(401);
    }

    public function testGetData_hiddenEventIsRefusedToWhoMayNotReadIt()
    {
        $this->_hideFirstEvent();
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $this->get($this->_getEndpoint() . Event::FIRST_EVENT);

        $this->assertException('Forbidden', 403, 'Event not from this user');
    }

    public function testGetData_hiddenEventIsServedToWhoMayReadIt()
    {
        $this->_hideFirstEvent();
        $this->_assignToNonAdmin(ResultsRole::EVENT_MANAGER, EventDomain::of(Event::FIRST_EVENT), false);
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $this->get($this->_getEndpoint() . Event::FIRST_EVENT);

        $this->assertEquals(Event::FIRST_EVENT, $this->assertJsonResponseOK()['data']['id']);
    }

    public function testGetData_hiddenEventIsServedToItsDesktopClient()
    {
        $this->_hideFirstEvent();
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(TokensFixture::FIRST_TOKEN);
        $this->get($this->_getEndpoint() . Event::FIRST_EVENT);

        $this->assertEquals(Event::FIRST_EVENT, $this->assertJsonResponseOK()['event']['id']);
    }

    private function _hideFirstEvent(): void
    {
        EventsTable::load()->updateAll(['is_hidden' => true], ['id' => Event::FIRST_EVENT]);
    }

    public function testAddNew()
    {
        $data = [
            'id' => '7f83e207-5a6e-456e-a08f-935eef54eca2',
            'description' => 'Test New Race',
            'initial_date' => '2024-03-26',
            'final_date' => '2024-03-26',
            'is_hidden' => true,
            'federation_id' => Federation::FEDO,
            'organizer_id' => Organizer::ID,
            'scope' => 'local',
            'location' => 'somewhere',
            'country_code' => 'ES',
            'timezone' => 'Atlantic/Canary',
            'website' => 'https://www.oreplay.es',
            'picture' => 'https://www.oreplay.es/logo.svg',
        ];
        $this->post($this->_getEndpoint(), $data);

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals($data['description'], $bodyDecoded['data']['description']);
        $this->assertEquals($data['initial_date'], $bodyDecoded['data']['initial_date']);
        $this->assertEquals($data['final_date'], $bodyDecoded['data']['final_date']);
        $this->assertArrayNotHasKey('users', $bodyDecoded['data']);

        /** @var Event $db */
        $db = EventsTable::load()->get($bodyDecoded['data']['id']);
        $this->assertEquals($data['description'], $db->description);
        $this->assertEquals($data['federation_id'], $db->federation_id);
        $this->assertEquals($data['organizer_id'], $db->organizer_id);
        $this->assertEquals($data['is_hidden'], $db->is_hidden);
        $this->assertEquals($data['id'], $db->id);
        $this->assertEquals($data['scope'], $db->scope);
        $this->assertEquals($data['location'], $db->location);
        $this->assertEquals($data['country_code'], $db->country_code);
        $this->assertEquals($data['timezone'], $db->timezone);
        $this->assertEquals($data['website'], $db->website);
        $this->assertEquals($data['picture'], $db->picture);
    }

    public function testAddNew_makesTheCreatorItsEventManager()
    {
        $this->_assignToNonAdmin(ResultsRole::EVENT_MANAGER, EventDomain::collection(), false);
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $data = [
            'description' => 'Created by a plain user',
            'initial_date' => '2024-03-26',
            'final_date' => '2024-03-26',
            'federation_id' => Federation::FEDO,
        ];

        $this->post($this->_getEndpoint(), $data);

        $eventId = $this->assertJsonResponseOK()['data']['id'];
        $isEventManager = (new Authorizer())->can(
            UsersFixture::USER_NON_ADMIN_ID,
            EventDomain::of($eventId),
            'events',
            Action::FULL
        );
        $this->assertTrue($isEventManager, 'whoever creates an event manages it');
    }

    public function testAddNew_isRefusedWithoutEventsFullOnTheEventCollection()
    {
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $before = EventsTable::load()->find()->count();
        $this->post($this->_getEndpoint(), [
            'description' => 'Created without the role',
            'initial_date' => '2024-03-26',
            'final_date' => '2024-03-26',
            'federation_id' => Federation::FEDO,
        ]);

        $this->assertResponseCode(403);
        $this->assertSame($before, EventsTable::load()->find()->count());
    }

    public function testAddNew_refusesTheIdOfAnExistingEvent()
    {
        $this->_assignToNonAdmin(ResultsRole::EVENT_MANAGER, EventDomain::collection(), false);
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $this->post($this->_getEndpoint(), [
            'id' => Event::FIRST_EVENT,
            'description' => 'Taken',
            'initial_date' => '2024-03-26',
            'final_date' => '2024-03-26',
            'federation_id' => Federation::FEDO,
        ]);

        $this->assertResponseCode(409);
        $this->assertSame('Test Foot-o', EventsTable::load()->get(Event::FIRST_EVENT)->description);
        $mayManageIt = (new Authorizer())->can(
            UsersFixture::USER_NON_ADMIN_ID,
            EventDomain::of(Event::FIRST_EVENT),
            EventsTable::AUTHORIZATION_OBJECT,
            Action::FULL
        );
        $this->assertFalse($mayManageIt);
    }

    public function testAddNew_refusesTheIdOfADeletedEvent()
    {
        $this->_assignToNonAdmin(ResultsRole::EVENT_MANAGER, EventDomain::collection(), false);
        EventsTable::load()->softDelete(Event::FIRST_EVENT);
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $this->post($this->_getEndpoint(), [
            'id' => Event::FIRST_EVENT,
            'description' => 'Taken',
            'initial_date' => '2024-03-26',
            'final_date' => '2024-03-26',
            'federation_id' => Federation::FEDO,
        ]);

        $this->assertResponseCode(409);
    }

    public function testAddNew_shouldNotAddFinalDateBefaoreInitialDate()
    {
        $data = [
            'id' => '7f83e207-5a6e-456e-a08f-935eef54eca1',
            'description' => 'Test New Race',
            'initial_date' => '2024-03-26',
            'final_date' => '2024-03-25',
            'federation_id' => Federation::FEDO,
        ];
        $this->post($this->_getEndpoint(), $data);

        $expectedError = [
            'final_date' => [
                'checkDates' => 'The final date cannot be earlier than the initial date.',
            ]
        ];
        $this->assertException('Validation error', 400, 'Validation Exception');
        $this->assertValidationErrorMessage($expectedError);
    }

    public function testEdit()
    {
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
        $anotherOrganizer = $this->_insertOrganizer('ANOTHER CLUB');
        $data = [
            'is_hidden' => true,
            'description' => 'Some description',
            'scope' => 'local',
            'location' => 'somewhere',
            'country_code' => 'ES',
            'website' => 'https://www.oreplay.es',
            'picture' => 'https://www.oreplay.es/logo.svg',
            'initial_date' => '2024-06-10',
            'final_date' => '2024-06-10',
            'organizer_id' => $anotherOrganizer,
            'timezone' => 'Atlantic/Canary',
        ];
        $this->patch($this->_getEndpoint() . Event::FIRST_EVENT, $data);

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals($data['is_hidden'], $bodyDecoded['data']['is_hidden']);
        $this->assertEquals($data['description'], $bodyDecoded['data']['description']);
        $this->assertEquals($data['scope'], $bodyDecoded['data']['scope']);
        $this->assertEquals($data['location'], $bodyDecoded['data']['location']);
        $this->assertEquals($data['country_code'], $bodyDecoded['data']['country_code']);
        $this->assertEquals($data['website'], $bodyDecoded['data']['website']);
        $this->assertEquals($data['picture'], $bodyDecoded['data']['picture']);
        $this->assertEquals($data['initial_date'], $bodyDecoded['data']['initial_date']);
        $this->assertEquals($data['final_date'], $bodyDecoded['data']['final_date']);
        $this->assertEquals($anotherOrganizer, $bodyDecoded['data']['organizer_id'], 'the organizer was replaced');
        $this->assertNotEquals(Organizer::ID, $bodyDecoded['data']['organizer_id']);
        $this->assertEquals('Atlantic/Canary', $bodyDecoded['data']['timezone'], 'the timezone was replaced');

        $db = EventsTable::load()->get(Event::FIRST_EVENT);
        $this->assertEquals($anotherOrganizer, $db->organizer_id);
        $this->assertEquals('Atlantic/Canary', $db->timezone);
    }

    private function _insertOrganizer(string $name): string
    {
        $organizers = OrganizersTable::load();
        $organizer = $organizers->patchFromNewWithUuid(['id' => self::ANOTHER_ORGANIZER, 'name' => $name]);
        return $organizers->saveOrFail($organizer)->id;
    }

    public function testEdit_shouldNotEditWithInvalidToken()
    {
        $this->loadAuthToken('bad_token');
        $data = [
            'description' => 'Some description',
        ];
        $this->patch($this->_getEndpoint() . Event::FIRST_EVENT, $data);

        $this->assertResponseCode(401);
    }

    public function testEdit_shouldNotEditFromAnotherUser()
    {
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $data = [
            'description' => 'Some description',
        ];
        $this->patch($this->_getEndpoint() . EventsFixture::EVENT_TODAY, $data);

        $this->assertResponseCode(403);
    }

    public function testEdit_allowedByAnAssignmentWithoutUsersEventsRow()
    {
        $this->skipNextRequestInSwagger();
        AssignmentsTable::load()->assign(
            UsersFixture::USER_NON_ADMIN_ID,
            ResultsRole::EVENT_MANAGER,
            EventDomain::of(EventsFixture::EVENT_TODAY),
            false
        );
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);

        $this->patch($this->_getEndpoint() . EventsFixture::EVENT_TODAY, ['description' => 'Edited by its manager']);

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals('Edited by its manager', $bodyDecoded['data']['description']);
    }

    public function testEdit_adminCanEditEventTheyDoNotOwn()
    {
        $this->skipNextRequestInSwagger();
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
        $data = [
            'description' => 'Edited by admin',
        ];
        $this->patch($this->_getEndpoint() . EventsFixture::EVENT_TODAY, $data);

        $bodyDecoded = $this->assertJsonResponseOK();
        $this->assertEquals('Edited by admin', $bodyDecoded['data']['description']);
    }

    public function testEdit_shouldNotEditFinalDateBefaoreInitialDate()
    {
        $data = [
            'initial_date' => '2024-03-26',
            'final_date' => '2024-03-25',
        ];
        $this->patch($this->_getEndpoint() . Event::FIRST_EVENT, $data);

        $this->assertResponseCode(400);
    }

    public function testDelete()
    {
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_ADMIN_PROVIDER);
        $this->delete($this->_getEndpoint() . Event::FIRST_EVENT);
        $this->assertResponse204NoContent();
        $this->assertNull(EventsTable::load()->findById(Event::FIRST_EVENT)->first());
    }

    public function testDelete_shouldNotDeleteWithInvalidToken()
    {
        $this->loadAuthToken('bad_token');
        $this->delete($this->_getEndpoint() . Event::FIRST_EVENT);
        $this->assertResponseCode(401);
        $this->assertNotNull(EventsTable::load()->findById(Event::FIRST_EVENT)->first());
    }

    public function testDelete_shouldNotDeleteFromAnotherUser()
    {
        $this->loadAuthToken(OauthAccessTokensFixture::ACCESS_NON_ADMIN_PROVIDER);
        $this->delete($this->_getEndpoint() . EventsFixture::EVENT_TODAY);
        $this->assertResponseCode(403);
    }
}
