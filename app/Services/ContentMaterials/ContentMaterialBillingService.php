<?php

namespace App\Services\ContentMaterials;

use App\Exceptions\RunException;
use App\Models\UserTransaction;
use App\Models\UserWallet;
use App\Services\UserActions;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ContentMaterialBillingService
{
    public const ACCOUNT_ADD_FEE = 0.50;
    public const MATERIAL_SYNC_FEE = 0.02;
    public const TRANSCRIPTION_FEE = 0.03;

    public function ensureBalance(int $userId, float $amount): void
    {
        $wallet = UserWallet::query()->firstOrCreate(['id' => $userId]);
        if (bccomp((string) $wallet->balance, (string) $amount, 4) < 0) {
            throw new RunException('当前余额不足，请充值后再继续。');
        }
    }

    public function chargeAccountAdd(int $userId, int $sourceId): void
    {
        $this->charge($userId, self::ACCOUNT_ADD_FEE, '新增对标账号', [
            'source' => 'content_materials', 'action' => 'benchmark_account_add', 'content_source_id' => $sourceId,
        ]);
    }

    public function chargeMaterialSync(int $userId, int $count, int $sourceId): float
    {
        if ($count < 1) return 0.0;
        $amount = round(self::MATERIAL_SYNC_FEE * $count, 4);
        $this->charge($userId, $amount, "同步采集素材 {$count} 条", [
            'source' => 'content_materials', 'action' => 'material_sync', 'content_source_id' => $sourceId, 'material_count' => $count,
        ]);
        return $amount;
    }

    public function chargeLinkExtraction(int $userId, int $materialId): void
    {
        $this->charge($userId, self::MATERIAL_SYNC_FEE, '视频链接解析', [
            'source' => 'content_materials', 'action' => 'video_link_extract', 'content_material_id' => $materialId,
        ]);
    }

    public function chargeTranscription(int $userId, int $materialId): void
    {
        $this->charge($userId, self::TRANSCRIPTION_FEE, '素材口播转录', [
            'source' => 'content_materials', 'action' => 'material_transcription', 'content_material_id' => $materialId,
        ]);
    }

    private function charge(int $userId, float $amount, string $detail, array $data): void
    {
        DB::transaction(function () use ($userId, $amount, $detail, $data) {
            app(UserActions::class)->walletChange(
                point_type: 'balance', user_id: $userId, type: false, price: $amount,
                detail: $detail, order_id: null,
                transaction_type: UserTransaction::TransactionType_ContentMaterial,
                transaction_data: $data, transaction_at: Carbon::now(),
            );
        });
    }
}
