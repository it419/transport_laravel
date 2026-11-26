<?php

namespace App\Integrations\SendGrid;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Port of CI3 send_common_sendgrid_mail (function_helper.php): SendGrid's v3 mail API, the same account. Recipients are
 * cleaned as CI3 cleans them (invalid addresses dropped, a copy never repeats a "to" or another copy). The key is
 * SENDGRID_KEY in .env (php artisan legacy:sendgrid-key --from-legacy); CI3 had it in its code.
 */
final class SendGridClient
{
    private const URL = 'https://api.sendgrid.com/v3/mail/send';

    public function __construct(private readonly ?string $key) {}

    /**
     * @param  list<string>  $to
     * @param  list<string>  $cc
     * @param  array{name: string, type: string, content: string}|null  $attachment  raw bytes in content
     * @return array{sent: bool, status: int, message: string, to: list<string>, cc: list<string>}
     */
    public function send(array $to, string $subject, string $html, array $cc = [], string $from = 'approvals@akalsewa.in', string $fromName = 'Approvals', ?array $attachment = null): array
    {
        $clean = fn (string $email) => strtolower(trim($email));
        $valid = fn (string $email) => filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false;
        $toList = array_values(array_unique(array_map($clean, array_filter($to, $valid))));
        $ccList = [];
        foreach (array_filter($cc, $valid) as $email) {
            $email = $clean($email);
            if (! in_array($email, $toList, true) && ! in_array($email, $ccList, true)) {
                $ccList[] = $email;
            }
        }
        $result = ['sent' => false, 'status' => 0, 'message' => '', 'to' => $toList, 'cc' => $ccList];

        if ($this->key === null || trim($this->key) === '') {
            return ['message' => 'Email is not set up on this server (SENDGRID_KEY).'] + $result;
        }
        if ($toList === []) {
            return ['message' => 'No valid recipient.'] + $result;
        }

        $personalization = ['to' => array_map(fn ($e) => ['email' => $e], $toList)];
        if ($ccList !== []) {
            $personalization['cc'] = array_map(fn ($e) => ['email' => $e], $ccList);
        }
        $payload = [
            'personalizations' => [$personalization],
            'from' => ['email' => $from, 'name' => $fromName],
            'subject' => $subject,
            'content' => [['type' => 'text/html', 'value' => $html]],
        ];
        if ($attachment !== null) {
            $payload['attachments'] = [['content' => base64_encode($attachment['content']), 'type' => $attachment['type'],
                'filename' => $attachment['name'], 'disposition' => 'attachment']];
        }

        try {
            $response = Http::timeout(20)->withToken($this->key)->acceptJson()->post(self::URL, $payload);
        } catch (Throwable $e) {
            Log::warning('SendGrid send failed', ['error' => $e::class]);

            return ['status' => 500, 'message' => 'SendGrid could not be reached.'] + $result;
        }
        $sent = $response->successful();
        if (! $sent) {
            Log::warning('SendGrid refused a mail', ['status' => $response->status()]);
        }

        return ['sent' => $sent, 'status' => $response->status(), 'message' => $sent ? 'Accepted' : mb_substr($response->body(), 0, 1000)] + $result;
    }
}
