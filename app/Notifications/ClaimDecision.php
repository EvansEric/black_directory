<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ClaimDecision extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private string $businessName, private bool $approved) {}

    /** @return list<string> */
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
            ->subject($this->approved ? 'Your business claim was approved' : 'Your business claim was not approved')
            ->greeting('Hello '.$notifiable->name.',')
            ->line($this->approved
                ? "Your claim for {$this->businessName} was approved."
                : "Your claim for {$this->businessName} was not approved.")
            ->action($this->approved ? 'Manage your listing' : 'Visit the directory', route($this->approved ? 'profile' : 'home'))
            ->line('You can change business status email preferences in your account settings.');
    }
}
