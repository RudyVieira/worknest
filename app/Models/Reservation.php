<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Reservation extends Model
{
    use HasFactory;
    protected $fillable = [
        'user_id',
        'space_id',
        'number_of_people',
        'zap_appointment_id',
        'start_datetime',
        'end_datetime',
        'status',
        'expires_at',
        'stripe_payment_intent_id',
        'total_price',
        'paid_at',
    ];

    protected $casts = [
        'start_datetime' => 'datetime',
        'end_datetime' => 'datetime',
        'expires_at' => 'datetime',
        'paid_at' => 'datetime',
        'total_price' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function zapAppointment(): BelongsTo
    {
        return $this->belongsTo(\Zap\Models\SchedulePeriod::class, 'zap_appointment_id');
    }

    /**
     * Limit the query to the records the user may see in the back office.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleInPanelTo(Builder $query, User $user): void
    {
        if ($user->can('view_all_reservations')) {
            return;
        }

        $query->whereRelation('space', 'owner_id', $user->id);
    }

    /**
     * Reservations that hold their places: paid, or still waiting for their payment.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function holdingPlaces(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('status', 'PAID')
            ->orWhere(fn (Builder $query) => $query
                ->where('status', 'PENDING')
                ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))));
    }

    /**
     * Unpaid reservations whose places have been released.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function expired(Builder $query): void
    {
        $query->where('status', 'PENDING')->where('expires_at', '<=', now());
    }

    public function isExpired(): bool
    {
        return $this->status === 'PENDING' && $this->expires_at !== null && ! $this->expires_at->isFuture();
    }

    public function canBePaid(): bool
    {
        return $this->status === 'PENDING' && ! $this->isExpired() && ! $this->hasStarted();
    }

    public function canBeCancelled(): bool
    {
        return $this->status !== 'CANCELLED' && ! $this->isExpired() && ! $this->hasStarted();
    }

    public function hasStarted(): bool
    {
        return $this->start_datetime->isPast();
    }

    /**
     * Price in cents, as expected by Stripe (rounded: 19.99 * 100 is 1998.99… in floating point).
     */
    public function amountInCents(): int
    {
        return (int) round((float) $this->total_price * 100);
    }
}
