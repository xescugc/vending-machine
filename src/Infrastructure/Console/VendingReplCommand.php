<?php

declare(strict_types=1);

namespace VendingMachine\Infrastructure\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The thin Symfony Console adapter: reads lines from an input stream, hands each to the
 * LineProcessor, and prints the reply. It holds no business logic; the stream is injectable
 * so the REPL can be driven in tests without a real terminal.
 */
#[AsCommand(name: 'run', description: 'Start the vending machine REPL')]
final class VendingReplCommand extends Command
{
    /**
     * @param resource|null $inputStream defaults to STDIN at run time
     * @param bool|null     $interactive forces interactive (true) or bare (false) mode;
     *                                   null (default) auto-detects from whether the input
     *                                   stream is a terminal
     */
    public function __construct(private $inputStream = null, private ?bool $interactive = null)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'db',
            null,
            InputOption::VALUE_REQUIRED,
            'Path to a SQLite database file. Omit for an in-memory machine.',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $stream = $this->inputStream ?? STDIN;
        $interactive = $this->interactive ?? stream_isatty($stream);

        $processor = MachineFactory::create($this->databasePath($input), $interactive);

        if ($interactive) {
            $output->writeln('Vending machine ready.');
            // Greet with the same help the HELP command prints (commands + live catalogue),
            // so a new user sees what they can do without having to ask.
            foreach ($processor->process('help')->output() as $helpLine) {
                $output->writeln($helpLine);
            }
            $output->writeln('');
        }

        while (true) {
            if ($interactive) {
                $output->write('> ');
            }

            $line = fgets($stream);
            if ($line === false) {
                if ($interactive) {
                    $output->writeln(''); // land the shell prompt cleanly after Ctrl+D
                }
                break;
            }

            $result = $processor->process($line);
            foreach ($result->output() as $outputLine) {
                $output->writeln($outputLine);
            }
            if ($result->shouldQuit()) {
                break;
            }
        }

        return Command::SUCCESS;
    }

    private function databasePath(InputInterface $input): ?string
    {
        $option = $input->getOption('db');
        if (is_string($option) && $option !== '') {
            return $option;
        }

        $env = getenv('VENDING_DB');

        return is_string($env) && $env !== '' ? $env : null;
    }
}
