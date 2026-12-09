<?php

namespace App\Http\Controllers\Internal\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Debt;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;

/**
 * Admin panel kartları (proje türü: hesap). İptal edilen kayıtlar sayılmaz.
 * `users` ve `matches_today` anahtarları panel ana sayfasındaki özetlerde de kullanılır.
 */
class AdminStatsController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $today = [now()->startOfDay(), now()->endOfDay()];
        $activeCustomers = Customer::whereNull('archived_at');

        $points = collect(range(6, 0))->map(function (int $daysAgo) {
            $day = now()->subDays($daysAgo);

            return [
                'date' => $day->toDateString(),
                'value' => Debt::whereBetween('date', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])->count(),
            ];
        })->all();

        return response()->json([
            'success' => true,
            'data' => [
                'cards' => [
                    ['key' => 'users', 'label' => 'Aktif müşteri', 'value' => (clone $activeCustomers)->count()],
                    ['key' => 'matches_today', 'label' => 'Bugünkü adisyon', 'value' => Debt::whereBetween('date', $today)->count()],
                    ['key' => 'payments_today', 'label' => 'Bugünkü tahsilat (TL)', 'value' => round((float) Payment::whereBetween('date', $today)->sum('amount'), 2)],
                    ['key' => 'receivable', 'label' => 'Toplam alacak (TL)', 'value' => round((float) (clone $activeCustomers)->where('balance', '>', 0)->sum('balance'), 2)],
                ],
                'series' => ['label' => 'Son 7 gün adisyon', 'points' => $points],
            ],
        ]);
    }
}
