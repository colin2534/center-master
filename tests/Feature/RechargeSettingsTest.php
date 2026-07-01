<?php

use App\Models\AdminUser;
use App\Models\Order;
use App\Models\User;
use App\Models\UserTransaction;
use App\Models\UserWallet;
use App\Services\OrderAction;

function makeRechargeUser(): User
{
    $user = User::query()->create([
        'phone' => '13800138000',
        'nick_name' => 'Recharge Tester',
    ]);

    UserWallet::query()->create([
        'id' => $user->id,
        'balance' => 0,
    ]);

    return $user;
}

function makeRechargeAdmin(): AdminUser
{
    return AdminUser::query()->create([
        'name' => 'Admin',
        'phone' => '13900139000',
        'password' => 'password',
        'status' => 1,
    ]);
}

it('returns default recharge plans to the user recharge page', function () {
    $user = makeRechargeUser();

    $this->actingAs($user, 'web')
        ->getJson('/user/recharge/options')
        ->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('data.amounts', [10, 20, 50, 100])
        ->assertJsonPath('data.plans.0.recharge_amount', 10)
        ->assertJsonPath('data.plans.0.credit_amount', 10)
        ->assertJsonPath('data.plans.3.recharge_amount', 100)
        ->assertJsonPath('data.plans.3.credit_amount', 100);
});

it('lets admins update the four recharge plans and exposes them to users', function () {
    $admin = makeRechargeAdmin();
    $user = makeRechargeUser();

    $plans = [
        ['recharge_amount' => 10, 'credit_amount' => 10],
        ['recharge_amount' => 20, 'credit_amount' => 21],
        ['recharge_amount' => 50, 'credit_amount' => 55],
        ['recharge_amount' => 100, 'credit_amount' => 115],
    ];

    $this->actingAs($admin, 'admin')
        ->putJson('/api/admin/recharge-settings', ['plans' => $plans])
        ->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('data.plans.1.recharge_amount', 20)
        ->assertJsonPath('data.plans.1.credit_amount', 21);

    $this->actingAs($user, 'web')
        ->getJson('/user/recharge/options')
        ->assertOk()
        ->assertJsonPath('data.amounts', [10, 20, 50, 100])
        ->assertJsonPath('data.plans.1.recharge_amount', 20)
        ->assertJsonPath('data.plans.1.credit_amount', 21)
        ->assertJsonPath('data.plans.3.credit_amount', 115);
});

it('credits the configured arrival amount when a recharge order is paid', function () {
    $user = makeRechargeUser();

    $order = Order::query()->create([
        'user_id' => $user->id,
        'goods_type' => Order::goods_workflow,
        'goods_id' => 0,
        'goods_data' => [
            'source' => 'shouqianba_recharge',
            'recharge_amount' => 20,
            'balance' => 21,
        ],
        'order_price' => 20,
        'detail' => 'Balance recharge 20 yuan, credit 21 yuan',
        'status' => Order::status_WAIT_BUYER_PAY,
    ]);

    OrderAction::toPayed($order);

    expect((float) $user->fresh()->wallet->balance)->toBe(21.0);
    expect((float) UserTransaction::query()->where('order_id', $order->id)->value('price'))->toBe(21.0);
});
