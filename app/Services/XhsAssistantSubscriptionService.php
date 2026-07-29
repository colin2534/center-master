<?php

namespace App\Services;

use App\Models\AiGatewayUserLimit;
use App\Models\User;
use App\Models\UserTransaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class XhsAssistantSubscriptionService
{
    public function purchase(User $user): array
    {
        $price = round((float) config('xhs_assistant.monthly_price', 15), 4);
        $durationDays = max(1, (int) config('xhs_assistant.duration_days', 30));

        return DB::transaction(function () use ($user, $price, $durationDays) {
            $actions = app(UserActions::class);
            $now = now();

            $actions->walletChange(
                'balance',
                (int) $user->id,
                false,
                $price,
                '小红书助手月度会员',
                null,
                UserTransaction::TransactionType_XhsAssistantSubscription,
                ['source' => 'xhs_assistant_subscription', 'duration_days' => $durationDays],
                $now
            );

            $limit = AiGatewayUserLimit::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first() ?? AiGatewayUserLimit::ensureForUser((int) $user->id);
            $startsAt = $limit->xhs_assistant_expires_at?->isFuture()
                ? $limit->xhs_assistant_expires_at->copy()
                : $now->copy();
            $limit->forceFill([
                'xhs_assistant_expires_at' => $startsAt->addDays($durationDays),
            ])->save();

            return $this->subscriptionData($limit->fresh(), $price);
        });
    }

    public function statusFor(User $user): array
    {
        $limit = AiGatewayUserLimit::ensureForUser((int) $user->id);

        return $this->subscriptionData($limit, (float) config('xhs_assistant.monthly_price', 15));
    }

    public function isActive(AiGatewayUserLimit $limit): bool
    {
        return $limit->status === 'active'
            && $limit->xhs_assistant_expires_at instanceof Carbon
            && $limit->xhs_assistant_expires_at->isFuture();
    }

    private function subscriptionData(AiGatewayUserLimit $limit, float $price): array
    {
        return [
            'active' => $this->isActive($limit),
            'expires_at' => $limit->xhs_assistant_expires_at?->toIso8601String(),
            'price' => round($price, 2),
            'duration_days' => max(1, (int) config('xhs_assistant.duration_days', 30)),
        ];
    }
}
