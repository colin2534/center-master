<?php

use App\Models\User;
use App\Services\ReferralService;

it('assigns a permanent unique referral code to every new user', function () {
    $first = User::query()->create([
        'phone' => '13800000001',
        'nick_name' => 'First Referrer',
    ]);
    $second = User::query()->create([
        'phone' => '13800000002',
        'nick_name' => 'Second Referrer',
    ]);

    expect($first->referral_code)
        ->toMatch('/^[A-Z2-9]{8}$/')
        ->not->toBe($second->referral_code);
});

it('stores the referrer in the session and redirects to a clean login url', function () {
    $referrer = User::query()->create([
        'phone' => '13800000003',
        'nick_name' => 'Link Referrer',
    ]);

    $this->get('/r/'.$referrer->referral_code)
        ->assertRedirect('/user#/account/login')
        ->assertSessionHas('referral_code', $referrer->referral_code);
});

it('binds a new user by referral code without exposing a user id', function () {
    $referrer = User::query()->create([
        'phone' => '13800000004',
        'nick_name' => 'Referrer',
    ]);
    $newUser = User::query()->create([
        'phone' => '13800000005',
        'nick_name' => 'New User',
    ]);

    app(ReferralService::class)->bindReferrerByCode($newUser, $referrer->referral_code);

    expect($newUser->refresh()->referrer_user_id)->toBe($referrer->id);

    $this->actingAs($referrer, 'web')
        ->getJson('/user/info')
        ->assertOk()
        ->assertJsonPath('data.share_link', url('/r/'.$referrer->referral_code));
});
