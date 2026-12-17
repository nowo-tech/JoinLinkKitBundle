<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Command;

use Nowo\JoinLinkKitBundle\Application\JoinLinkOperations;
use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkStatus;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function is_string;
use function sprintf;

use const DATE_ATOM;

/**
 * `nowo:join-link-kit:list <type> <id>`: the links of a resource (id, status, label, hint, role, uses, expiry; never a
 * token), newest first, one page (`--after` for the next).
 */
#[AsCommand(name: 'nowo:join-link-kit:list', description: 'List the join links of a resource (never shows a token).')]
final class ListCommand extends Command
{
    /**
     * Builds the command.
     */
    public function __construct(private readonly JoinLinkOperations $operations, private readonly ClockInterface $clock)
    {
        parent::__construct();
    }

    /**
     * Arguments.
     */
    protected function configure(): void
    {
        $this
            ->addArgument('type', InputArgument::REQUIRED, 'Resource type')
            ->addArgument('id', InputArgument::REQUIRED, 'Resource id')
            ->addOption('status', null, InputOption::VALUE_REQUIRED, 'active, expired, revoked or exhausted')
            ->addOption('after', null, InputOption::VALUE_REQUIRED, 'Cursor: the last link id of the previous page');
    }

    /**
     * Prints the page.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $type   = $input->getArgument('type');
        $id     = $input->getArgument('id');
        $status = $input->getOption('status');
        $after  = $input->getOption('after');

        try {
            $resource = ResourceRef::of(is_string($type) ? $type : '', is_string($id) ? $id : '');
            $cursor   = is_string($after) ? new JoinLinkId($after) : null;
        } catch (InvalidValueException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::INVALID;
        }
        $filter = is_string($status) ? JoinLinkStatus::tryFrom($status) : null;
        if (is_string($status) && !$filter instanceof JoinLinkStatus) {
            $output->writeln('<error>Unknown status.</error>');

            return Command::INVALID;
        }
        $page  = $this->operations->browse($resource, $filter, $cursor);
        $now   = $this->clock->now();
        $table = new Table($output);
        $table->setHeaders(['Id', 'Status', 'Label', 'Hint', 'Role', 'Uses', 'Expires']);
        foreach ($page->items as $link) {
            $table->addRow([
                $link->id->value,
                $link->status($now)->value,
                $link->label->value ?? '',
                (string) $link->hint,
                $link->role->value,
                $link->maxUses === null ? (string) $link->uses : sprintf('%d / %d', $link->uses, $link->maxUses),
                $link->expiresAt->format(DATE_ATOM),
            ]);
        }
        $table->render();
        if ($page->next instanceof JoinLinkId) {
            $output->writeln(sprintf('Next page: --after=%s', $page->next->value));
        }

        return Command::SUCCESS;
    }
}
