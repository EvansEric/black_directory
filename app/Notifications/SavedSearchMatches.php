<?php

namespace App\Notifications;

use App\Models\SavedSearch;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SavedSearchMatches extends Notification
{
    public function __construct(private SavedSearch $search, private int $count) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New businesses match your saved search')
            ->greeting('Hello '.$notifiable->name.',')
            ->line("{$this->count} newly public business(es) match your saved search \"{$this->search->name}\".")
            ->action('View saved searches', route('saved-collections.index'))
            ->line('You can turn off alerts for this search on your saved collections page.');
    }
}
