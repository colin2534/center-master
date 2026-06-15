<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\RunException;
use App\Models\Order;
use App\Models\PaymentApiLog;
use App\Services\Payment\ShouqianbaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ShouqianbaController extends AdminBaseController
{
    public function status(ShouqianbaService $service): JsonResponse
    {
        $status = $service->status();

        return $this->Success([
            'enabled' => $status['enabled'],
            'ready' => $status['ready'],
            'terminal_sn' => $this->mask($status['terminal_sn']),
            'device_id' => $status['device_id'],
            'checkin_date' => $status['checkin_date'],
            'base_url' => $status['base_url'],
            'notify_url' => $status['notify_url'],
            'payways' => $status['payways'],
        ]);
    }

    public function activate(Request $request, ShouqianbaService $service): JsonResponse
    {
        $validated = $request->validate([
            'activation_code' => ['nullable', 'string', 'max:64'],
        ]);

        try {
            $activationCode = trim((string) ($validated['activation_code'] ?? ''));
            $result = $service->activate($activationCode !== '' ? $activationCode : null);
            $service->persistActivation($result, $activationCode !== '' ? $activationCode : null);

            return $this->Success([
                'terminal_sn' => $this->mask($result['terminal_sn']),
                'ready' => $service->isReady(),
            ], '收钱吧终端激活成功');
        } catch (RunException $e) {
            return $this->Error($e->getMessage());
        }
    }

    public function checkin(ShouqianbaService $service): JsonResponse
    {
        try {
            $result = $service->checkin(true);

            return $this->Success([
                'terminal_sn' => $this->mask((string) ($result['terminal_sn'] ?? '')),
                'checkin_date' => $result['checkin_date'] ?? null,
                'skipped' => $result['skipped'] ?? false,
            ], '收钱吧终端签到成功');
        } catch (RunException $e) {
            return $this->Error($e->getMessage());
        }
    }

    public function refund(Request $request, Order $order, ShouqianbaService $service): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'refund_request_no' => ['nullable', 'string', 'max:20'],
            'operator' => ['nullable', 'string', 'max:64'],
        ]);

        try {
            $result = $service->refund(
                order: $order,
                amount: round((float) $validated['amount'], 2),
                refundRequestNo: isset($validated['refund_request_no']) ? (string) $validated['refund_request_no'] : null,
                operator: isset($validated['operator']) ? (string) $validated['operator'] : null,
            );

            return $this->Success([
                'order_id' => $result['order']->id,
                'out_trade_no' => $result['order']->out_trade_no,
                'refund_price' => (float) $result['order']->refund_price,
                'status' => $result['order']->status,
                'refund' => $result['refund'],
                'idempotent' => $result['idempotent'],
            ], '退款处理完成');
        } catch (RunException $e) {
            return $this->Error($e->getMessage());
        }
    }

    public function logs(Request $request): JsonResponse
    {
        $logs = PaymentApiLog::query()
            ->when($request->filled('order_id'), fn ($query) => $query->where('order_id', (int) $request->input('order_id')))
            ->when($request->filled('out_trade_no'), fn ($query) => $query->where('out_trade_no', (string) $request->input('out_trade_no')))
            ->latest()
            ->paginate((int) $request->input('per_page', 20));

        return $this->Success([
            'list' => collect($logs->items())->map(fn (PaymentApiLog $log) => [
                'id' => $log->id,
                'provider' => $log->provider,
                'order_id' => $log->order_id,
                'out_trade_no' => $log->out_trade_no,
                'endpoint' => $log->endpoint,
                'method' => $log->method,
                'http_status' => $log->http_status,
                'result_code' => $log->result_code,
                'biz_result_code' => $log->biz_result_code,
                'success' => $log->success,
                'duration_ms' => $log->duration_ms,
                'error_message' => $log->error_message,
                'request_payload' => $log->request_payload,
                'response_payload' => $log->response_payload,
                'created_at' => optional($log->created_at)->format(DATE_W3C),
            ]),
            'total' => $logs->total(),
            'current_page' => $logs->currentPage(),
            'last_page' => $logs->lastPage(),
        ]);
    }

    private function mask(string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (strlen($value) <= 8) {
            return str_repeat('*', strlen($value));
        }

        return Str::substr($value, 0, 4).'****'.Str::substr($value, -4);
    }
}
