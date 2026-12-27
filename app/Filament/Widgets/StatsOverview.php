<?php

namespace App\Filament\Widgets;

use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

class StatsOverview extends BaseWidget
{
    // Refreshing every 5 seconds (the default) is not worth the load
    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $user = auth()->user();
        $isAdmin = $user->hasRole('admin');
        $isSpaceOwner = $user->hasRole('owner');

        $stats = [];

        if ($isAdmin) {
            $totalSpaces = Space::count();
            $totalUsers = User::count();
            $totalReservations = Reservation::count();
            $totalRevenue = $this->revenue(Reservation::query());

            $stats = [
                Stat::make('Total Espaces', $totalSpaces),
                Stat::make('Total Utilisateurs', $totalUsers),
                Stat::make('Total Réservations', $totalReservations),
                Stat::make('Revenus Total', number_format($totalRevenue, 2, ',', ' ') . ' €'),
            ];
        } elseif ($isSpaceOwner) {
            $ownedSpaceIds = $user->ownedSpaces()->pluck('id');
            $totalSpaces = $user->ownedSpaces()->count();
            $totalReservations = Reservation::whereIn('space_id', $ownedSpaceIds)->count();
            $totalRevenue = $this->revenue(Reservation::whereIn('space_id', $ownedSpaceIds));

            $stats = [
                Stat::make('Mes Espaces', $totalSpaces),
                Stat::make('Réservations au sein de vos espaces', $totalReservations),
                Stat::make('Revenus de vos espaces', number_format($totalRevenue, 2, ',', ' ') . ' €'),
            ];
        }

        return $stats;
    }

    /**
     * Payments received minus refunds: a paid reservation cancelled too late still counts.
     *
     * @param  Builder<Reservation>  $reservations
     */
    private function revenue(Builder $reservations): float
    {
        $paid = $reservations->whereNotNull('paid_at');

        return (float) $paid->sum('total_price') - (float) $paid->sum('refunded_amount');
    }
}
