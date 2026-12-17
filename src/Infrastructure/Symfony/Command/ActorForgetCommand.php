<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Command;

use Nowo\JoinLinkKitBundle\Application\JoinLinkOperations;
use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function is_string;
use function json_encode;
use function sprintf;

use const DATE_ATOM;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * `nowo:join-link-kit:actor:forget <ref>` (GDPR erasure, contract section 14): deletes the actor's acceptances and
 * clears it as issuer and revoker. `--export` prints what is held about the actor (JSON) instead, without changing
 * anything.
 */
#[AsCommand(name: 'nowo:join-link-kit:actor:forget', description: 'Forget an actor (acceptances deleted, issuer / revoker cleared), or export what is held about it.')]
final class ActorForgetCommand extends Command
{
    /**
     * Builds the command.
     */
    public function __construct(private readonly JoinLinkOperations $operations)
    {
        parent::__construct();
    }

    /**
     * Arguments.
     */
    protected function configure(): void
    {
        $this
            ->addArgument('ref', InputArgument::REQUIRED, 'The actor reference (user identifier)')
            ->addOption('export', null, null, 'Print the actor\'s acceptances and issued links as JSON instead');
    }

    /**
     * Runs the erasure or the export.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $ref = $input->getArgument('ref');

        try {
            $actor = new ActorRef(is_string($ref) ? $ref : '');
        } catch (InvalidValueException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::INVALID;
        }
        if ($input->getOption('export') === true) {
            $export = $this->operations->exportActor($actor);
            $data   = ['acceptances' => [], 'issued' => []];
            foreach ($export->acceptances as $acceptance) {
                $data['acceptances'][] = ['link_id' => $acceptance->linkId->value, 'outcome' => $acceptance->outcome->value, 'accepted_at' => $acceptance->acceptedAt->format(DATE_ATOM)];
            }
            foreach ($export->issued as $link) {
                $data['issued'][] = ['link_id' => $link->id->value, 'resource_type' => $link->resource->type->value, 'resource_id' => $link->resource->id->value, 'role' => $link->role->value, 'issued_at' => $link->issuedAt->format(DATE_ATOM), 'expires_at' => $link->expiresAt->format(DATE_ATOM)];
            }
            $output->writeln(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

            return Command::SUCCESS;
        }
        $output->writeln(sprintf('Forgot the actor: %d row(s) changed.', $this->operations->forgetActor($actor)));

        return Command::SUCCESS;
    }
}
