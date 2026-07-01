<?php

namespace App\Http\Controllers\Admin;

use App\Models\RechargePlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RechargeSettingController extends AdminBaseController
{
    public function index(): JsonResponse
    {
        return $this->Success([
            'plans' => RechargePlan::configuredPlans()->values(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'plans' => ['required', 'array', 'size:4'],
            'plans.*.recharge_amount' => ['required', 'numeric', 'min:0.01', 'max:999999'],
            'plans.*.credit_amount' => ['required', 'numeric', 'min:0.01', 'max:999999'],
        ]);

        $amounts = [];
        foreach ($validated['plans'] as $index => $plan) {
            $rechargeAmount = round((float) $plan['recharge_amount'], 2);
            $creditAmount = round((float) $plan['credit_amount'], 2);

            if ($creditAmount < $rechargeAmount) {
                throw ValidationException::withMessages([
                    "plans.{$index}.credit_amount" => '到账金额不能小于充值金额。',
                ]);
            }

            if (in_array($rechargeAmount, $amounts, true)) {
                throw ValidationException::withMessages([
                    "plans.{$index}.recharge_amount" => '四档充值金额不能重复。',
                ]);
            }

            $amounts[] = $rechargeAmount;
        }

        $plans = DB::transaction(fn () => RechargePlan::syncFourPlans($validated['plans']));

        return $this->Success([
            'plans' => $plans->values(),
        ], 'Recharge settings saved.');
    }
}
