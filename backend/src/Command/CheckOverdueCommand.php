<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Loan\OverdueService;
use App\Service\Notification\ReminderService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:check-overdue',
    description: 'Recalculate overdue installments and loan standings as of today.',
)]
final class CheckOverdueCommand extends Command
{
    public function __construct(
        private readonly OverdueService $overdue,
        private readonly ReminderService $reminders,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('as-of', null, InputOption::VALUE_REQUIRED, 'Evaluate overdue status as of YYYY-MM-DD.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $asOf = null;
        $raw = $input->getOption('as-of');
        if (is_string($raw) && $raw !== '') {
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
            if (!$parsed instanceof \DateTimeImmutable || $parsed->format('Y-m-d') !== $raw) {
                $io->error('The --as-of option must be in YYYY-MM-DD format.');

                return Command::INVALID;
            }
            $asOf = $parsed;
        }

        $result = $this->overdue->refresh($asOf);
        $notified = $this->reminders->notifyOverdue($asOf);
        $io->success(sprintf(
            'Overdue check complete: %d loan(s), %d installment(s) overdue; %d notification(s) created.',
            $result['loans'],
            $result['installments'],
            $notified['notifications'],
        ));

        return Command::SUCCESS;
    }
}
