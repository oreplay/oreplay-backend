<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Lib\Rbac\Access;

use App\Lib\Rbac\Access\AccessGuard;
use App\Lib\Rbac\Access\AnyOf;
use App\Lib\Rbac\Access\ChecksAccessItself;
use App\Lib\Rbac\RbacRegistry;
use App\Test\TestCase\PluginRbacRegistry;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\UnauthorizedException;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RestOauth\Controller\OauthTokenController;

class AccessGuardTest extends TestCase
{
    use EnforcesAccessRules;

    public function setUp(): void
    {
        parent::setUp();
        $this->authorizer = new RecordingAuthorizer();
        $registry = RbacRegistry::instance();
        $registry->addObject(DeclaredController::RESOURCE_OBJECT, DeclaredController::RESOURCE_DOMAIN);
        $registry->addObject(DeclaredController::COLLECTION_OBJECT, DeclaredController::COLLECTION_DOMAIN);
    }

    public function tearDown(): void
    {
        PluginRbacRegistry::rebuild();
        parent::tearDown();
    }

    public static function handlers(): array
    {
        return [
            'list' => ['GET', null, 'getList'],
            'head of list' => ['HEAD', null, 'getList'],
            'create' => ['POST', null, 'addNew'],
            'read' => ['GET', '7', 'getData'],
            'edit' => ['PATCH', '7', 'edit'],
            'replace' => ['PUT', '7', 'put'],
            'remove' => ['DELETE', '7', 'delete'],
            'post with id' => ['POST', '7', null],
            'delete without id' => ['DELETE', null, null],
            'options' => ['OPTIONS', null, null],
        ];
    }

    #[DataProvider('handlers')]
    public function testHandlerForAnHttpMethod(string $method, ?string $id, ?string $expected): void
    {
        $this->assertSame($expected, AccessGuard::handlerFor($method, $id));
    }

    public function testPublicAccessAsksNothing(): void
    {
        $this->_enforce(DeclaredController::class, 'getList', 'GET', null, authenticates: false);

        $this->assertSame([], $this->authorizer->asked);
    }

    public function testSignedInNeedsAnAuthenticatedUser(): void
    {
        $this->expectException(UnauthorizedException::class);
        $this->_enforce(DeclaredController::class, 'getData', 'GET', '7', authenticates: false);
    }

    public function testGrantedChecksTheDomainNamedByARouteParameter(): void
    {
        $this->_enforce(DeclaredController::class, 'edit', 'PATCH', '99', ['eventID' => '7']);

        $this->assertSame([self::USER . ' race:7 races:e'], $this->authorizer->asked);
    }

    public function testGrantedChecksTheResourceIdWithTheDeclaredAction(): void
    {
        $this->_enforce(DeclaredController::class, 'put', 'PUT', '7');

        $this->assertSame([self::USER . ' race:7 races:f'], $this->authorizer->asked);
    }

    public function testGrantedOnCollectionChecksTheCollection(): void
    {
        $this->_enforce(DeclaredController::class, 'addNew', 'POST', null);

        $this->assertSame([self::USER . ' season series:f'], $this->authorizer->asked);
    }

    public function testGrantedChecksTheDomainTypeTheObjectIsRegisteredWith(): void
    {
        RbacRegistry::instance()->addObject(DeclaredController::RESOURCE_OBJECT, 'relay');

        $this->_enforce(DeclaredController::class, 'put', 'PUT', '7');

        $this->assertSame([self::USER . ' relay:7 races:f'], $this->authorizer->asked);
    }

    public function testGrantedOnAnUnregisteredObjectIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->_enforce(UnregisteredObjectController::class, 'getData', 'GET', '7');
    }

    public function testGrantedOnCollectionOfAnUnregisteredObjectIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->_enforce(UnregisteredObjectController::class, 'getList', 'GET', null);
    }

    public function testChecksAccessItselfLeavesTheCheckToTheAction(): void
    {
        $this->_enforce(DeclaredController::class, 'delete', 'DELETE', '7', authenticates: false);

        $this->assertSame([], $this->authorizer->asked);
    }

    public function testChecksAccessItselfNeedsAReason(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ChecksAccessItself(' ');
    }

    public function testAnyOfPassesWhenItsFirstRulePasses(): void
    {
        $this->_enforce(AnyOfController::class, 'getData', 'GET', '7');

        $this->assertSame([self::USER . ' race:7 races:r'], $this->authorizer->asked);
    }

    public function testAnyOfPassesWhenALaterRulePasses(): void
    {
        $this->_enforce(AnyOfController::class, 'edit', 'PATCH', '7');

        $this->assertSame([self::USER . ' race:7 races:e'], $this->authorizer->asked);
    }

    public function testAnyOfRefusedByEveryRuleAnswersWithTheFirstRefusal(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->expectExceptionMessage(AnyOfController::FIRST_REFUSAL);
        $this->_enforce(AnyOfController::class, 'getList', 'GET', null);
    }

    public function testAnyOfAnswersAMissingSignInWhenThatIsTheFirstRefusal(): void
    {
        $this->expectException(UnauthorizedException::class);
        $this->_enforce(AnyOfController::class, 'put', 'PUT', '7', authenticates: false);
    }

    public function testAnyOfDoesNotHideAMisdeclaredRule(): void
    {
        $this->expectException(LogicException::class);
        $this->_enforce(AnyOfController::class, 'delete', 'DELETE', '7');
    }

    public function testAnyOfCombinesAtLeastTwoRules(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AnyOf(new RefusingRule(AnyOfController::FIRST_REFUSAL));
    }

    public function testRuleIsInheritedWithTheAction(): void
    {
        $this->_enforce(InheritingController::class, 'put', 'PUT', '7');

        $this->assertSame([self::USER . ' race:7 races:f'], $this->authorizer->asked);
    }

    public function testUndeclaredActionIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->_enforce(UndeclaredController::class, 'getList', 'GET', null);
    }

    public function testActionWithTwoRulesIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->_enforce(TwiceDeclaredController::class, 'getList', 'GET', null);
    }

    public function testActionTheControllerDoesNotImplementIsLeftToTheFramework(): void
    {
        $this->_enforce(UndeclaredController::class, 'delete', 'DELETE', '7');

        $this->assertSame([], $this->authorizer->asked);
    }

    public function testLibraryControllersKeepTheirOwnChecks(): void
    {
        $this->_enforce(OauthTokenController::class, 'addNew', 'POST', null);

        $this->assertSame([], $this->authorizer->asked);
    }

    public function testImplementedHandlersLeaveOutTheFrameworkDefaults(): void
    {
        $this->assertSame(['getList'], AccessGuard::implementedHandlers(UndeclaredController::class));
    }
}
