<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Episode extends Model
{
    use HasFactory;

    protected $fillable = [
        'title_id',
        'tmdb_episode_id',
        'season_number',
        'episode_number',
        'name',
        'overview',
        'air_date',
        'still_path',
        'runtime',
    ];

    protected function casts(): array
    {
        return [
            'air_date' => 'date',
        ];
    }

    public function title(): BelongsTo
    {
        return $this->belongsTo(Title::class);
    }

    public function episodeStatuses(): HasMany
    {
        return $this->hasMany(EpisodeStatus::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class);
    }
}
