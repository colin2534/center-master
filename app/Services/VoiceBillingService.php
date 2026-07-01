<?php

namespace App\Services;

use App\Exceptions\RunException;
use App\Models\UserTransaction;
use App\Models\UserWallet;
use Illuminate\Support\Facades\DB;

class VoiceBillingService
{
    public function voiceCloneFee(): float
    {
        return round((float) config('voice_clone.create_voice_fee', 5), 4);
    }

    public function estimateTts(string $text): array
    {
        $bytes = strlen($text);
        $usdPerMillionBytes = (float) config('voice_clone.tts_usd_per_million_bytes', 15);
        $usdCnyRate = (float) config('voice_clone.usd_cny_rate', 7.2);
        $multiplier = (float) config('voice_clone.tts_billing_multiplier', 5);
        $upstreamUsd = ($bytes / 1000000) * $usdPerMillionBytes;
        $upstreamCny = $upstreamUsd * $usdCnyRate;
        $billedAmount = round($upstreamCny * $multiplier, 4);

        return [
            'text_bytes' => $bytes,
            'upstream_usd' => round($upstreamUsd, 6),
            'upstream_cny' => round($upstreamCny, 4),
            'billing_multiplier' => $multiplier,
            'billed_amount' => $billedAmount,
        ];
    }

    public function assertEnoughBalance(int $userId, float $amount): void
    {
        $wallet = UserWallet::query()->firstOrCreate(['id' => $userId]);
        if (bccomp((string) $wallet->balance, (string) $amount, 4) < 0) {
            throw new RunException('账户余额不足，请先充值。');
        }
    }

    public function chargeVoiceClone(int $userId, array $context = []): array
    {
        $amount = $this->voiceCloneFee();
        $transaction = $this->debit($userId, $amount, 'Voice clone creation fee', [
            'source' => 'voice_clone',
            'billing_type' => 'create_voice',
        ] + $context);

        return [
            'billed_amount' => round($amount, 4),
            'transaction_id' => $transaction->id,
        ];
    }

    public function chargeTts(int $userId, string $text, array $context = []): array
    {
        $billing = $this->estimateTts($text);
        $amount = (float) $billing['billed_amount'];
        if ($amount <= 0) {
            return $billing + ['transaction_id' => null];
        }

        $transaction = $this->debit($userId, $amount, 'Fish Audio TTS fee', [
            'source' => 'voice_clone',
            'billing_type' => 'tts',
        ] + $billing + $context);

        return $billing + ['transaction_id' => $transaction->id];
    }

    private function debit(int $userId, float $amount, string $detail, array $transactionData): UserTransaction
    {
        return DB::transaction(function () use ($userId, $amount, $detail, $transactionData) {
            $wallet = UserWallet::query()->where('id', $userId)->lockForUpdate()->first();
            if (!$wallet) {
                $wallet = new UserWallet();
                $wallet->id = $userId;
                $wallet->balance = 0;
            }

            if (bccomp((string) $wallet->balance, (string) $amount, 4) < 0) {
                throw new RunException('账户余额不足，请先充值。');
            }

            $wallet->balance = bcsub((string) $wallet->balance, (string) $amount, 4);
            $wallet->total_consumption = bcadd((string) ($wallet->total_consumption ?? 0), (string) $amount, 4);
            $wallet->save();

            return UserTransaction::query()->create([
                'user_id' => $userId,
                'point_type' => 'balance',
                'type' => false,
                'price' => round($amount, 4),
                'order_id' => null,
                'detail' => $detail,
                'transaction_data' => $transactionData,
                'transaction_type' => UserTransaction::TransactionType_Voice,
                'transaction_at' => now(),
            ]);
        });
    }
}
