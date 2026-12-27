<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\Space;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Zap\Enums\ScheduleTypes;
use Zap\Models\SchedulePeriod;

class SpaceAvailability
{
    /**
     * Upcoming slots of a day that still have room.
     *
     * @return Collection<int, array{start_time: string, end_time: string, duration: float, price: float, remaining_capacity: int}>
     */
    public function slots(Space $space, CarbonInterface $date): Collection
    {
        return $this->periods($space, $date)
            ->orderBy('start_time')
            ->get()
            ->map(function (SchedulePeriod $period) use ($space, $date): array {
                $start = $this->at($date, $period->start_time);
                $end = $this->at($date, $period->end_time);
                $hours = $start->diffInHours($end);

                return [
                    'starts_at' => $start,
                    'start_time' => $start->format('H:i'),
                    'end_time' => $end->format('H:i'),
                    'duration' => $hours,
                    'price' => round($space->price_per_hour * $hours, 2),
                    'remaining_capacity' => $this->remainingCapacity($space, $start, $end),
                ];
            })
            ->filter(fn (array $slot): bool => $slot['starts_at']->isFuture() && $slot['remaining_capacity'] > 0)
            ->values();
    }

    /**
     * Whether the space is open on a given day.
     */
    public function isOpenOn(Space $space, CarbonInterface $date): bool
    {
        return $this->periods($space, $date)->exists();
    }

    /**
     * Whether the times match an opening slot exactly. Accepting any range inside
     * a slot would allow one-minute bookings that block it for a few cents.
     */
    public function hasSlot(Space $space, CarbonInterface $start, CarbonInterface $end): bool
    {
        return $this->periods($space, $start)
            ->whereTime('start_time', $start->format('H:i:s'))
            ->whereTime('end_time', $end->format('H:i:s'))
            ->exists();
    }

    public function remainingCapacity(Space $space, CarbonInterface $start, CarbonInterface $end): int
    {
        $booked = Reservation::where('space_id', $space->id)
            ->where('status', '!=', 'CANCELLED')
            ->where('start_datetime', '<', $end)
            ->where('end_datetime', '>', $start)
            ->sum('number_of_people');

        return $space->capacity - (int) $booked;
    }

    /**
     * @return Builder<SchedulePeriod>
     */
    private function periods(Space $space, CarbonInterface $date): Builder
    {
        return SchedulePeriod::query()
            ->whereDate('date', $date)
            ->where('is_available', true)
            ->whereIn('schedule_id', $space->schedules()
                ->where('schedule_type', ScheduleTypes::AVAILABILITY)
                ->where('is_active', true)
                ->whereDate('start_date', '<=', $date)
                ->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $date))
                ->select('id'));
    }

    private function at(CarbonInterface $date, string $time): Carbon
    {
        return Carbon::parse($date->toDateString().' '.$time);
    }
}
