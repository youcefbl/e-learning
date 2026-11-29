<?php

namespace App\Notifications;

use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionActivated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Subscription $subscription, public bool $renewed = false) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'broadcast'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $date = $this->subscription->paid_until->locale(app()->getLocale())->isoFormat('LL');

        return (new MailMessage)
            ->subject($this->renewed ? __('Your subscription was renewed') : __('Your subscription is active'))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('Your plan ":plan" is paid until :date.', ['plan' => $this->subscription->plan->translate('name'), 'date' => $date]))
            ->action(__('Open the app'), url('/app'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'subscription.activated',
            'plan' => $this->subscription->plan->translate('name'),
            'paid_until' => $this->subscription->paid_until->toDateString(),
            'url' => '/app/subscription',
        ];
    }
}
