<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class RechargePlan extends Model
{
    protected $fillable = [
        'sort_order',
        'recharge_amount',
        'credit_amount',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'recharge_amount' => 'decimal:2',
            'credit_amount' => 'decimal:2',
        ];
    }

    public static function defaultPlans(): array
    {
        return [
            ['sort_order' => 1, 'recharge_amount' => 10.00, 'credit_amount' => 10.00],
            ['sort_order' => 2, 'recharge_amount' => 20.00, 'credit_amount' => 20.00],
            ['sort_order' => 3, 'recharge_amount' => 50.00, 'credit_amount' => 50.00],
            ['sort_order' => 4, 'recharge_amount' => 100.00, 'credit_amount' => 100.00],
        ];
    }

    public static function configuredPlans(): Collection
    {
        if (!Schema::hasTable('recharge_plans')) {
            return collect(self::defaultPlans());
        }

        $plans = self::query()
            ->orderBy('sort_order')
            ->get(['id', 'sort_order', 'recharge_amount', 'credit_amount']);

        if ($plans->isEmpty()) {
            return collect(self::defaultPlans());
        }

        return $plans->map(fn (self $plan) => [
            'id' => $plan->id,
            'sort_order' => $plan->sort_order,
            'recharge_amount' => round((float) $plan->recharge_amount, 2),
            'credit_amount' => round((float) $plan->credit_amount, 2),
        ]);
    }

    public static function syncFourPlans(array $plans): Collection
    {
        foreach (array_values($plans) as $index => $plan) {
            self::query()->updateOrCreate(
                ['sort_order' => $index + 1],
                [
                    'recharge_amount' => round((float) $plan['recharge_amount'], 2),
                    'credit_amount' => round((float) $plan['credit_amount'], 2),
                ]
            );
        }

        return self::configuredPlans();
    }
}
