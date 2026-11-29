<?php

namespace App\Notifications;

use App\Models\SignIn;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/** Sent when the account signs in on a device it has not used before, with a "This wasn't me" link. */
class NewDeviceSignIn extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public SignIn $signIn) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'broadcast'];
    }

    public function notMeUrl(): string
    {
        return URL::temporarySignedRoute('security.not-me', now()->addDays(7), ['signIn' => $this->signIn->id]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $when = $this->signIn->created_at->setTimezone($notifiable->timezone ?: config('taalim.default_timezone'))
            ->locale(app()->getLocale())->isoFormat('LLLL');

        return (new MailMessage)
            ->subject(__('New sign-in to your account'))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('Your account was just opened on a new device: :device, :when.', ['device' => $this->signIn->name ?? __('Browser'), 'when' => $when]))
            ->line(__('If this was you, there is nothing to do.'))
            ->line(__('If it was not you, sign the account out everywhere and choose a new password:'))
            ->action(__('This wasn\'t me'), $this->notMeUrl())
            ->line(__('Your account is personal. Sharing it with others can get it closed.'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'security.new_device',
            'device' => $this->signIn->name,
            'at' => $this->signIn->created_at->toIso8601String(),
            'url' => '/app/account/security',
        ];
    }
}
