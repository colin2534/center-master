<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Payment\ShouqianbaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ShouqianbaNotifyController extends Controller
{
    public function __invoke(Request $request, ShouqianbaService $shouqianba)
    {
        $body = $request->getContent();
        $signature = $request->header('Authorization');

        if (!$shouqianba->verifyNotifySignature($body, $signature)) {
            Log::warning('shouqianba.notify.invalid_signature');
            return response('invalid signature', 400);
        }

        $payload = json_decode($body, true);
        if (!is_array($payload)) {
            return response('invalid body', 400);
        }

        $clientSn = (string) ($payload['client_sn'] ?? '');
        $order = Order::query()->where('out_trade_no', $clientSn)->first();
        if (!$order) {
            Log::warning('shouqianba.notify.order_missing', ['client_sn' => $clientSn]);
            return response('success');
        }

        try {
            $shouqianba->syncNotifyResult($order, $payload);
        } catch (\Throwable $e) {
            report($e);
            return response('failed', 500);
        }

        return response('success');
    }
}
