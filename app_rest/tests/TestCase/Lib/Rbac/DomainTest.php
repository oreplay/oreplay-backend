<?php

declare(strict_types = 1);

namespace App\Test\TestCase\Lib\Rbac;

use App\Lib\Rbac\Domain;
use App\Model\Entity\Assignment;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Rankings\Model\Table\RankingsTable;
use Results\Lib\Rbac\EventDomain;

class DomainTest extends TestCase
{
    public static function printedDomains(): array
    {
        return [
            'global' => ['*'],
            'event' => ['event:7'],
            'event with uuid' => ['event:8f3b542c-23b9-4790-a113-b83d476c0ad9'],
            'collection' => ['ranking'],
        ];
    }

    #[DataProvider('printedDomains')]
    public function testParseAndPrintRoundTrip(string $text): void
    {
        $this->assertSame($text, (string)Domain::parse($text));
    }

    public static function malformedDomains(): array
    {
        return [
            'empty' => [''],
            'type without id' => ['event:'],
            'id without type' => [':7'],
        ];
    }

    #[DataProvider('malformedDomains')]
    public function testParseRejectsMalformed(string $text): void
    {
        $this->expectException(InvalidArgumentException::class);
        Domain::parse($text);
    }

    public function testGlobalIsGlobal(): void
    {
        $this->assertTrue(Domain::global()->isGlobal());
        $this->assertTrue(Domain::parse('*')->isGlobal());
        $this->assertFalse(EventDomain::of('7')->isGlobal());
    }

    public function testCollectionIsNeitherGlobalNorAResource(): void
    {
        $collection = Domain::collection(RankingsTable::AUTHORIZATION_DOMAIN);

        $this->assertTrue($collection->isCollection());
        $this->assertFalse($collection->isGlobal());
        $this->assertFalse(Domain::global()->isCollection());
        $this->assertFalse(EventDomain::of('7')->isCollection());
        $this->assertTrue($collection->equals(Domain::parse('ranking')));
    }

    public function testGlobalIsNotACollection(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Domain::collection(Domain::GLOBAL);
    }

    public function testEventDomainEqualsItsParsedText(): void
    {
        $this->assertTrue(EventDomain::of('7')->equals(Domain::parse('event:7')));
        $this->assertFalse(EventDomain::of('7')->equals(EventDomain::of('8')));
    }

    public static function resourceDomainsWithoutAResource(): array
    {
        return [
            'empty id' => ['event', ''],
            'empty type' => ['', 'E'],
            'global type' => [Domain::GLOBAL, 'E'],
        ];
    }

    #[DataProvider('resourceDomainsWithoutAResource')]
    public function testOfRefusesADomainWithoutAResource(string $type, string $id): void
    {
        $this->expectException(InvalidArgumentException::class);
        Domain::of($type, $id);
    }

    public function testAnEmptyEventIdIsRefusedInsteadOfBecomingTheCollection(): void
    {
        $this->expectException(InvalidArgumentException::class);
        EventDomain::of('');
    }

    public static function storedAssignments(): array
    {
        return [
            'every domain' => [Domain::GLOBAL, Domain::GLOBAL, Domain::GLOBAL],
            'a collection' => ['event', Domain::COLLECTION_ID, 'event'],
            'a resource' => ['event', 'E', 'event:E'],
        ];
    }

    #[DataProvider('storedAssignments')]
    public function testAnAssignmentRebuildsTheDomainItWasStoredWith(string $type, string $id, string $printed): void
    {
        $assignment = new Assignment(['domain_type' => $type, 'domain_id' => $id]);

        $this->assertSame($printed, (string)$assignment->domain());
    }
}
