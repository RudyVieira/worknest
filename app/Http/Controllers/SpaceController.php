<?php

namespace App\Http\Controllers;

use App\Models\Reservation;
use App\Models\Space;
use App\Services\ReservationPayment;
use App\Services\SpaceAvailability;
use App\Services\StripeGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Number;
use Illuminate\View\View;
use Stripe\Exception\ApiErrorException;
use Stripe\PaymentIntent;
use Zap\Enums\ScheduleTypes;

class SpaceController extends Controller
{
    public function __construct(private readonly SpaceAvailability $availability) {}

    /**
     * Display a listing of available spaces.
     */
    public function index(Request $request): View
    {
        // Invalid filters are ignored: this is a public page, often reached from a link
        $filters = Validator::make($request->query(), [
            'search' => ['nullable', 'string', 'max:100'],
            'capacity' => ['nullable', 'integer', 'min:1'],
        ])->valid();

        $search = $filters['search'] ?? null;
        $capacity = $filters['capacity'] ?? null;

        $spaces = Space::with('equipmentTypes')
            ->where('status', 'AVAILABLE')
            ->when($search, fn ($query) => $query->whereAny(['name', 'description', 'address'], 'like', "%{$search}%"))
            ->when($capacity, fn ($query) => $query->where('capacity', '>=', $capacity))
            ->paginate(9)
            ->withQueryString();

        $markers = Space::where('status', 'AVAILABLE')
            ->get(['id', 'name', 'address', 'latitude', 'longitude', 'price_per_hour', 'capacity'])
            ->map(fn (Space $space): array => [
                'name' => $space->name,
                'address' => $space->address,
                'latitude' => (float) $space->latitude,
                'longitude' => (float) $space->longitude,
                'price' => Number::currency((float) $space->price_per_hour, 'EUR', app()->getLocale()),
                'capacity' => $space->capacity,
                'url' => route('spaces.show', $space),
            ]);

        return view('spaces.index', compact('spaces', 'markers', 'search', 'capacity'));
    }

    /**
     * Display the specified space with its availability calendar.
     */
    public function show(Request $request, Space $space): View
    {
        abort_unless($space->status === 'AVAILABLE' || $request->user()?->can('view', $space), 404);

        $space->load('owner', 'equipmentTypes');

        $date = $this->requestedDate($request);
        $availableSlots = $this->availability->slots($space, $date);

        $nextDays = collect(range(0, 6))->map(function (int $offset) use ($space): array {
            $day = today()->addDays($offset);

            return [
                'date' => $day->toDateString(),
                'day_name' => $day->isoFormat('ddd'),
                'day_number' => $day->day,
                'has_availability' => $this->availability->isOpenOn($space, $day),
            ];
        });

        return view('spaces.show', [
            'space' => $space,
            'availableSlots' => $availableSlots,
            'date' => $date->toDateString(),
            'nextDays' => $nextDays,
        ]);
    }

