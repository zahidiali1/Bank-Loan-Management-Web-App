<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\TwoFactor;

use App\Service\TwoFactor\TwoFactorCodeFileWriter;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

final class TwoFactorCodeFileWriterTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/blm-2fa-capture-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->directory)) {
            return;
        }
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    public function testWritesCaptureFileNamedByDateAndRecipient(): void
    {
        $writer = $this->writer();

        $path = $writer->write(
            'officer@bank.local',
            'Your Bank & Loan sign-in code',
            '475176',
            true,
            10,
        );

        self::assertSame($this->directory.'/2027-01-01_16-45-03_officer@bank.local.txt', $path);
        self::assertSame(
            "To: officer@bank.local\n"
            ."Subject: Your Bank & Loan sign-in code\n"
            ."Sent by SMTP: yes\n"
            ."\n"
            ."Your Bank & Loan Management verification code is: 475176\n"
            ."\n"
            ."This code expires in 10 minutes.\n",
            file_get_contents((string) $path),
        );
    }

    public function testRecordsWhenMailWasNotSentBySmtp(): void
    {
        $writer = $this->writer('dev', 'null://null');

        $path = $writer->write(
            'test@gmail.com',
            'Your two-factor authentication setup code',
            '000123',
            false,
            10,
        );

        self::assertNotNull($path);
        self::assertStringContainsString("Sent by SMTP: no\n", (string) file_get_contents($path));
        self::assertStringContainsString('verification code is: 000123', (string) file_get_contents($path));
    }

    public function testSmtpUsageComesFromMailerDsn(): void
    {
        self::assertTrue($this->writer('dev', 'smtp://127.0.0.1:1025')->usesSmtp());
        self::assertTrue($this->writer('dev', 'smtps://smtp.example.com:465')->usesSmtp());
        self::assertFalse($this->writer('dev', 'null://null')->usesSmtp());
        self::assertFalse($this->writer('dev', 'sendmail://default')->usesSmtp());
    }

    public function testIsDisabledOutsideDevelopment(): void
    {
        $writer = $this->writer('prod');

        self::assertNull($writer->write('officer@bank.local', 'Subject', '123456', true, 10));
        self::assertDirectoryDoesNotExist($this->directory);
    }

    public function testDuplicateSendsInTheSameSecondGetUniqueFileNames(): void
    {
        $writer = $this->writer();

        $first = $writer->write('officer@bank.local', 'Subject', '111111', true, 10);
        $second = $writer->write('officer@bank.local', 'Subject', '222222', true, 10);

        self::assertSame($this->directory.'/2027-01-01_16-45-03_officer@bank.local.txt', $first);
        self::assertSame($this->directory.'/2027-01-01_16-45-03_officer@bank.local_2.txt', $second);
        self::assertFileExists((string) $first);
        self::assertFileExists((string) $second);
    }

    private function writer(string $environment = 'dev', string $dsn = 'smtp://127.0.0.1:1025'): TwoFactorCodeFileWriter
    {
        return new TwoFactorCodeFileWriter(
            $this->directory,
            $environment,
            $dsn,
            new MockClock('2027-01-01 16:45:03'),
            new NullLogger(),
        );
    }
}
