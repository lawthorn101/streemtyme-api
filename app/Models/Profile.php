<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Profile extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'avatar_color',
        'pin',
    ];

    protected $hidden = [
        'pin',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function titleStatuses(): HasMany
    {
        return $this->hasMany(TitleStatus::class, 'profile_id');
    }

    public function episodeStatuses(): HasMany
    {
        return $this->hasMany(EpisodeStatus::class, 'profile_id');
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class, 'profile_id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class, 'profile_id');
    }

    public function titleReports(): HasMany
    {
        return $this->hasMany(TitleReport::class, 'profile_id');
    }
}
