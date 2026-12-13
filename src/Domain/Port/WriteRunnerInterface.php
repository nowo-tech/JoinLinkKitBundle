<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Port;

use Nowo\TransactionContract\ConcurrencyConflict;

/**
 * Runs one write unit in one transaction on the bundle's connection (a savepoint inside a host transaction), replayed
 * after a deadlock, lock wait timeout or serialization failure (REQ-RUNTIME-003).
 */
interface WriteRunnerInterface
{
    /**
     * Runs the work; it receives the attempt number (1, 2, 3).
     *
     * @template T
     *
     * @param callable(int): T $work
     *
     * @throws ConcurrencyConflict after the last replay (CONFLICT_001) or when a failed attempt had committed (CONFLICT_002)
     *
     * @return T
     */
    public function write(callable $work): mixed;
}
