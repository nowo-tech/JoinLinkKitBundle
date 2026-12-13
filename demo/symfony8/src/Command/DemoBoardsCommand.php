<?php

declare(strict_types=1);

namespace App\Command;

use App\Join\Boards;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Creates the two demo boards (idempotent); run by the container entrypoint after the schema update. `--reset` (used by
 * `make test-e2e`) first removes the members who joined through links.
 */
#[AsCommand(name: 'app:demo:boards', description: 'Creates the demo boards (idempotent).')]
final readonly class DemoBoardsCommand
{
    public function __construct(private Boards $boards)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Option(description: 'Remove every member except the owners first (e2e runs)')] bool $reset = false): int
    {
        if ($reset) {
            $io->note($this->boards->reset() . ' member(s) removed.');
        }
        $io->success($this->boards->install() . ' board(s) created.');

        return Command::SUCCESS;
    }
}
