<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    use HasFactory;
    const UPDATED_AT = null;

    public const string INVOICE = 'INVOICE';

    public const string CREDIT_NOTE = 'CREDIT_NOTE';

    protected $fillable = [
        'type',
        'number',
        'user_id',
        'reservation_id',
        'amount',
        'vat_rate',
        'details',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'vat_rate' => 'decimal:2',
        'details' => 'array',
    ];

    public function label(): string
    {
        return $this->type === self::CREDIT_NOTE ? 'Avoir' : 'Facture';
    }

    /**
     * Prices include VAT: the amount without it is deduced from the total.
     */
    public function amountWithoutVat(): float
    {
        return round((float) $this->amount / (1 + (float) $this->vat_rate / 100), 2);
    }

    public function vatAmount(): float
    {
        return round((float) $this->amount - $this->amountWithoutVat(), 2);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * Limit the query to the records the user may see in the back office.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleInPanelTo(Builder $query, User $user): void
    {
        if ($user->can('view_all_invoices')) {
            return;
        }

        $query->whereRelation('reservation.space', 'owner_id', $user->id);
    }
}
