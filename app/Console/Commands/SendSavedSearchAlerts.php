<?php

namespace App\Console\Commands;

use App\Models\SavedSearch;
use App\Notifications\SavedSearchMatches;
use Illuminate\Console\Command;

class SendSavedSearchAlerts extends Command
{
    protected $signature = 'saved-searches:send-alerts';

    protected $description = 'Send opted-in weekly alerts for newly public matching businesses';

    public function handle(): int
    {
        $cutoff = now();
        SavedSearch::query()->where('alerts_enabled', true)
            ->where('last_checked_at', '<=', $cutoff->copy()->subWeek()->format('Y-m-d H:i:s.u'))
            ->with('user')->orderBy('id')->chunkById(100, function ($searches) use ($cutoff): void {
                foreach ($searches as $search) {
                    if (! $search->user->is_active || ! $search->user->hasVerifiedEmail()) {
                        continue;
                    }
                    $count = $search->matchingBusinesses()
                        ->where('directory_published_at', '>', $search->last_checked_at->format('Y-m-d H:i:s.u'))
                        ->where('directory_published_at', '<=', $cutoff->format('Y-m-d H:i:s.u'))->count();
                    if ($count > 0) {
                        $search->user->notify(new SavedSearchMatches($search, $count));
                    }
                    $search->update(['last_checked_at' => $cutoff]);
                }
            });

        return self::SUCCESS;
    }
}
