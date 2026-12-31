<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BusinessStatusChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private string $businessName, private bool $verified) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return $notifiable->business_status_email_enabled ? ['mail'] : [];
    }

    public function shouldSend(User $notifiable, string $channel): bool
    {
        return $notifiable->business_status_email_enabled;
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->verified ? 'Your business listing is verified' : 'Your business listing verification changed')
            ->greeting('Hello '.$notifiable->name.',')
            ->line($this->verified
                ? "{$this->businessName} has been verified and is now visible in the directory."
                : "Verification for {$this->businessName} has been removed.")
            ->action('Manage your listing', route('profile'))
            ->line('You can change business status email preferences in your account settings.');
    }
}
