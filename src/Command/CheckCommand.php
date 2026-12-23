<?php

declare(strict_types=1);

namespace Stijnhau\AccountDataBundle\Command;

use Stijnhau\AccountDataBundle\DataMap;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('stijnhau:account-data:check', 'Shows what is exported and erased with an account, and fails when that is undecided for some entity')]
final class CheckCommand extends Command
{
    public function __construct(private readonly DataMap $map)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->table(['Relation to the user', 'Exported', 'Erased'], array_map(static fn (array $relation): array => [
            $relation['class'].'::$'.$relation['relation'],
            $relation['exported'] ? 'yes' : 'no: '.($relation['reason'] ?? '?'),
            $relation['erased'] ? 'yes' : 'no',
        ], $this->map->relations()));

        $problems = $this->map->problems();
        if ([] !== $problems) {
            $io->error($problems);

            return Command::FAILURE;
        }
        $io->success('Every relation to the user is decided on.');

        return Command::SUCCESS;
    }
}
