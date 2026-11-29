<?php

namespace App\Notifications;

use App\Models\LiveClass;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LiveClassReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public LiveClass $class, public int $minutes) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        // Short reminders only in the app (and push later); the day-before one also by email.
        return $this->minutes >= 120 ? ['mail', 'database', 'broadcast', 'push'] : ['database', 'broadcast', 'push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $when = $this->class->starts_at->setTimezone($notifiable->timezone ?? config('taalim.default_timezone'))->locale(app()->getLocale())->isoFormat('LLLL');

        return (new MailMessage)
            ->subject(__('Reminder: :title', ['title' => $this->class->title]))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('Your live class ":title" starts :when.', ['title' => $this->class->title, 'when' => $when]))
            ->line(__('The join button opens :n minutes before the start.', ['n' => (int) setting('live.join_open_minutes_before', 15)]))
            ->action(__('See the class'), url("/app/live/{$this->class->id}"));
    }

    /** @return array{title: string, body: string, data: array<string, string>} */
    public function toPush(object $notifiable): array
    {
        return [
            'title' => $this->class->title,
            'body' => __('Starts :when.', ['when' => $this->class->starts_at->locale(app()->getLocale())->diffForHumans()]),
            'data' => ['url' => "/app/live/{$this->class->id}"],
        ];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'live.reminder',
            'live_class_id' => $this->class->id,
            'title' => $this->class->title,
            'starts_at' => $this->class->starts_at->toIso8601String(),
            'minutes' => $this->minutes,
            'url' => "/app/live/{$this->class->id}",
        ];
    }
}
