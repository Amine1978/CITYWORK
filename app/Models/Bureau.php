<?php

namespace App\Models;

use Database\Factories\BureauFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string $intitule
 * @property string|null $description
 */
class Bureau extends Model
{
    /** @use HasFactory<BureauFactory> */
    use HasFactory, LogsActivity;

    protected $table = 'bureaux';

    protected $fillable = ['intitule', 'description'];

    /**
     * @return HasMany<Occupation, $this>
     */
    public function occupations(): HasMany
    {
        return $this->hasMany(Occupation::class);
    }

    /**
     * Tri naturel : « Bureau 2 » avant « Bureau 10 ».
     *
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderByRaw('LENGTH(intitule)')->orderBy('intitule');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('referentiels')->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
