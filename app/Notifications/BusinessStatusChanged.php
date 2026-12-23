<?php

namespace App\Notifications;

use App\Models\Business;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BusinessStatusChanged extends Notification
{
    public function __construct(private Business $business) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return $notifiable->business_status_email_enabled ? ['mail'] : [];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $verified = $this->business->is_verified;

        return (new MailMessage)
            ->subject($verified ? 'Your business listing is verified' : 'Your business listing verification changed')
            ->greeting('Hello '.$notifiable->name.',')
            ->line($verified
                ? "{$this->business->name} has been verified and is now visible in the directory."
                : "Verification for {$this->business->name} has been removed, so it is no longer visible in the directory.")
            ->action('Manage your listing', route('profile'))
            ->line('You can change business status email preferences in your account settings.');
    }
}
