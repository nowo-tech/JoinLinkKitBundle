<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Fixtures\Application;

use Psr\Log\AbstractLogger;
use Stringable;

use function is_string;
use function json_encode;

/**
 * A logger that keeps every record (the tests assert that no token reaches a log).
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{string, string, array<mixed>}> */
    public array $records = [];

    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = [is_string($level) ? $level : '?', (string) $message, $context];
    }

    /**
     * Everything logged, as one string.
     */
    public function dump(): string
    {
        return (string) json_encode($this->records);
    }
}
