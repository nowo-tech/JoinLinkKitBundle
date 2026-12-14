<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Bridge\Monolog;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

use function is_array;
use function is_string;
use function preg_replace;

/**
 * Monolog processor (QJA-L2, on by default): replaces every join token (`jl1_` + 43 characters) in the message, the
 * context and the extra of every record with `jl1_[redacted]`, so a request URI logged by the router, the HTTP kernel or
 * an error tracker never keeps a usable link. Objects in the context (exceptions) are left as they are.
 */
final readonly class RedactJoinTokensProcessor implements ProcessorInterface
{
    /** A join token as `JoinToken` writes it. */
    public const PATTERN = '/jl1_[A-Za-z0-9_-]{43}/';

    /** What a token becomes. */
    public const REDACTED = 'jl1_[redacted]';

    /**
     * Redacts the record.
     */
    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(message: self::text($record->message), context: self::values($record->context), extra: self::values($record->extra));
    }

    /**
     * A string without join tokens.
     */
    private static function text(string $value): string
    {
        return preg_replace(self::PATTERN, self::REDACTED, $value) ?? self::REDACTED;
    }

    /**
     * The array with every nested string redacted.
     *
     * @param array<mixed> $values
     *
     * @return array<mixed>
     */
    private static function values(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($value)) {
                $values[$key] = self::text($value);
            } elseif (is_array($value)) {
                $values[$key] = self::values($value);
            }
        }

        return $values;
    }
}
