<?php

namespace App\Models;

use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property CarbonInterface $last_checked_at */
class SavedSearch extends Model
{
    protected $fillable = ['name', 'search', 'location', 'category', 'alerts_enabled', 'last_checked_at'];

    protected $attributes = ['alerts_enabled' => false];

    public function setLastCheckedAtAttribute(DateTimeInterface $value): void
    {
        $this->attributes['last_checked_at'] = $value->format('Y-m-d H:i:s.u');
    }

    protected function casts(): array
    {
        return ['alerts_enabled' => 'boolean', 'last_checked_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return Builder<Business> */
    public function matchingBusinesses(): Builder
    {
        return Business::query()->publiclyVisible()
            ->when(filled($this->category), fn (Builder $query) => $query->where('category', $this->category))
            ->when(filled($this->search), function (Builder $query): void {
                $term = '%'.$this->search.'%';
                $query->where(fn (Builder $query) => $query->where('name', 'like', $term)
                    ->orWhere('description', 'like', $term)->orWhere('category', 'like', $term));
            })
            ->when(filled($this->location), function (Builder $query): void {
                $term = '%'.$this->location.'%';
                $query->where(fn (Builder $query) => $query->where('location', 'like', $term)
                    ->orWhere('city', 'like', $term)->orWhere('state', 'like', $term)
                    ->orWhere('address', 'like', $term)->orWhere('address_unit', 'like', $term)
                    ->orWhere('zip', $this->location));
            });
    }
}
