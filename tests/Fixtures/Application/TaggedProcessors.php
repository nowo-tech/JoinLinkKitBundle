<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Fixtures\Application;

/**
 * Collects the services tagged `monolog.processor` (what MonologBundle would push onto the loggers).
 */
final readonly class TaggedProcessors
{
    /**
     * @param iterable<object> $processors
     */
    public function __construct(public iterable $processors)
    {
    }
}
