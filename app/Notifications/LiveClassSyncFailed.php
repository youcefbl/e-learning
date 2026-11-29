<?php

namespace App\Notifications;

use App\Models\LiveClass;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the teacher the meeting link could not be created or updated. */
class LiveClassSyncFailed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public LiveClass $class) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'broadcast'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->error()
            ->subject(__('Meeting link problem: :title', ['title' => $this->class->title]))
            ->line(__('The meeting for ":title" could not be prepared. Students cannot join until it is fixed.', ['title' => $this->class->title]))
            ->line((string) $this->class->last_error)
            ->action(__('Open the class'), url("/app/live/{$this->class->id}"));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['type' => 'live.sync_failed', 'live_class_id' => $this->class->id, 'title' => $this->class->title, 'error' => $this->class->last_error, 'url' => "/app/live/{$this->class->id}"];
    }
}
