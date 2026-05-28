<?php

namespace App\Services;

use App\Exceptions\RunException;
use App\Models\User;
use App\Models\UserTransaction;
use App\Models\UserWallet;
use App\Structs\Package;
use Carbon\Carbon;

/**
 * 用户操作服务，大部分操作要求在事务内进行
 */
class UserActions
{
    /**
     * 事务操作：修改用户账户余额
     * 先创建变动记录，再修改值
     * @param  'balance'|'balance_locked'|'workflow_points' $point_type 要操作哪个积分 balance:余额 balance_locked:锁定余额 workflow_points:工作流算力积分
     * @param  int  $user_id  要操作的用户，必须为事务内锁定查询
     * @param  bool  $type  true=增加余额，false=扣除余额
     * @param  float  $price  操作金额
     * @param  string  $detail  操作理由
     * @param  int|null  $order_id  对应订单号，可不传
     * @param  int  $transaction_type  操作类型
     * @param  array|Package  $transaction_data  操作记录数据
     * @param  Carbon  $transaction_at  操作日期时间
     *
     * @throws RunException
     */
    public function walletChange(
        string $point_type,
        int $user_id,
        bool $type,
        float $price,
        string $detail,
        ?int $order_id,
        int $transaction_type,
        array|Package $transaction_data,
        Carbon $transaction_at
    ): UserTransaction {
        if (!in_array($point_type, [
            'balance',
            'balance_locked',
            'workflow_points',
        ])) throw new RunException('积分类型错误');

        // 检查交易类型是否已注册
        if (! in_array($transaction_type, array_keys(UserTransaction::TransactionType_List))) {
            throw new RunException('操作类型未注册');
        }

        // 积分不能为负数
        if ($price < 0) {
            throw new RunException('钱包操作金额不得为负值');
        }

        $wallet = UserWallet::where('id', $user_id)->lockForUpdate()->first();
        if (!$wallet) {
            $wallet = new UserWallet();
            $wallet->id = $user_id;
        }

        // 检查余额是否充足（扣款时）
        if (! $type) {
            if ($point_type == 'balance') {
                if (bcsub($wallet->balance, $price, 4) < 0)
                    throw new RunException('钱包余额不足');
            } elseif ($point_type == 'balance_locked') {
                if (bcsub($wallet->balance_locked, $price, 4) < 0)
                    throw new RunException('钱包锁定余额不足');
            }
        }

        // 创建交易记录
        $new = new UserTransaction();
        $new->user_id = $user_id;
        $new->point_type = $point_type;
        $new->type = $type;
        $new->price = $price;
        $new->order_id = $order_id;
        $new->detail = $detail;
        $new->transaction_data = is_object($transaction_data) ? $transaction_data->getPackage() : $transaction_data;
        $new->transaction_type = $transaction_type;
        $new->transaction_at = $transaction_at;
        $new->save();

        if ($type) {
            // 增加余额
            if ($point_type == 'balance') {
                $wallet->balance = bcadd($wallet->balance, $price, 4);
            } elseif ($point_type == 'balance_locked') {
                $wallet->balance_locked = bcadd($wallet->balance_locked, $price, 4);
            } elseif ($point_type == 'workflow_points') {
                $wallet->workflow_points = bcadd($wallet->workflow_points, $price, 2);
            }
        } else {
            if ($point_type == 'balance') {
                // 扣除余额
                $wallet->balance = bcsub($wallet->balance, $price, 4);
                // 更新消费总金额
                $wallet->total_consumption = bcadd($wallet->total_consumption, $price, 4);
            } elseif ($point_type == 'balance_locked') {
                $wallet->balance_locked = bcsub($wallet->balance_locked, $price, 4);
            } elseif ($point_type == 'workflow_points') {
                $wallet->workflow_points = bcsub($wallet->workflow_points, $price, 2);
            }
        }
        $wallet->save();

        return $new;
    }
}
