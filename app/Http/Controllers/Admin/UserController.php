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
    public function store(Request $request): JsonResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:10', 'max:255'],
        ]);
        $user = DB::transaction(function () use ($data) {
            $user = User::create(['email' => $data['email'], 'password' => $data['password'], 'nick_name' => $data['email']]);
            $user->wallet()->create();
            return $user;
        });
        return $this->Success(['id' => $user->id, 'email' => $user->email], '账号已创建');
    }

    public function index(Request $request): JsonResponse
    {
        $keyword = trim((string) $request->input('keyword', ''));

        $users = User::query()
            ->with('wallet')
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where(function ($builder) use ($keyword) {
                    $builder
                        ->where('phone', 'like', "%{$keyword}%")
                        ->orWhere('nick_name', 'like', "%{$keyword}%")
                        ->orWhere('email', 'like', "%{$keyword}%");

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
                'email' => $user->email,
                'nick_name' => $user->nick_name,
                'group_id' => $user->group_id,
                'referrer_user_id' => $user->referrer_user_id,
                'referral_reward_total' => (float) ($user->referral_reward_total ?? 0),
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

    public function transactions(Request $request): JsonResponse
    {
        $keyword = trim((string) $request->input('keyword', ''));
        $perPage = min(100, max(10, (int) $request->input('per_page', 20)));

        $query = UserTransaction::query()
            ->with(['user', 'order'])
            ->where('point_type', 'balance')
            ->when($keyword !== '', function ($builder) use ($keyword) {
                $builder->where(function ($q) use ($keyword) {
                    $q->where('detail', 'like', "%{$keyword}%")
                        ->orWhereHas('user', function ($userQuery) use ($keyword) {
                            $userQuery
                                ->where('phone', 'like', "%{$keyword}%")
                                ->orWhere('nick_name', 'like', "%{$keyword}%")
                                ->orWhere('name', 'like', "%{$keyword}%");

                            if (is_numeric($keyword)) {
                                $userQuery->orWhere('id', (int) $keyword);
                            }
                        })
                        ->orWhereHas('order', function ($orderQuery) use ($keyword) {
                            $orderQuery
                                ->where('out_trade_no', 'like', "%{$keyword}%")
                                ->orWhere('channel_order_id', 'like', "%{$keyword}%")
                                ->orWhere('channel_trade_no', 'like', "%{$keyword}%");
                        });

                    if (is_numeric($keyword)) {
                        $q->orWhere('id', (int) $keyword)
                            ->orWhere('user_id', (int) $keyword)
                            ->orWhere('order_id', (int) $keyword);
                    }
                });
            })
            ->when($request->filled('direction'), function ($q) use ($request) {
                $direction = (string) $request->input('direction');
                if ($direction === 'income') {
                    $q->where('type', true);
                } elseif ($direction === 'expense') {
                    $q->where('type', false);
                }
            })
            ->when($request->filled('transaction_type'), fn ($q) => $q->where('transaction_type', (int) $request->input('transaction_type')))
            ->when($request->filled('created_from'), function ($q) use ($request) {
                $q->where('transaction_at', '>=', Carbon::parse((string) $request->input('created_from'))->startOfDay());
            })
            ->when($request->filled('created_to'), function ($q) use ($request) {
                $q->where('transaction_at', '<=', Carbon::parse((string) $request->input('created_to'))->endOfDay());
            })
            ->latest('transaction_at')
            ->latest('id');

        $transactions = $query->paginate($perPage);

        return $this->Success([
            'list' => collect($transactions->items())->map(function (UserTransaction $transaction) {
                $data = is_array($transaction->transaction_data) ? $transaction->transaction_data : [];

                return [
                    'id' => $transaction->id,
                    'user_id' => $transaction->user_id,
                    'user_name' => $transaction->user?->nick_name ?: ($transaction->user?->name ?: ''),
                    'user_phone' => $transaction->user?->phone,
                    'point_type' => $transaction->point_type,
                    'type' => (bool) $transaction->type,
                    'direction' => $transaction->type ? '收入' : '支出',
                    'price' => (float) $transaction->price,
                    'detail' => $transaction->detail,
                    'order_id' => $transaction->order_id,
                    'out_trade_no' => $transaction->order?->out_trade_no
                        ?? ($data['out_trade_no'] ?? $data['order_no'] ?? null),
                    'transaction_type' => (int) $transaction->transaction_type,
                    'transaction_type_text' => $this->transactionTypeText((int) $transaction->transaction_type),
                    'source' => (string) ($data['source'] ?? ''),
                    'transaction_data' => $data,
                    'transaction_at' => optional($transaction->transaction_at)->format(DATE_W3C),
                    'created_at' => optional($transaction->created_at)->format(DATE_W3C),
                ];
            })->values(),
            'total' => $transactions->total(),
            'current_page' => $transactions->currentPage(),
            'last_page' => $transactions->lastPage(),
            'filters' => [
                'transaction_types' => [
                    ['value' => UserTransaction::TransactionType_Order, 'label' => '订单充值'],
                    ['value' => UserTransaction::TransactionType_SystemGift, 'label' => '后台充值'],
                    ['value' => UserTransaction::TransactionType_AiGateway, 'label' => '模型扣费'],
                    ['value' => UserTransaction::TransactionType_workflow, 'label' => '工作流扣费'],
                    ['value' => UserTransaction::TransactionType_Voice, 'label' => '声音扣费'],
                    ['value' => UserTransaction::TransactionType_ContentMaterial, 'label' => '素材扣费'],
                    ['value' => UserTransaction::TransactionType_ReferralReward, 'label' => '推荐奖励'],
                ],
            ],
        ]);
    }

    private function transactionTypeText(int $type): string
    {
        return match ($type) {
            UserTransaction::TransactionType_Order => '订单充值',
            UserTransaction::TransactionType_SystemGift => '后台充值',
            UserTransaction::TransactionType_AiGateway => '模型扣费',
            UserTransaction::TransactionType_workflow => '工作流扣费',
            UserTransaction::TransactionType_Voice => '声音扣费',
            UserTransaction::TransactionType_ContentMaterial => '素材扣费',
            UserTransaction::TransactionType_ReferralReward => '推荐奖励',
            UserTransaction::TransactionType_AgentSharing => '代理分成',
            UserTransaction::TransactionType_cashout => '余额提现',
            default => '未知流水',
        };
    }
}
