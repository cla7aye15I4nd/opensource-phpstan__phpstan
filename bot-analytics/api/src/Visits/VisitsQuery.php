<?php declare(strict_types = 1);

namespace App\Visits;

use App\Traffic\Audience;
use App\Traffic\Bot;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** Both days are included and in UTC. */
final readonly class VisitsQuery
{
    /** They are counted from the access logs each time, which takes too long for a longer period. */
    private const int MAX_DAYS = 31;

    public function __construct(
        #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d', DateTimeNormalizer::TIMEZONE_KEY => 'UTC'])]
        public DateTimeImmutable $from,
        #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d', DateTimeNormalizer::TIMEZONE_KEY => 'UTC'])]
        public DateTimeImmutable $to,
        public ?Audience $audience = null,
        public ?Bot $bot = null,
    ) {
    }

    #[Assert\Callback]
    public function validate(ExecutionContextInterface $context): void
    {
        if ($this->from > $this->to) {
            $context->buildViolation('The first day must not be after the last one.')->atPath('from')->addViolation();
        } elseif ($this->from->diff($this->to)->days >= self::MAX_DAYS) {
            $context->buildViolation('Visits can be shown for at most {{ days }} days.')
                ->setParameter('{{ days }}', (string) self::MAX_DAYS)
                ->atPath('from')
                ->addViolation();
        }
    }
}
