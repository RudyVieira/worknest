<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Zap\Models\Concerns\HasSchedules;

class Space extends Model
{
    use HasFactory, HasSchedules;

    protected $fillable = [
        'name',
        'description',
        'image',
        'latitude',
        'longitude',
        'address',
        'capacity',
        'price_per_hour',
        'owner_id',
        'status',
    ];

    protected $casts = [
        'latitude' => 'decimal:6',
        'longitude' => 'decimal:6',
        'price_per_hour' => 'decimal:2',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function equipmentTypes(): BelongsToMany
    {
        return $this->belongsToMany(EquipmentType::class, 'space_equipment')
            ->withPivot('quantity')
            ->using(SpaceEquipment::class);
    }

    /**
     * Limit the query to the records the user may see in the back office.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleInPanelTo(Builder $query, User $user): void
    {
        if ($user->can('view_spaces')) {
            return;
        }

        $query->where('owner_id', $user->id);
    }

    /**
     * Remove dependent rows that have no meaning without the space.
     */
    protected static function booted(): void
    {
        static::deleting(function (Space $space): void {
            $space->equipmentTypes()->detach();
            $space->schedules()->get()->each->delete();
        });
    }
}
