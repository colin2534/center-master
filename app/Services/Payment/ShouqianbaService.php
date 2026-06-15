<?php

namespace App\Services\Payment;

use App\Exceptions\RunException;
use App\Models\Order;
use App\Models\PaymentApiLog;
use App\Models\UserTransaction;
use App\Models\UserWallet;
use App\Services\OrderAction;
use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ShouqianbaService
{
    public const CHANNEL_ID = 4;

    private ?array $runtimeState = null;

    public function isReady(): bool
    {
        $enabled = $this->runtimeValue('enabled', config('shouqianba.enabled', false));

        return filter_var($enabled, FILTER_VALIDATE_BOOLEAN)
            && trim((string) $this->runtimeValue('terminal_sn')) !== ''
            && trim((string) $this->runtimeValue('terminal_key')) !== '';
    }

    public function status(): array
    {
        return [
            'enabled' => filter_var($this->runtimeValue('enabled', config('shouqianba.enabled', false)), FILTER_VALIDATE_BOOLEAN),
            'ready' => $this->isReady(),
            'terminal_sn' => (string) $this->runtimeValue('terminal_sn'),
            'device_id' => (string) $this->runtimeValue('device_id'),
            'checkin_date' => (string) $this->runtimeValue('checkin_date'),
            'base_url' => (string) $this->runtimeValue('base_url'),
            'notify_url' => (string) $this->runtimeValue('notify_url'),
            'payways' => config('shouqianba.supported_payways', []),
        ];
    }

    public function activate(?string $activateCode = null): array
    {
        $payload = [
            'app_id' => $this->requireConfig('app_id'),
            'code' => trim((string) ($activateCode ?: $this->requireConfig('activate_code'))),
            'device_id' => $this->requireConfig('device_id'),
            'client_sn' => $this->requireConfig('device_id'),
            'name' => 'GEMSBABY AI Recharge',
            'os_info' => PHP_OS_FAMILY,
        ];

        $response = $this->post('/terminal/activate', $payload, $this->requireConfig('vendor_sn'), $this->requireConfig('vendor_key'));
        $biz = $response['biz_response'] ?? [];
        $data = $biz['data'] ?? $biz;

        if (($response['result_code'] ?? '') !== '200' || empty($data['terminal_sn']) || empty($data['terminal_key'])) {
            throw new RunException($this->messageFromResponse($response, '收钱吧终端激活失败'));
        }

        return [
            'terminal_sn' => (string) $data['terminal_sn'],
            'terminal_key' => (string) $data['terminal_key'],
            'raw' => $response,
        ];
    }

    public function persistActivation(array $activation, ?string $activateCode = null): void
    {
        $values = [
            'SHOUQIANBA_ENABLED' => 'true',
            'SHOUQIANBA_TERMINAL_SN' => (string) ($activation['terminal_sn'] ?? ''),
            'SHOUQIANBA_TERMINAL_KEY' => (string) ($activation['terminal_key'] ?? ''),
            'SHOUQIANBA_CHECKIN_DATE' => '',
        ];

        if ($activateCode !== null && trim($activateCode) !== '') {
            $values['SHOUQIANBA_ACTIVATE_CODE'] = trim($activateCode);
        }

        $this->persistEnvValues($values);
        $this->persistRuntimeState([
            'enabled' => true,
            'terminal_sn' => $values['SHOUQIANBA_TERMINAL_SN'],
            'terminal_key' => $values['SHOUQIANBA_TERMINAL_KEY'],
            'checkin_date' => '',
        ]);
        config([
            'shouqianba.enabled' => true,
            'shouqianba.terminal_sn' => $values['SHOUQIANBA_TERMINAL_SN'],
            'shouqianba.terminal_key' => $values['SHOUQIANBA_TERMINAL_KEY'],
            'shouqianba.checkin_date' => '',
        ]);
    }

    public function checkin(bool $force = false): array
    {
        if (!$this->isReady()) {
            throw new RunException('收钱吧终端未激活，无法签到');
        }

        $today = Carbon::now()->toDateString();
        if (!$force && (string) $this->runtimeValue('checkin_date') === $today) {
            return [
                'skipped' => true,
                'checkin_date' => $today,
                'terminal_sn' => (string) $this->runtimeValue('terminal_sn'),
            ];
        }

        $payload = [
            'terminal_sn' => $this->requireConfig('terminal_sn'),
            'device_id' => $this->requireConfig('device_id'),
            'os_info' => PHP_OS_FAMILY,
            'sdk_version' => app()->version(),
        ];

        $response = $this->post('/terminal/checkin', $payload, $this->requireConfig('terminal_sn'), $this->requireConfig('terminal_key'));
        $biz = $response['biz_response'] ?? [];
        $data = $biz['data'] ?? $biz;

        if (($response['result_code'] ?? '') !== '200' || empty($data['terminal_key'])) {
            throw new RunException($this->messageFromResponse($response, '收钱吧终端签到失败'));
        }

        $terminalKey = (string) $data['terminal_key'];
        $terminalSn = (string) ($data['terminal_sn'] ?? $this->runtimeValue('terminal_sn'));

        $this->persistEnvValues([
            'SHOUQIANBA_TERMINAL_SN' => $terminalSn,
            'SHOUQIANBA_TERMINAL_KEY' => $terminalKey,
            'SHOUQIANBA_CHECKIN_DATE' => $today,
        ]);
        $this->persistRuntimeState([
            'terminal_sn' => $terminalSn,
            'terminal_key' => $terminalKey,
            'checkin_date' => $today,
        ]);
        config([
            'shouqianba.terminal_sn' => $terminalSn,
            'shouqianba.terminal_key' => $terminalKey,
            'shouqianba.checkin_date' => $today,
        ]);

        return [
            'skipped' => false,
            'checkin_date' => $today,
            'terminal_sn' => $terminalSn,
            'raw' => $response,
        ];
    }

    public function precreate(Order $order, ?string $payway = null): array
    {
        if (!$this->isReady()) {
            throw new RunException('收钱吧正式商户未激活，暂不能生成收款码');
        }

        $this->ensureCheckedIn();

        $payway = $payway ?: (string) config('shouqianba.payway', '3');
        $amountFen = $this->amountToFen((float) $order->order_price);
        $payload = [
            'terminal_sn' => $this->requireConfig('terminal_sn'),
            'client_sn' => (string) $order->out_trade_no,
            'total_amount' => (string) $amountFen,
            'payway' => $payway,
            'sub_payway' => (string) config('shouqianba.sub_payway', '2'),
            'subject' => '鲸贝新媒体工作台余额充值',
            'operator' => (string) config('shouqianba.operator', 'GEMSBABY'),
            'description' => "余额充值 {$order->order_price} 元",
            'notify_url' => (string) config('shouqianba.notify_url'),
            'reflect' => json_encode(['order_id' => $order->id], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'goods_details' => [
                [
                    'goods_id' => 'balance_recharge',
                    'goods_name' => '余额充值',
                    'quantity' => 1,
                    'price' => $amountFen,
                    'promotion_type' => 0,
                ],
            ],
        ];

        $response = $this->post('/upay/v2/precreate', $payload, $this->requireConfig('terminal_sn'), $this->requireConfig('terminal_key'), $order);
        $biz = $response['biz_response'] ?? [];
        $data = $biz['data'] ?? [];

        if (($response['result_code'] ?? '') !== '200' || ($biz['result_code'] ?? '') !== 'PRECREATE_SUCCESS' || empty($data['qr_code'])) {
            throw new RunException($this->messageFromResponse($response, '收钱吧预下单失败'));
        }

        $order->channel = self::CHANNEL_ID;
        $order->channel_payment = bcdiv((string) ($data['net_amount'] ?? $amountFen), '100', 2);
        $this->fillChannelFields($order, $data);
        $order->channel_data = [
            'precreate' => $response,
        ];
        $order->save();

        return [
            'qr_code' => $data['qr_code'],
            'sn' => $data['sn'] ?? null,
            'client_sn' => $data['client_sn'] ?? $order->out_trade_no,
            'payway' => $data['payway'] ?? $payway,
            'order_status' => $data['order_status'] ?? null,
            'raw' => $response,
        ];
    }

    public function query(Order $order): array
    {
        if (!$this->isReady()) {
            throw new RunException('收钱吧终端未激活，无法查询订单');
        }

        $this->ensureCheckedIn();

        $payload = [
            'terminal_sn' => $this->requireConfig('terminal_sn'),
            'client_sn' => (string) $order->out_trade_no,
        ];

        return $this->post('/upay/v2/query', $payload, $this->requireConfig('terminal_sn'), $this->requireConfig('terminal_key'), $order);
    }

    public function syncQueryResult(Order $order, array $queryResponse, string $source = 'query'): Order
    {
        if (!$this->isCommunicationOk($queryResponse)) {
            return $order->refresh();
        }

        $bizCode = $this->bizResultCode($queryResponse);
        if ($bizCode !== null && !$this->isQueryBizOk($bizCode)) {
            if ($this->isTerminalFailure($order, $queryResponse)) {
                return $this->applyFailedResult($order, $queryResponse, $source);
            }

            return $order->refresh();
        }

        $data = $this->bizData($queryResponse);

        if ($this->isPaidOrderData($data)) {
            return $this->applyPaidResult($order, $data, $source);
        }

        if ($this->isTerminalFailure($order, $queryResponse)) {
            return $this->applyFailedResult($order, $queryResponse, $source);
        }

        return $order->refresh();
    }

    public function syncNotifyResult(Order $order, array $payload): Order
    {
        if ($this->isPaidOrderData($payload)) {
            return $this->applyPaidResult($order, $payload, 'notify');
        }

        if ($this->isTerminalFailure($order, $payload)) {
            return $this->applyFailedResult($order, $payload, 'notify');
        }

        return $order->refresh();
    }

    public function refund(Order $order, float $amount, ?string $refundRequestNo = null, ?string $operator = null): array
    {
        if (!$this->isReady()) {
            throw new RunException('收钱吧终端未激活，无法发起退款');
        }

        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new RunException('退款金额必须大于 0');
        }

        $refundRequestNo = $refundRequestNo ?: $this->makeRefundRequestNo($order);
        $this->assertLocalRefundAllowed($order, $amount, $refundRequestNo);
        $this->ensureCheckedIn();

        $payload = [
            'terminal_sn' => $this->requireConfig('terminal_sn'),
            'client_sn' => (string) $order->out_trade_no,
            'refund_request_no' => $refundRequestNo,
            'operator' => $operator ?: (string) config('shouqianba.operator', 'GEMSBABY'),
            'refund_amount' => (string) $this->amountToFen($amount),
            'reflect' => json_encode([
                'order_id' => $order->id,
                'refund_amount' => $amount,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];

        if ($order->channel_order_id) {
            $payload['sn'] = (string) $order->channel_order_id;
        }

        $response = $this->post('/upay/v2/refund', $payload, $this->requireConfig('terminal_sn'), $this->requireConfig('terminal_key'), $order);
        $biz = $response['biz_response'] ?? [];
        $data = $biz['data'] ?? [];
        $bizCode = (string) ($biz['result_code'] ?? '');

        $isSuccess = $this->isCommunicationOk($response)
            && $bizCode === 'REFUND_SUCCESS'
            && $this->isRefundFlowSuccess($data);

        if (!$isSuccess) {
            throw new RunException($this->messageFromResponse($response, '收钱吧退款失败'));
        }

        return $this->applyRefundResult($order, $amount, $refundRequestNo, $data ?: $biz, $response);
    }

    public function applyPaidResult(Order $order, array $paymentData, string $source): Order
    {
        return DB::transaction(function () use ($order, $paymentData, $source) {
            $locked = Order::query()
                ->where('id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== Order::status_WAIT_BUYER_PAY) {
                return $locked;
            }

            $paidFen = (int) ($paymentData['total_amount'] ?? 0);
            $expectedFen = $this->amountToFen((float) $locked->order_price);
            if ($paidFen > 0 && $paidFen !== $expectedFen) {
                Log::warning('shouqianba.amount_mismatch', [
                    'order_id' => $locked->id,
                    'expected_fen' => $expectedFen,
                    'paid_fen' => $paidFen,
                    'source' => $source,
                ]);
                throw new RunException('支付金额与订单金额不一致');
            }

            $channelData = $locked->channel_data ?: [];
            $channelData[$source] = $paymentData;

            $locked->buyer_pay_price = $locked->order_price;
            $locked->channel = self::CHANNEL_ID;
            $locked->channel_payment = $paidFen > 0 ? bcdiv((string) $paidFen, '100', 2) : $locked->order_price;
            $this->fillChannelFields($locked, $paymentData);
            $locked->channel_data = $channelData;
            $locked->save();

            OrderAction::toPayed($locked);

            return $locked->refresh();
        });
    }

    public function applyFailedResult(Order $order, array $paymentData, string $source): Order
    {
        return DB::transaction(function () use ($order, $paymentData, $source) {
            $locked = Order::query()
                ->where('id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== Order::status_WAIT_BUYER_PAY) {
                return $locked;
            }

            $channelData = $locked->channel_data ?: [];
            $channelData[$source] = $paymentData;
            $channelData['failed_at'] = Carbon::now()->toDateTimeString();

            $data = $paymentData['biz_response']['data'] ?? $paymentData;
            $this->fillChannelFields($locked, is_array($data) ? $data : []);
            $locked->channel = self::CHANNEL_ID;
            $locked->channel_data = $channelData;
            $locked->status = Order::status_TRADE_CLOSED;
            $locked->expired_at = $locked->expired_at ?: Carbon::now();
            $locked->save();

            return $locked->refresh();
        });
    }

    public function verifyNotifySignature(string $body, ?string $signature): bool
    {
        $publicKey = str_replace('\\n', "\n", trim((string) config('shouqianba.public_key', '')));
        if ($publicKey === '' || !$signature) {
            return false;
        }

        $key = openssl_pkey_get_public($publicKey);
        if ($key === false) {
            return false;
        }

        return openssl_verify($body, base64_decode($signature), $key, OPENSSL_ALGO_SHA256) === 1;
    }

    public function persistEnvValues(array $values): void
    {
        $path = base_path('.env');
        $content = file_exists($path) ? (string) file_get_contents($path) : '';

        foreach ($values as $key => $value) {
            $line = $key.'='.$value;
            if (preg_match('/^'.preg_quote($key, '/').'=.*/m', $content)) {
                $content = preg_replace('/^'.preg_quote($key, '/').'=.*/m', $line, $content);
            } else {
                $content = rtrim($content).PHP_EOL.$line.PHP_EOL;
            }
        }

        file_put_contents($path, $content);
    }

    private function ensureCheckedIn(): void
    {
        $this->checkin(false);
    }

    private function applyRefundResult(Order $order, float $amount, string $refundRequestNo, array $refundData, array $rawResponse): array
    {
        return DB::transaction(function () use ($order, $amount, $refundRequestNo, $refundData, $rawResponse) {
            $locked = Order::query()
                ->where('id', $order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existingRefundData = $locked->refund_data ?: [];
            foreach ($existingRefundData as $item) {
                if (($item['refund_request_no'] ?? '') === $refundRequestNo) {
                    return [
                        'order' => $locked,
                        'refund' => $item,
                        'raw' => $rawResponse,
                        'idempotent' => true,
                    ];
                }
            }

            if ($locked->goods_type === Order::goods_workflow) {
                $this->deductRechargeBalance($locked, $amount, $refundRequestNo, $refundData);
            }

            $record = [
                'refund_request_no' => $refundRequestNo,
                'amount' => $amount,
                'data' => $refundData,
                'refunded_at' => Carbon::now()->toDateTimeString(),
            ];
            $existingRefundData[] = $record;

            $locked->refund_price = round((float) ($locked->refund_price ?? 0) + $amount, 2);
            $locked->refund_data = $existingRefundData;

            if ($this->amountToFen((float) $locked->refund_price) >= $this->amountToFen((float) $locked->order_price)) {
                $locked->status = Order::status_Refund;
                $locked->refunded_at = Carbon::now();
            }

            $channelData = $locked->channel_data ?: [];
            $channelData['refunds'][] = $rawResponse;
            $locked->channel_data = $channelData;
            $this->fillChannelFields($locked, $refundData);
            $locked->save();

            return [
                'order' => $locked->refresh(),
                'refund' => $record,
                'raw' => $rawResponse,
                'idempotent' => false,
            ];
        });
    }

    private function assertLocalRefundAllowed(Order $order, float $amount, string $refundRequestNo): void
    {
        if (!in_array((int) $order->status, [
            Order::status_WAIT_SELLER_SEND_GOODS,
            Order::status_WAIT_BUYER_CONFIRM_GOODS,
            Order::status_FINISHED,
        ], true)) {
            throw new RunException('当前订单状态不允许退款');
        }

        foreach (($order->refund_data ?: []) as $item) {
            if (($item['refund_request_no'] ?? '') === $refundRequestNo) {
                return;
            }
        }

        $paid = (float) ($order->buyer_pay_price ?: $order->order_price);
        $refunded = (float) ($order->refund_price ?: 0);
        if ($this->amountToFen($amount) > $this->amountToFen($paid - $refunded)) {
            throw new RunException('退款金额超过订单可退金额');
        }

        if ($order->goods_type === Order::goods_workflow) {
            $wallet = UserWallet::query()->where('id', $order->user_id)->first();
            if (!$wallet || bccomp((string) $wallet->balance, (string) $amount, 4) < 0) {
                throw new RunException('用户余额不足，不能自动退款，请先人工核对');
            }
        }
    }

    private function isTerminalFailure(Order $order, array $response): bool
    {
        if ($order->expired_at && Carbon::parse($order->expired_at)->isPast()) {
            return true;
        }

        $biz = $response['biz_response'] ?? [];
        $data = $biz['data'] ?? [];
        $codes = [
            (string) ($response['result_code'] ?? ''),
            (string) ($biz['result_code'] ?? ''),
            (string) ($biz['error_code'] ?? ''),
            (string) ($data['order_status'] ?? ''),
            (string) ($data['status'] ?? ''),
        ];

        foreach ($codes as $code) {
            if ($code === '') {
                continue;
            }

            if (in_array($code, [
                'PAY_FAIL',
                'TRADE_TIMEOUT',
                'TRADE_CLOSED',
                'CANCELED',
                'CANCELLED',
                'EXPIRED',
                'CLOSED',
                'FAIL',
                'FAILED',
            ], true)) {
                return true;
            }
        }

        return false;
    }

    private function isCommunicationOk(array $response): bool
    {
        if (!array_key_exists('result_code', $response)) {
            return true;
        }

        return (string) $response['result_code'] === '200';
    }

    private function bizResultCode(array $response): ?string
    {
        $code = $response['biz_response']['result_code'] ?? null;

        return $code === null ? null : (string) $code;
    }

    private function bizData(array $response): array
    {
        $data = $response['biz_response']['data'] ?? $response;

        return is_array($data) ? $data : [];
    }

    private function isQueryBizOk(string $bizCode): bool
    {
        return in_array($bizCode, [
            'SUCCESS',
            'QUERY_SUCCESS',
            'TRADE_SUCCESS',
        ], true);
    }

    private function isPaidOrderData(array $data): bool
    {
        return (string) ($data['order_status'] ?? '') === 'PAID'
            && (string) ($data['status'] ?? '') === 'SUCCESS';
    }

    private function isRefundFlowSuccess(array $data): bool
    {
        $status = (string) ($data['status'] ?? '');
        if (!in_array($status, ['SUCCESS', 'REFUND_SUCCESS'], true)) {
            return false;
        }

        if (array_key_exists('client_tsn', $data) && trim((string) $data['client_tsn']) === '') {
            return false;
        }

        return true;
    }

    private function deductRechargeBalance(Order $order, float $amount, string $refundRequestNo, array $refundData): void
    {
        $wallet = UserWallet::query()
            ->where('id', $order->user_id)
            ->lockForUpdate()
            ->first();

        if (!$wallet || bccomp((string) $wallet->balance, (string) $amount, 4) < 0) {
            throw new RunException('用户余额不足，不能自动退款，请先人工核对');
        }

        $wallet->balance = bcsub((string) $wallet->balance, (string) $amount, 4);
        $wallet->save();

        $transaction = new UserTransaction();
        $transaction->user_id = $order->user_id;
        $transaction->point_type = 'balance';
        $transaction->type = false;
        $transaction->price = $amount;
        $transaction->order_id = $order->id;
        $transaction->detail = '余额充值退款';
        $transaction->transaction_type = UserTransaction::TransactionType_Order;
        $transaction->transaction_data = [
            'source' => 'shouqianba_refund',
            'refund_request_no' => $refundRequestNo,
            'refund_data' => $refundData,
        ];
        $transaction->transaction_at = Carbon::now();
        $transaction->save();
    }

    private function post(string $path, array $payload, string $sn, string $key, ?Order $order = null): array
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            throw new RunException('收钱吧请求编码失败');
        }

        $startedAt = microtime(true);
        $httpStatus = null;
        $json = null;
        $errorMessage = null;

        try {
            $response = $this->client()
                ->withHeaders([
                    'Authorization' => $sn.' '.md5($body.$key),
                    'Content-Type' => 'application/json',
                ])
                ->withBody($body, 'application/json')
                ->post(rtrim((string) config('shouqianba.base_url'), '/').$path);

            $httpStatus = $response->status();
            $json = $response->json();

            if (!is_array($json)) {
                $errorMessage = '收钱吧返回无法解析';
                throw new RunException($errorMessage);
            }

            if (!$response->successful()) {
                $errorMessage = $this->messageFromResponse($json, '收钱吧接口请求失败');
                throw new RunException($errorMessage);
            }

            return $json;
        } catch (\Throwable $e) {
            $errorMessage = $errorMessage ?: $e->getMessage();
            throw $e;
        } finally {
            $this->logApiCall(
                path: $path,
                payload: $this->maskPayload($payload),
                response: $json,
                httpStatus: $httpStatus,
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                errorMessage: $errorMessage,
                order: $order,
            );
        }
    }

    private function logApiCall(string $path, array $payload, ?array $response, ?int $httpStatus, int $durationMs, ?string $errorMessage, ?Order $order): void
    {
        try {
            if (!Schema::hasTable('payment_api_logs')) {
                return;
            }

            PaymentApiLog::create([
                'provider' => 'shouqianba',
                'order_id' => $order?->id,
                'out_trade_no' => $order?->out_trade_no ?? ($payload['client_sn'] ?? null),
                'endpoint' => $path,
                'method' => 'POST',
                'request_payload' => $payload,
                'response_payload' => $response,
                'http_status' => $httpStatus,
                'result_code' => $response['result_code'] ?? null,
                'biz_result_code' => $response['biz_response']['result_code'] ?? null,
                'success' => $errorMessage === null && ($httpStatus === null || $httpStatus < 400),
                'duration_ms' => $durationMs,
                'error_message' => $errorMessage,
            ]);
        } catch (\Throwable $e) {
            Log::warning('shouqianba.api_log_failed', ['message' => $e->getMessage()]);
        }
    }

    private function client(): PendingRequest
    {
        return Http::timeout((int) config('shouqianba.timeout', 20))
            ->acceptJson()
            ->asJson();
    }

    private function requireConfig(string $key): string
    {
        $value = trim((string) $this->runtimeValue($key));
        if ($value === '') {
            throw new RunException("收钱吧配置缺失：{$key}");
        }

        return $value;
    }

    private function amountToFen(float $amount): int
    {
        return (int) round($amount * 100);
    }

    private function makeRefundRequestNo(Order $order): string
    {
        return 'R'.Carbon::now()->format('ymdHis').Str::upper(Str::random(7));
    }

    private function fillChannelFields(Order $order, array $data): void
    {
        $order->channel_order_id = $data['sn'] ?? $order->channel_order_id;
        $order->channel_trade_no = $data['trade_no'] ?? $order->channel_trade_no;
        $order->channel_payway = isset($data['payway']) ? (string) $data['payway'] : $order->channel_payway;
        $order->channel_payway_name = $data['payway_name'] ?? $order->channel_payway_name;
        $order->channel_sub_payway = isset($data['sub_payway']) ? (string) $data['sub_payway'] : $order->channel_sub_payway;
        $order->channel_order_status = $data['order_status'] ?? $data['status'] ?? $order->channel_order_status;
    }

    private function maskPayload(array $payload): array
    {
        foreach (['code'] as $key) {
            if (isset($payload[$key])) {
                $payload[$key] = '***';
            }
        }

        return $payload;
    }

    private function runtimeValue(string $key, mixed $default = ''): mixed
    {
        $state = $this->readRuntimeState();

        return $state[$key] ?? config("shouqianba.{$key}", $default);
    }

    private function readRuntimeState(): array
    {
        if ($this->runtimeState !== null) {
            return $this->runtimeState;
        }

        $path = storage_path('app/shouqianba_terminal.json');
        if (!file_exists($path)) {
            return $this->runtimeState = [];
        }

        $json = json_decode((string) file_get_contents($path), true);

        return $this->runtimeState = is_array($json) ? $json : [];
    }

    private function persistRuntimeState(array $values): void
    {
        $state = array_merge($this->readRuntimeState(), $values);
        $path = storage_path('app/shouqianba_terminal.json');

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        file_put_contents($path, json_encode($state, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $this->runtimeState = $state;
    }

    private function messageFromResponse(array $response, string $fallback): string
    {
        $biz = $response['biz_response'] ?? [];

        return (string) (
            $biz['error_message']
            ?? $response['error_message']
            ?? $response['message']
            ?? $fallback
        );
    }
}
