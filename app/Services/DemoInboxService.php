<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class DemoInboxService
{
    private const CACHE_KEY = 'vibekit.demo_inbox.messages';

    private const MAX_MESSAGES = 25;

    public function isAvailable(): bool
    {
        if (app()->isProduction()) {
            return false;
        }

        if (! app()->environment('local', 'testing')) {
            return false;
        }

        if (! (bool) config('vibekit.demo_mode', false)) {
            return false;
        }

        $mailHost = (string) config('mail.mailers.smtp.host', '127.0.0.1');

        return in_array($mailHost, ['127.0.0.1', 'localhost', 'mailpit', ''], true);
    }

    public function capture(string $to, string $subject, string $preview): void
    {
        if (! $this->isAvailable()) {
            return;
        }

        /** @var array<int, array{to: string, subject: string, preview: string, sent_at: string}> $messages */
        $messages = Cache::get(self::CACHE_KEY, []);

        array_unshift($messages, [
            'to' => $to,
            'subject' => $subject,
            'preview' => $preview,
            'sent_at' => now()->toIso8601String(),
        ]);

        Cache::put(self::CACHE_KEY, array_slice($messages, 0, self::MAX_MESSAGES), now()->addHours(2));
    }

    /**
     * @return array<int, array{to: string, subject: string, preview: string, sent_at: string}>
     */
    public function messages(): array
    {
        if (! $this->isAvailable()) {
            return [];
        }

        /** @var array<int, array{to: string, subject: string, preview: string, sent_at: string}> $messages */
        $messages = Cache::get(self::CACHE_KEY, []);

        return $messages;
    }
}
