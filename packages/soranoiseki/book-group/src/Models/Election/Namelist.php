<?php

namespace Soranoiseki\BookGroup\Models\Election;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A list of candidates. `candidates` is a JSON array of {code, name}; the code is the short
 * abbreviation typed in for quick entry. After `valid_until` the list is locked: it can still be
 * used for counting and copied, but no longer changed or deleted.
 */
class Namelist extends Model
{
    protected $table = 'election_namelists';

    /** Dates are meant as local days in Hamburg, while the app runs in UTC. */
    public const TIMEZONE = 'Europe/Berlin';

    protected $fillable = ['title', 'candidates', 'valid_until', 'updated_by'];

    protected $casts = [
        'candidates' => 'array',
        'valid_until' => 'date',
    ];

    public static function today(): string
    {
        return CarbonImmutable::now(self::TIMEZONE)->toDateString();
    }

    public function isExpired(): bool
    {
        return $this->valid_until !== null && $this->valid_until->toDateString() < self::today();
    }

    public function results(): HasMany
    {
        return $this->hasMany(Result::class, 'namelist_id');
    }
}
