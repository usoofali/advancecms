<?php

namespace App\Listeners;

use App\Models\EmailLog;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class LogSentEmail
{
    public function handle(MessageSent $event): void
    {
        try {
            if (! Schema::hasTable('email_logs')) {
                return;
            }

            $message = $event->message;

            $toAddresses = $message->getTo();
            $recipientEmails = [];
            $recipientNames = [];

            foreach ($toAddresses as $address) {
                $recipientEmails[] = $address->getAddress();
                if ($address->getName() !== '') {
                    $recipientNames[] = $address->getName();
                }
            }

            $fromAddresses = $message->getFrom();
            $firstFrom = $fromAddresses[0] ?? null;

            $mailable = null;
            if (isset($event->data['__laravel_notification']) && is_string($event->data['__laravel_notification'])) {
                $mailable = class_basename($event->data['__laravel_notification']);
            } elseif (isset($event->data['mailable']) && is_object($event->data['mailable'])) {
                $mailable = class_basename($event->data['mailable']);
            }

            $htmlBody = $message->getHtmlBody();
            $textBody = $message->getTextBody();

            EmailLog::create([
                'recipient_email' => mb_substr(implode(', ', $recipientEmails) ?: 'unknown', 0, 255),
                'recipient_name' => ! empty($recipientNames) ? mb_substr(implode(', ', $recipientNames), 0, 255) : null,
                'from_name' => $firstFrom && $firstFrom->getName() !== '' ? mb_substr($firstFrom->getName(), 0, 255) : null,
                'from_address' => $firstFrom ? mb_substr($firstFrom->getAddress(), 0, 255) : null,
                'subject' => mb_substr((string) ($message->getSubject() ?? '(No Subject)'), 0, 255),
                'mailable' => $mailable ? mb_substr($mailable, 0, 255) : null,
                'body_html' => is_string($htmlBody) ? $htmlBody : null,
                'body_text' => is_string($textBody) ? $textBody : null,
                'sent_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to record sent email log.', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
