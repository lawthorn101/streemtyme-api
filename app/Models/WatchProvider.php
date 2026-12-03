<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WatchProvider extends Model
{
    use HasFactory;

    protected $fillable = [
        'title_id',
        'region',
        'provider_name',
        'provider_logo_path',
        'provider_type',
        'link',
        'tmdb_fetched_at',
    ];

    protected function casts(): array
    {
        return [
            'tmdb_fetched_at' => 'datetime',
        ];
    }

    public function title(): BelongsTo
    {
        return $this->belongsTo(Title::class);
    }
}
