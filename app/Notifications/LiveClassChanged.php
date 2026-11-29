<?php

namespace App\Notifications;

use App\Models\LiveClass;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A class was cancelled or moved. */
class LiveClassChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public LiveClass $class, public string $change) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'broadcast', 'push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $when = $this->class->starts_at->setTimezone($notifiable->timezone ?? config('taalim.default_timezone'))->locale(app()->getLocale())->isoFormat('LLLL');
        $mail = (new MailMessage)->greeting(__('Hello :name,', ['name' => $notifiable->name]));

        return $this->change === 'cancelled'
            ? $mail->subject(__('Class cancelled: :title', ['title' => $this->class->title]))
                ->line(__('The live class ":title" planned for :when is cancelled.', ['title' => $this->class->title, 'when' => $when]))
                ->when($this->class->cancel_reason, fn ($m) => $m->line($this->class->cancel_reason))
            : $mail->subject(__('New time for :title', ['title' => $this->class->title]))
                ->line(__('The live class ":title" now starts :when.', ['title' => $this->class->title, 'when' => $when]))
                ->action(__('See the class'), url("/app/live/{$this->class->id}"));
    }

    /** @return array{title: string, body: string, data: array<string, string>} */
    public function toPush(object $notifiable): array
    {
        return [
            'title' => $this->change === 'cancelled' ? __('Class cancelled: :title', ['title' => $this->class->title]) : __('New time for :title', ['title' => $this->class->title]),
            'body' => (string) ($this->class->cancel_reason ?? ''),
            'data' => ['url' => "/app/live/{$this->class->id}"],
        ];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => "live.{$this->change}",
            'live_class_id' => $this->class->id,
            'title' => $this->class->title,
            'starts_at' => $this->class->starts_at->toIso8601String(),
            'url' => "/app/live/{$this->class->id}",
        ];
    }
}
