<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * TEMPORARY: sends ONE plain-text test email to ONE explicitly supplied
 * address, using the app's configured default mailer, to verify real SMTP
 * delivery. Delete this file after the test (see the removal steps).
 *
 * Deliberately separate from the claim workflow: no queue, no notification
 * class, no database access, no users or claims touched. SMTP credentials are
 * never printed; any error text is scrubbed of them before display.
 */
class TempSendTestEmail extends Command
{
    protected $signature = 'ghp:temp-test-email {to : The single recipient address}';

    protected $description = 'TEMPORARY: send one SMTP test email to the given address (delete after use)';

    public function handle(): int
    {
        $to = (string) $this->argument('to');

        $validator = Validator::make(['to' => $to], ['to' => ['required', 'email:rfc']]);
        if ($validator->fails()) {
            $this->error('Invalid recipient address: '.$to);

            return self::INVALID;
        }

        $mailer = (string) config('mail.default');
        $config = (array) config("mail.mailers.{$mailer}", []);
        $username = (string) ($config['username'] ?? '');
        $password = (string) ($config['password'] ?? '');

        // Only non-secret settings are shown; credentials are reported as set/empty.
        $this->line('Mail configuration in use:');
        $this->table(['Setting', 'Value'], [
            ['MAIL_MAILER', $mailer],
            ['Transport', (string) ($config['transport'] ?? '?')],
            ['Host', (string) ($config['host'] ?? '-')],
            ['Port', (string) ($config['port'] ?? '-')],
            ['Scheme', (string) ($config['scheme'] ?? '-')],
            ['Username', $username !== '' ? 'set' : 'EMPTY'],
            ['Password', $password !== '' ? 'set' : 'EMPTY'],
            ['From address', (string) config('mail.from.address')],
            ['Recipient', $to],
        ]);

        // log/array/failover would "succeed" without a real SMTP delivery,
        // which would be a false positive for this test.
        if (($config['transport'] ?? null) !== 'smtp') {
            $this->error("MAIL_MAILER is '{$mailer}', not a direct SMTP mailer, so this would not prove real delivery.");
            $this->line('Set MAIL_MAILER=smtp in .env, run `php artisan config:clear`, then try again.');

            return self::FAILURE;
        }

        if ($username === '' || $password === '') {
            $this->error('MAIL_USERNAME and/or MAIL_PASSWORD is empty in .env.');

            return self::FAILURE;
        }

        $this->info('Sending one test email (synchronously, not queued)...');

        try {
            Mail::mailer($mailer)->raw(
                "This is a one-off SMTP test from the GHP application.\n\n".
                'Sent: '.now()->toDateTimeString().' ('.config('app.timezone').")\n".
                "If you received this, SMTP delivery is working. No claim data is involved.\n",
                function ($message) use ($to) {
                    $message->to($to)->subject('GHP SMTP test email');
                }
            );
        } catch (Throwable $e) {
            $this->error('SMTP send FAILED: '.get_class($e));
            $this->line($this->scrub($e->getMessage(), [$username, $password]));
            $this->newLine();
            $this->line('Common causes: wrong or revoked App Password, 2-Step Verification not enabled, port/firewall blocked, MAIL_FROM_ADDRESS different from the Gmail account.');

            return self::FAILURE;
        }

        $this->info("SMTP server accepted the message for {$to}.");
        $this->line('This confirms hand-off to the SMTP server. Open the recipient inbox (and spam) to confirm it actually arrived.');

        return self::SUCCESS;
    }

    /**
     * Remove credentials (also with spaces stripped, as Google shows App
     * Passwords in groups) from text before it is displayed.
     */
    private function scrub(string $text, array $secrets): string
    {
        foreach ($secrets as $secret) {
            if ($secret === '') {
                continue;
            }
            $text = str_replace([$secret, str_replace(' ', '', $secret)], '[hidden]', $text);
        }

        return $text;
    }
}
