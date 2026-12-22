<?php

namespace App\Jobs;

use App\Mail\TemplatedNotificationMail;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendNotificationEmailJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $userId,
        public readonly string $title,
        public readonly string $body,
        public readonly ?string $actionUrl = null,
    ) {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $user = User::query()->find($this->userId);
        if ($user === null || ! $user->isActive()) {
            return;
        }

        Mail::to($user->email)->send(new TemplatedNotificationMail(
            titleText: $this->title,
            bodyText: $this->body,
            actionUrl: $this->actionUrl,
        ));
    }
}