    /**
     * Store a new reservation (booking).
     */
    public function book(Request $request, Space $space): RedirectResponse
    {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'number_of_people' => ['required', 'integer', 'min:1', 'max:'.$space->capacity],
        ]);

        if ($space->status !== 'AVAILABLE') {
            return back()->with('error', 'Cet espace n\'est pas disponible pour le moment.');
        }

        $start = Carbon::parse("{$validated['date']} {$validated['start_time']}");
        $end = Carbon::parse("{$validated['date']} {$validated['end_time']}");

        if ($start->isPast() || ! $this->availability->hasSlot($space, $start, $end)) {
            return back()->with('error', 'Ce créneau n\'est pas disponible.');
        }

        $people = (int) $validated['number_of_people'];

        $reservation = DB::transaction(function () use ($space, $start, $end, $people): ?Reservation {
            // Locks the space so that two simultaneous bookings cannot exceed its capacity
            Space::whereKey($space->id)->lockForUpdate()->first();

            if ($people > $this->availability->remainingCapacity($space, $start, $end)) {
                return null;
            }

            $totalPrice = round($space->price_per_hour * $start->diffInHours($end) * $people, 2);

            $period = $space->schedules()->firstOrCreate([
                'schedule_type' => ScheduleTypes::APPOINTMENT,
                'start_date' => $start->toDateString(),
            ], [
                'name' => 'Réservations',
                'description' => 'Créneaux réservés',
                'is_active' => true,
            ])->periods()->create([
                'date' => $start->toDateString(),
                'start_time' => $start->format('H:i'),
                'end_time' => $end->format('H:i'),
                'is_available' => false,
                'metadata' => ['user_id' => auth()->id(), 'price' => $totalPrice],
            ]);

            return Reservation::create([
                'user_id' => auth()->id(),
                'space_id' => $space->id,
                'number_of_people' => $people,
                'zap_appointment_id' => $period->id,
                'start_datetime' => $start,
                'end_datetime' => $end,
                'status' => 'PENDING',
                'total_price' => $totalPrice,
            ]);
        });

        if (! $reservation) {
            return back()->with('error', 'Ce créneau n\'a plus assez de places disponibles.');
        }

        return redirect()->route('payment.show', $reservation)
            ->with('success', 'Réservation créée ! Procédez au paiement pour confirmer.');
    }

    /**
     * Show user's reservations.
     */
    public function myReservations(): View
    {
        $reservations = Reservation::with(['space', 'invoice'])
            ->where('user_id', auth()->id())
            ->orderBy('start_datetime', 'desc')
            ->paginate(10);

        return view('reservations.index', compact('reservations'));
    }

    /**
     * Show a specific reservation.
     */
    public function showReservation(Request $request, Reservation $reservation): View
    {
        abort_unless(
            $reservation->user_id === $request->user()->id || $request->user()->can('view', $reservation),
            403,
            'Non autorisé',
        );

        $reservation->load(['space', 'user', 'invoice']);

        return view('reservations.show', compact('reservation'));
    }

    /**
     * Cancel a reservation.
     */
    public function cancelReservation(Reservation $reservation, StripeGateway $stripe, ReservationPayment $payment): RedirectResponse
    {
        abort_unless($reservation->user_id === auth()->id(), 403, 'Non autorisé');

        if ($reservation->status === 'CANCELLED') {
            return back()->with('error', 'Cette réservation est déjà annulée.');
        }

        if ($reservation->hasStarted()) {
            return back()->with('error', 'Cette réservation a déjà commencé : elle ne peut plus être annulée.');
        }

        // Close the pending payment first, so that a cancelled reservation can no longer be paid
        if ($reservation->status === 'PENDING' && $reservation->stripe_payment_intent_id && $stripe->isConfigured()) {
            try {
                $intent = $stripe->retrieveIntent($reservation->stripe_payment_intent_id);

                if ($intent->status === PaymentIntent::STATUS_SUCCEEDED) {
                    $payment->confirm($reservation, $intent);

                    return back()->with('error', 'Le paiement de cette réservation vient d\'aboutir. Elle est maintenant confirmée.');
                }

                if ($intent->status !== PaymentIntent::STATUS_CANCELED) {
                    $stripe->cancelIntent($intent->id);
                }
            } catch (ApiErrorException $e) {
                report($e);

                return back()->with('error', 'La réservation n\'a pas pu être annulée. Veuillez réessayer plus tard.');
            }
        }

        $reservation->update(['status' => 'CANCELLED']);
        $reservation->zapAppointment?->update(['is_available' => true]);

        return back()->with('success', 'Réservation annulée avec succès.');
    }

    private function requestedDate(Request $request): Carbon
    {
        $valid = Validator::make($request->query(), [
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before:+1 year'],
        ])->passes();

        return $valid ? Carbon::parse($request->query('date')) : today();
    }
}
