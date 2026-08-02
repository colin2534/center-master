<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use App\Models\UserTransaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ReferralService
{
    public const RECHARGE_REWARD_AMOUNT = 2.00;

    public function bindReferrerByCode(User $user, ?string $referralCode): void
    {
        $referralCode = strtoupper(trim((string) $referralCode));
        if ($referralCode === '') {
            return;
        }

        if ((int) ($user->referrer_user_id ?? 0) > 0) {
            return;
        }

        $referrer = User::query()->where('referral_code', $referralCode)->first();
        if (! $referrer || (int) $user->id === (int) $referrer->id) {
            return;
        }

        $user->referrer_user_id = $referrer->id;
        $user->save();
    }

    public function ensureCode(User $user): string
    {
        if ($user->referral_code) {
            return (string) $user->referral_code;
        }

        $user->referral_code = User::generateReferralCode();
        $user->save();

        return (string) $user->referral_code;
    }

    public function rewardRecharge(Order $order): ?UserTransaction
    {
        $reward = self::RECHARGE_REWARD_AMOUNT;

        return DB::transaction(function () use ($order, $reward) {
            $buyer = User::query()
                ->where('id', $order->user_id)
                ->lockForUpdate()
                ->first();

            $referrerId = (int) ($buyer?->referrer_user_id ?? 0);
            if (! $buyer || $referrerId <= 0 || $referrerId === (int) $buyer->id) {
                return null;
            }

            $referrer = User::query()
                ->where('id', $referrerId)
                ->lockForUpdate()
                ->first();

            if (! $referrer) {
                return null;
            }

            $alreadyRewarded = UserTransaction::query()
                ->where('user_id', $referrerId)
                ->where('transaction_type', UserTransaction::TransactionType_ReferralReward)
                ->where('order_id', $order->id)
                ->where('transaction_data->source', 'referral_recharge_reward')
                ->exists();

            if ($alreadyRewarded) {
                return null;
            }

            $transaction = (new UserActions())->walletChange(
                point_type: 'balance',
                user_id: $referrerId,
                type: true,
                price: $reward,
                detail: '推荐用户充值奖励',
                order_id: $order->id,
                transaction_type: UserTransaction::TransactionType_ReferralReward,
                transaction_data: [
                    'source' => 'referral_recharge_reward',
                    'referred_user_id' => (int) $buyer->id,
                    'referrer_user_id' => $referrerId,
                    'order_id' => (int) $order->id,
                    'out_trade_no' => (string) $order->out_trade_no,
                    'reward_amount' => $reward,
                ],
                transaction_at: Carbon::now(),
            );

            $referrer->referral_reward_total = bcadd((string) ($referrer->referral_reward_total ?? 0), (string) $reward, 2);
            $referrer->save();

            return $transaction;
        });
    }
}
