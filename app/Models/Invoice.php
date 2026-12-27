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

    protected $fillable = [
        'user_id',
        'reservation_id',
        'amount',
        'invoice_pdf_url',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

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
