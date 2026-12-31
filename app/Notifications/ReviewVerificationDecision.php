<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReviewVerificationDecision extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private string $businessName, private bool $approved) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your review verification decision')
            ->greeting('Hello '.$notifiable->name.',')
            ->line($this->approved
                ? "Your review verification for {$this->businessName} was approved."
                : "Your review verification for {$this->businessName} was not approved.")
            ->action('Visit the directory', route('home'));
    }
}
