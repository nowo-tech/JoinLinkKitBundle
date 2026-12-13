<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Bridge\Scheduler;

use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * The schedule `nowo_join_link_kit` (Scheduler bridge, `scheduler.enabled`): {@see PurgeJoinLinks} every
 * `scheduler.frequency` (default one day). Consume it with `messenger:consume scheduler_nowo_join_link_kit`.
 */
final readonly class JoinLinkPurgeSchedule implements ScheduleProviderInterface
{
    /** Schedule name (transport `scheduler_nowo_join_link_kit`). */
    public const NAME = 'nowo_join_link_kit';

    /**
     * @param string $frequency a `RecurringMessage::every()` frequency (`1 day`, `PT6H`)
     */
    public function __construct(private string $frequency = '1 day')
    {
    }

    /**
     * {@inheritDoc}
     */
    public function getSchedule(): Schedule
    {
        return (new Schedule())->add(RecurringMessage::every($this->frequency, new PurgeJoinLinks()));
    }
}
