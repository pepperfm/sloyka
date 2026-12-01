<?php

declare(strict_types=1);

namespace Sloyka\Console\Commands;

use Sloyka\Console\Skills\AiSkills;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class AiCommands
{
    public static function register(Application $app, string $root): void
    {
        foreach (['ai:install' => false, 'ai:update' => true] as $name => $update) {
            $app->addCommand(new Command($name)
                ->setDescription($update ? 'Update unmodified Sloyka skills' : 'Install Sloyka skills')
                ->addOption('agent', null, InputOption::VALUE_REQUIRED, 'codex or claude', 'codex')
                ->setCode(static function (InputInterface $input, OutputInterface $output) use ($root, $update): int {
                    $agent = $input->getOption('agent');
                    if (!is_string($agent)) {
                        return Command::INVALID;
                    }
                    try {
                        foreach (AiSkills::sync($root, $agent, $update, AiSkills::installed()) as $message) {
                            $output->writeln($message, OutputInterface::OUTPUT_RAW);
                        }
                    } catch (\InvalidArgumentException|\JsonException|\RuntimeException $error) {
                        $output->writeln($error->getMessage(), OutputInterface::OUTPUT_RAW);

                        return Command::FAILURE;
                    }

                    return Command::SUCCESS;
                }));
        }
    }
}
