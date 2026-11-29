<?php

namespace App\Notifications;

use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionExpiring extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Subscription $subscription, public int $daysLeft) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $date = $this->subscription->paid_until->locale(app()->getLocale())->isoFormat('LL');

        return (new MailMessage)
            ->subject(trans_choice('Your subscription ends tomorrow|Your subscription ends in :count days', $this->daysLeft, ['count' => $this->daysLeft]))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('Your access is paid until :date. Renew at the school office to keep learning without a break.', ['date' => $date]))
            ->action(__('See my subscription'), url('/app/subscription'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'subscription.expiring',
            'days_left' => $this->daysLeft,
            'paid_until' => $this->subscription->paid_until->toDateString(),
            'url' => '/app/subscription',
        ];
    }
}
