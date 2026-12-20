<?php

namespace Soranoiseki\BookGroup\Models\Election;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A saved count. Read-only once stored. `data` holds:
 *   namelistTitle   title of the name list at the time of counting
 *   votesPerBallot  how many candidates one ballot may mark
 *   candidates      [{code, name, votes}, ...] in name-list order
 *   log             the counting sequence: candidate index (0-based), or -1 for "next ballot"
 */
class Result extends Model
{
    protected $table = 'election_results';

    protected $fillable = ['title', 'held_on', 'namelist_id', 'ballots', 'total_votes', 'data', 'created_by'];

    protected $casts = [
        'held_on' => 'date',
        'data' => 'array',
    ];

    public function namelist(): BelongsTo
    {
        return $this->belongsTo(Namelist::class, 'namelist_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
