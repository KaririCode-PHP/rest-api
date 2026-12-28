<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\Core;

use DateTimeImmutable;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\RestApi\Core\HttpDate;
use KaririCode\RestApi\Core\Preconditions;
use KaririCode\RestApi\Enum\Outcome;
use KaririCode\RestApi\Exception\MalformedPreconditionException;
use KaririCode\RestApi\Exception\PreconditionFailedException;
use KaririCode\RestApi\Exception\PreconditionRequiredException;
use KaririCode\RestApi\ValueObject\EntityTag;
use KaririCode\RestApi\ValueObject\EntityTags;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** RFC 9110 §13.2.2, step by step, against a resource tagged "v7" and last modified at 10:00:00. */
#[CoversClass(Preconditions::class)]
#[CoversClass(EntityTags::class)]
#[CoversClass(HttpDate::class)]
#[CoversClass(EntityTag::class)]
#[CoversClass(PreconditionFailedException::class)]
#[CoversClass(MalformedPreconditionException::class)]
#[CoversClass(PreconditionRequiredException::class)]
final class PreconditionsTest extends TestCase
{
    private const string AT = 'Wed, 16 Dec 2026 10:00:00 GMT';

    private const string BEFORE = 'Wed, 16 Dec 2026 09:59:59 GMT';

    private const string AFTER = 'Wed, 16 Dec 2026 10:00:01 GMT';

