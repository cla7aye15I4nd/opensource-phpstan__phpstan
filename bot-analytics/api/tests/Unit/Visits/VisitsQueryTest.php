<?php declare(strict_types = 1);

namespace App\Tests\Unit\Visits;

use App\Visits\VisitsQuery;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

#[CoversClass(VisitsQuery::class)]
final class VisitsQueryTest extends TestCase
{
    /** @param array<string, string> $expected */
    #[DataProvider('periods')]
    public function testValidation(string $from, string $to, array $expected): void
    {
        $violations = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()
            ->validate(new VisitsQuery(new DateTimeImmutable($from), new DateTimeImmutable($to)));

        $messages = [];
        foreach ($violations as $violation) {
            $messages[$violation->getPropertyPath()] = (string) $violation->getMessage();
        }

        self::assertSame($expected, $messages);
    }

    /** @return iterable<string, array{string, string, array<string, string>}> */
    public static function periods(): iterable
    {
        yield 'one day' => ['2027-01-02', '2027-01-02', []];
        yield 'reversed' => ['2027-01-02', '2027-01-01', ['from' => 'The first day must not be after the last one.']];
        yield 'a long month' => ['2027-01-01', '2027-01-31', []];
        yield 'too long' => ['2027-01-01', '2027-02-01', ['from' => 'Visits can be shown for at most 31 days.']];
    }
}
