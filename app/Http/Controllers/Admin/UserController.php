<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Models\UserTransaction;
use App\Services\UserActions;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserController extends AdminBaseController
{
    public function index(Request $request): JsonResponse
    {
        $keyword = trim((string) $request->input('keyword', ''));

        $users = User::query()
            ->with('wallet')
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where(function ($builder) use ($keyword) {
                    $builder
                        ->where('phone', 'like', "%{$keyword}%")
                        ->orWhere('nick_name', 'like', "%{$keyword}%");

                    if (is_numeric($keyword)) {
                        $builder->orWhere('id', (int) $keyword);
                    }
                });
            })
            ->latest()
            ->paginate((int) $request->input('per_page', 20));

        $items = collect($users->items())->map(function (User $user) {
            return [
                'id' => $user->id,
                'phone' => $user->phone,
                'nick_name' => $user->nick_name,
                'group_id' => $user->group_id,
                'created_at' => optional($user->created_at)->format(DATE_W3C),
                'wallet' => [
                    'balance' => (float) ($user->wallet?->balance ?? 0),
                    'balance_locked' => (float) ($user->wallet?->balance_locked ?? 0),
                    'total_consumption' => (float) ($user->wallet?->total_consumption ?? 0),
                ],
            ];
        });

        return $this->Success([
            'list' => $items,
            'total' => $users->total(),
            'current_page' => $users->currentPage(),
            'last_page' => $users->lastPage(),
        ]);
    }

    public function recharge(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'note' => ['nullable', 'string', 'max:120'],
        ]);

        $user = User::findOrFail($id);
        $amount = round((float) $validated['amount'], 2);
        $note = trim((string) ($validated['note'] ?? ''));
        $detail = $note !== '' ? "后台充值：{$note}" : '后台人工充值';

        $transaction = DB::transaction(function () use ($user, $amount, $detail) {
            return (new UserActions())->walletChange(
                point_type: 'balance',
                user_id: (int) $user->id,
                type: true,
                price: $amount,
                detail: $detail,
                order_id: null,
                transaction_type: UserTransaction::TransactionType_SystemGift,
                transaction_data: [
                    'source' => 'admin_manual_recharge',
                    'point_type' => 'balance',
                    'amount' => $amount,
                ],
                transaction_at: Carbon::now(),
            );
        });

        $user->load('wallet');

        return $this->Success([
            'transaction_id' => $transaction->id,
            'user' => [
                'id' => $user->id,
                'phone' => $user->phone,
                'nick_name' => $user->nick_name,
                'wallet' => [
                    'balance' => (float) ($user->wallet?->balance ?? 0),
                    'balance_locked' => (float) ($user->wallet?->balance_locked ?? 0),
                    'total_consumption' => (float) ($user->wallet?->total_consumption ?? 0),
                ],
            ],
        ], '充值成功');
    }
}
