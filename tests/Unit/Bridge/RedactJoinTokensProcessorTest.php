<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Unit\Bridge;

use DateTimeImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use Nowo\JoinLinkKitBundle\Bridge\Monolog\RedactJoinTokensProcessor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function str_repeat;

/**
 * QJA-L2: join tokens never reach a log record.
 */
final class RedactJoinTokensProcessorTest extends TestCase
{
    #[Test]
    public function tokensAreRedactedEverywhere(): void
    {
        $token     = 'jl1_' . str_repeat('A', 21) . '_-' . str_repeat('z', 20);
        $exception = new RuntimeException('kept');
        $record    = new LogRecord(new DateTimeImmutable(), 'request', Level::Info, 'Matched route for "/j/' . $token . '".', [
            'request_uri' => 'https://example.test/j/' . $token . '?a=1',
            'nested'      => ['deeper' => [$token], 'count' => 3],
            'exception'   => $exception,
            'short'       => 'jl1_tooShort',
        ], ['url' => '/j/' . $token]);

        $redacted = (new RedactJoinTokensProcessor())($record);

        self::assertSame('Matched route for "/j/jl1_[redacted]".', $redacted->message);
        self::assertSame('https://example.test/j/jl1_[redacted]?a=1', $redacted->context['request_uri']);
        self::assertSame(['deeper' => ['jl1_[redacted]'], 'count' => 3], $redacted->context['nested']);
        self::assertSame($exception, $redacted->context['exception']);
        self::assertSame('jl1_tooShort', $redacted->context['short']);
        self::assertSame(['url' => '/j/jl1_[redacted]'], $redacted->extra);
    }
}
