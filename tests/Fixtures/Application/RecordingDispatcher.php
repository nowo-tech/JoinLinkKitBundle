<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Fixtures\Application;

use Psr\EventDispatcher\EventDispatcherInterface;

use function array_map;

/**
 * A PSR-14 dispatcher that keeps the events.
 */
final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        return $event;
    }

    /**
     * The classes of the dispatched events.
     *
     * @return list<class-string>
     */
    public function classes(): array
    {
        return array_map(static fn (object $event): string => $event::class, $this->events);
    }
}
