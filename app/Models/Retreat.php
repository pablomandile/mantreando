<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\RetreatFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * El retiro de aproximación de un usuario sobre una deidad.
 *
 * Por (usuario, deidad) hay a lo sumo un retiro EN CURSO (archived_on null)
 * y cualquier cantidad ya guardados en el historial, que no se reabren. Se
 * practica uno por vez: el activo es el que tiene is_active. Cambiar de
 * deidad no borra nada, solo cambia cuál está al frente.
 *
 * @property int $id
 * @property int $user_id
 * @property int $retreat_deity_id
 * @property CarbonImmutable $started_on
 * @property CarbonImmutable|null $completed_on
 * @property CarbonImmutable|null $first_counted_on
 * @property CarbonImmutable|null $last_counted_on
 * @property CarbonImmutable|null $archived_on
 * @property bool $is_active
 * @property string|null $notes
 * @property string|null $dedications
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'retreat_deity_id', 'started_on', 'completed_on', 'first_counted_on',
    'last_counted_on', 'archived_on', 'is_active', 'notes', 'dedications',
])]
class Retreat extends Model
{
    /** @use HasFactory<RetreatFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'started_on' => 'date',
            'completed_on' => 'date',
            'first_counted_on' => 'date',
            'last_counted_on' => 'date',
            'archived_on' => 'date',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<RetreatDeity, $this> */
    public function deity(): BelongsTo
    {
        return $this->belongsTo(RetreatDeity::class, 'retreat_deity_id');
    }

    /** @return HasMany<RetreatProgress, $this> */
    public function progress(): HasMany
    {
        return $this->hasMany(RetreatProgress::class);
    }

    /**
     * La etapa en curso: la primera del orden que el usuario todavía no cerró.
     * Null cuando ya cerró todas, o cuando la deidad no tiene mantras
     * cargados todavía.
     */
    public function currentStage(): ?RetreatMantra
    {
        $closed = $this->progress()
            ->whereNotNull('completed_on')
            ->pluck('retreat_mantra_id')
            ->all();

        return $this->deity->mantras()
            ->whereNotIn('id', $closed)
            ->first();
    }
}
