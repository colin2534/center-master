<?php

namespace App\Services;

use App\Models\AiGatewayUserLimit;
use App\Models\User;
use App\Models\UserTransaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class GoofishAssistantSubscriptionService
{
    public function purchase(User $user): array
    {
        $price = round((float) config('goofish_assistant.monthly_price', 15), 4);
        $days = max(1, (int) config('goofish_assistant.duration_days', 30));

        return DB::transaction(function () use ($user, $price, $days) {
            $now = now();
            app(UserActions::class)->walletChange('balance', (int) $user->id, false, $price,
                '闲鱼助手月度会员', null, UserTransaction::TransactionType_GoofishAssistantSubscription,
                ['source' => 'goofish_assistant_subscription', 'duration_days' => $days], $now);
            $limit = AiGatewayUserLimit::query()->where('user_id', $user->id)->lockForUpdate()->first()
                ?? AiGatewayUserLimit::ensureForUser((int) $user->id);
            $startsAt = $limit->goofish_assistant_expires_at?->isFuture()
                ? $limit->goofish_assistant_expires_at->copy() : $now->copy();
            $limit->forceFill(['goofish_assistant_expires_at' => $startsAt->addDays($days)])->save();

            return $this->statusFor($user->fresh());
        });
    }

    public function isActive(AiGatewayUserLimit $limit): bool
    {
        return $limit->status === 'active'
            && $limit->goofish_assistant_expires_at instanceof Carbon
            && $limit->goofish_assistant_expires_at->isFuture();
    }

    public function statusFor(User $user): array
    {
        $limit = AiGatewayUserLimit::ensureForUser((int) $user->id);
        return [
            'active' => $this->isActive($limit),
            'expires_at' => $limit->goofish_assistant_expires_at?->toIso8601String(),
            'price' => round((float) config('goofish_assistant.monthly_price', 15), 2),
            'duration_days' => max(1, (int) config('goofish_assistant.duration_days', 30)),
        ];
    }
}
