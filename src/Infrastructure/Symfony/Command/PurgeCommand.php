<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Command;

use Nowo\JoinLinkKitBundle\Application\JoinLinkOperations;
use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function is_string;
use function sprintf;

/**
 * `nowo:join-link-kit:purge`: deletes links closed (expired or revoked) more than `retention.closed_days` ago with
 * their acceptances; with `--resource-type` and `--resource-id`, every link of that resource. Batches of 500; exit 1
 * on a lock conflict (run it again).
 */
#[AsCommand(name: 'nowo:join-link-kit:purge', description: 'Delete closed join links past retention, or every link of one resource.')]
final class PurgeCommand extends Command
{
    /**
     * Builds the command.
     */
    public function __construct(private readonly JoinLinkOperations $operations)
    {
        parent::__construct();
    }

    /**
     * Options.
     */
    protected function configure(): void
    {
        $this
            ->addOption('resource-type', null, InputOption::VALUE_REQUIRED, 'Purge every link of this resource type (with --resource-id)')
            ->addOption('resource-id', null, InputOption::VALUE_REQUIRED, 'Purge every link of this resource id (with --resource-type)');
    }

    /**
     * Runs the purge.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $type = $input->getOption('resource-type');
        $id   = $input->getOption('resource-id');
        if ($type === null && $id === null) {
            $output->writeln(sprintf('Purged %d closed join link(s).', $this->operations->purgeClosed()));

            return Command::SUCCESS;
        }
        if (!is_string($type) || !is_string($id)) {
            $output->writeln('<error>Give both --resource-type and --resource-id.</error>');

            return Command::INVALID;
        }

        try {
            $resource = ResourceRef::of($type, $id);
        } catch (InvalidValueException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::INVALID;
        }
        $output->writeln(sprintf('Purged %d join link(s) of the resource.', $this->operations->purgeResource($resource)));

        return Command::SUCCESS;
    }
}
