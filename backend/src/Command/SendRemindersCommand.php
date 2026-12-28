<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Notification\ReminderService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:send-reminders',
    description: 'Send payment-due notifications for unpaid installments due within the reminder window.',
)]
final class SendRemindersCommand extends Command
{
    public function __construct(
        private readonly ReminderService $reminders,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('as-of', null, InputOption::VALUE_REQUIRED, 'Evaluate due dates as of YYYY-MM-DD.')
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Number of days ahead to include (0-60).', '3');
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

        $rawDays = $input->getOption('days');
        if (!is_string($rawDays) || preg_match('/^\d+$/', $rawDays) !== 1) {
            $io->error('The --days option must be a whole number between 0 and 60.');

            return Command::INVALID;
        }
        $days = (int) $rawDays;
        if ($days < 0 || $days > 60) {
            $io->error('The --days option must be a whole number between 0 and 60.');

            return Command::INVALID;
        }

        $result = $this->reminders->sendPaymentDueReminders($asOf, $days);
        $io->success(sprintf(
            'Reminder check complete: %d installment(s) due within %d day(s); %d notification(s) created.',
            $result['installments'],
            $days,
            $result['notifications'],
        ));

        return Command::SUCCESS;
    }
}