    /** @return iterable<string, array{string, array<string, string>, Outcome}> */
    public static function requests(): iterable
    {
        yield 'no precondition' => ['GET', [], Outcome::Proceed];
        yield 'If-Match current' => ['PUT', ['If-Match' => '"v7"'], Outcome::Proceed];
        yield 'If-Match in a list' => ['PUT', ['If-Match' => '"v1", "v7"'], Outcome::Proceed];
        yield 'If-Match stale' => ['PUT', ['If-Match' => '"v6"'], Outcome::PreconditionFailed];
        yield 'If-Match weak: strong comparison fails' => ['PUT', ['If-Match' => 'W/"v7"'], Outcome::PreconditionFailed];
        yield 'If-Match any' => ['DELETE', ['If-Match' => '*'], Outcome::Proceed];
        yield 'If-Match on a GET, stale' => ['GET', ['If-Match' => '"v6"'], Outcome::PreconditionFailed];
        yield 'If-Match wins over If-Unmodified-Since' => ['PUT', ['If-Match' => '"v7"', 'If-Unmodified-Since' => self::BEFORE], Outcome::Proceed];
        yield 'If-Unmodified-Since after the change' => ['PUT', ['If-Unmodified-Since' => self::AT], Outcome::Proceed];
        yield 'If-Unmodified-Since before the change' => ['PUT', ['If-Unmodified-Since' => self::BEFORE], Outcome::PreconditionFailed];
        yield 'If-Unmodified-Since not a date' => ['PUT', ['If-Unmodified-Since' => 'yesterday'], Outcome::Proceed];
        yield 'If-None-Match current on a GET' => ['GET', ['If-None-Match' => '"v7"'], Outcome::NotModified];
        yield 'If-None-Match weak on a HEAD' => ['HEAD', ['If-None-Match' => 'W/"v7"'], Outcome::NotModified];
        yield 'If-None-Match current on a PUT' => ['PUT', ['If-None-Match' => '"v7"'], Outcome::PreconditionFailed];
        yield 'If-None-Match any on a PUT' => ['PUT', ['If-None-Match' => '*'], Outcome::PreconditionFailed];
        yield 'If-None-Match other' => ['GET', ['If-None-Match' => '"v6"'], Outcome::Proceed];
        yield 'If-None-Match wins over If-Modified-Since' => ['GET', ['If-None-Match' => '"v6"', 'If-Modified-Since' => self::AFTER], Outcome::Proceed];
        yield 'If-Modified-Since at the change' => ['GET', ['If-Modified-Since' => self::AT], Outcome::NotModified];
        yield 'If-Modified-Since after the change' => ['HEAD', ['If-Modified-Since' => self::AFTER], Outcome::NotModified];
        yield 'If-Modified-Since before the change' => ['GET', ['If-Modified-Since' => self::BEFORE], Outcome::Proceed];
        yield 'If-Modified-Since on a PUT: ignored' => ['PUT', ['If-Modified-Since' => self::AFTER], Outcome::Proceed];
        yield 'If-Modified-Since in RFC 850 form' => ['GET', ['If-Modified-Since' => 'Wednesday, 16-Dec-26 10:00:00 GMT'], Outcome::NotModified];
        yield 'If-Modified-Since in asctime form' => ['GET', ['If-Modified-Since' => 'Wed Dec 16 10:00:00 2026'], Outcome::NotModified];
        yield 'If-Modified-Since with the wrong weekday: ignored' => ['GET', ['If-Modified-Since' => 'Thu, 16 Dec 2026 10:00:00 GMT'], Outcome::Proceed];
        yield 'If-Modified-Since with two dates: ignored' => ['GET', ['If-Modified-Since' => self::AT . ', ' . self::AFTER], Outcome::Proceed];
        yield 'a method is case-sensitive: get is no GET' => ['get', ['If-None-Match' => '"v7"'], Outcome::PreconditionFailed];
        yield 'nor head a HEAD' => ['head', ['If-Modified-Since' => self::AFTER], Outcome::Proceed];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[DataProvider('requests')]
    public function eachStepDecidesInItsOrder(string $method, array $headers, Outcome $outcome): void
    {
        $request = new ServerRequest($method, '/orders/7', $headers);

        self::assertSame($outcome, (new Preconditions())->evaluate($request, new EntityTag('v7'), new DateTimeImmutable('2026-12-16 10:00:00.750 UTC')));
    }

    /** @return iterable<string, array{string, array<string, string>, Outcome}> */
    public static function missing(): iterable
    {
        yield 'If-Match any' => ['PUT', ['If-Match' => '*'], Outcome::PreconditionFailed];
        yield 'If-Match a tag' => ['PATCH', ['If-Match' => '"v7"'], Outcome::PreconditionFailed];
        yield 'If-None-Match any: create' => ['PUT', ['If-None-Match' => '*'], Outcome::Proceed];
        yield 'If-None-Match a tag' => ['GET', ['If-None-Match' => '"v7"'], Outcome::Proceed];
        yield 'If-Modified-Since without a date' => ['GET', ['If-Modified-Since' => self::AFTER], Outcome::Proceed];
        yield 'If-Unmodified-Since without a date' => ['PUT', ['If-Unmodified-Since' => self::BEFORE], Outcome::Proceed];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[DataProvider('missing')]
    public function aResourceWithoutARepresentationMatchesNoTag(string $method, array $headers, Outcome $outcome): void
    {
        self::assertSame($outcome, (new Preconditions())->evaluate(new ServerRequest($method, '/orders/7', $headers), null));
    }

    /** @return iterable<string, array{string, array<string, string>, Outcome}> */
    public static function required(): iterable
    {
        yield 'a PUT without a precondition' => ['PUT', [], Outcome::PreconditionRequired];
        yield 'a PATCH without a precondition' => ['PATCH', [], Outcome::PreconditionRequired];
        yield 'a DELETE without a precondition' => ['DELETE', [], Outcome::PreconditionRequired];
        yield 'a POST: not required' => ['POST', [], Outcome::Proceed];
        yield 'a GET: not required' => ['GET', [], Outcome::Proceed];
        yield 'a PUT with If-Match' => ['PUT', ['If-Match' => '"v7"'], Outcome::Proceed];
        yield 'a PUT with If-Unmodified-Since' => ['PUT', ['If-Unmodified-Since' => self::AT], Outcome::Proceed];
        yield 'a PUT with an If-Unmodified-Since that is no date' => ['PUT', ['If-Unmodified-Since' => 'x'], Outcome::PreconditionRequired];
        yield 'a PUT with If-None-Match' => ['PUT', ['If-None-Match' => '"v6"'], Outcome::Proceed];
        yield 'a PUT with If-Modified-Since only' => ['PUT', ['If-Modified-Since' => self::AT], Outcome::PreconditionRequired];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[DataProvider('required')]
    public function aRequiredPreconditionMakesAChangeConditional(string $method, array $headers, Outcome $outcome): void
    {
        $preconditions = new Preconditions(requireForUnsafe: true);

        self::assertTrue($preconditions->requireForUnsafe);
        self::assertSame($outcome, $preconditions->evaluate(new ServerRequest($method, '/orders/7', $headers), new EntityTag('v7'), new DateTimeImmutable('2026-12-16 10:00:00 UTC')));
    }

    #[Test]
    public function assertThrowsWhenTheChangeMustNotProceed(): void
    {
        $preconditions = new Preconditions(requireForUnsafe: true);
        $current = new EntityTag('v7');

        $preconditions->assert(new ServerRequest('PUT', '/orders/7', ['If-Match' => '"v7"']), $current);
        $preconditions->assert(new ServerRequest('GET', '/orders/7', ['If-None-Match' => '"v7"']), $current);

        try {
            $preconditions->assert(new ServerRequest('PUT', '/orders/7', ['If-Match' => '"v6"']), $current);
            self::fail('a PreconditionFailedException was expected');
        } catch (PreconditionFailedException $error) {
            self::assertSame(412, $error->status->code());
        }

        $this->expectExceptionObject(PreconditionRequiredException::ifMatchMissing());

        $preconditions->assert(new ServerRequest('DELETE', '/orders/7'), $current);
    }

    /** @return iterable<string, array{string, array<string, string>}> */
    public static function stale(): iterable
    {
        yield 'If-Match with an older tag' => ['PUT', ['If-Match' => '"v6"']];
        yield 'If-Match with a weak tag' => ['PATCH', ['If-Match' => 'W/"v7"']];
        yield 'If-Unmodified-Since before the change' => ['DELETE', ['If-Unmodified-Since' => self::BEFORE]];
        yield 'If-None-Match any, on a resource that exists' => ['PUT', ['If-None-Match' => '*']];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('stale')]
    public function aChangeWhosePreconditionDoesNotHoldIs412(string $method, array $headers): void
    {
        $this->expectExceptionObject(PreconditionFailedException::failed());

        (new Preconditions())->assert(new ServerRequest($method, '/orders/7', $headers), new EntityTag('v7'), new DateTimeImmutable(self::AT));
    }

    /** @return iterable<string, array{string, array<string, string>}> */
    public static function unconditional(): iterable
    {
        yield 'a PUT' => ['PUT', []];
        yield 'a PATCH' => ['PATCH', []];
        yield 'a DELETE' => ['DELETE', []];
        yield 'an If-Unmodified-Since that is no date' => ['PUT', ['If-Unmodified-Since' => 'yesterday']];
        yield 'If-Modified-Since, which guards no change' => ['PUT', ['If-Modified-Since' => self::AFTER]];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('unconditional')]
    public function aChangeWithoutTheRequiredPreconditionIs428(string $method, array $headers): void
    {
        $this->expectExceptionObject(PreconditionRequiredException::ifMatchMissing());

        (new Preconditions(requireForUnsafe: true))->assert(new ServerRequest($method, '/orders/7', $headers), new EntityTag('v7'), new DateTimeImmutable(self::AT));
    }

    /** @return iterable<string, array{string, string}> */
    public static function malformed(): iterable
    {
        yield 'an unquoted If-Match' => ['If-Match', 'v7'];
        yield 'a star in a list' => ['If-Match', '*, "v7"'];
        yield 'a lower-case weak prefix' => ['If-None-Match', 'w/"v7"'];
        yield 'two tags without a comma' => ['If-None-Match', '"a" "b"'];
        yield 'only commas' => ['If-Match', ', ,'];
        yield 'a quote inside' => ['If-Match', '"a"b"'];
        yield 'sixty-five tags' => ['If-None-Match', implode(', ', array_fill(0, 65, '"x"'))];
        yield 'beyond 8 KiB' => ['If-Match', '"' . str_repeat('a', 8191) . '"'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('malformed')]
    public function aMalformedListIsRefusedRatherThanGuessed(string $field, string $value): void
    {
        $this->expectExceptionObject(MalformedPreconditionException::notEntityTags($field));

        (new Preconditions())->evaluate(new ServerRequest('PUT', '/orders/7', [$field => $value]), new EntityTag('v7'));
    }

    #[Test]
    public function listsAtTheirLimitsAndWithEmptyMembersAreRead(): void
    {
        $sixtyFour = implode(', ', array_fill(0, 63, '"x"')) . ', "v7"';

        self::assertTrue(EntityTags::read('If-Match', $sixtyFour)->matches(new EntityTag('v7'), weakly: false));
        self::assertTrue(EntityTags::read('If-Match', ' , "a",, W/"v7" , ')->matches(new EntityTag('v7'), weakly: true));
        self::assertFalse(EntityTags::read('If-Match', ' , "a",, W/"v7" , ')->matches(new EntityTag('v7'), weakly: false));
        self::assertTrue(EntityTags::read('If-Match', ' * ')->any);
        self::assertSame([], EntityTags::read('If-Match', '*')->tags);
        self::assertTrue(EntityTags::read('If-Match', '"' . str_repeat('a', 8190) . '"')->matches(new EntityTag(str_repeat('a', 8190)), weakly: false));
    }

    #[Test]
    public function datesAreWrittenInImfFixdate(): void
    {
        self::assertSame('Sun, 06 Nov 1994 08:49:37 GMT', HttpDate::write(new DateTimeImmutable('1994-11-06 05:49:37-03:00')));
        self::assertSame(784111777, HttpDate::read('Sun, 06 Nov 1994 08:49:37 GMT')?->getTimestamp());
        self::assertSame(784111777, HttpDate::read('  Sun Nov  6 08:49:37 1994 ')?->getTimestamp());
        self::assertNull(HttpDate::read('Sun, 30 Feb 1994 08:49:37 GMT'));
        self::assertNull(HttpDate::read(''));
    }
}
