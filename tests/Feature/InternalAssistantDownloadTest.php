<?php

use App\Models\User;

it('hides internal packages from guests', function () {
    $this->getJson('/user/internal-assistants')->assertOk()->assertJsonPath('can_download', false);
    $this->get('/user/internal-assistants/xhs/download')->assertForbidden();
});

it('allows website users and denies non-whitelisted package names', function () {
    $user = new User;
    $user->id = 123;
    config(['internal_assistants.directory' => storage_path('framework/testing/missing-internal-packages')]);
    $this->actingAs($user, 'web')->getJson('/user/internal-assistants')->assertJsonPath('can_download', true);
    $this->get('/user/internal-assistants/unknown/download')->assertNotFound();
    $this->get('/user/internal-assistants/xhs/download')->assertNotFound();
});

it('serves both private zips to ordinary logged-in users without admin login', function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    $filename = 'jingbei-xhs-internal-v1.0.0.zip';
    \Illuminate\Support\Facades\Storage::disk('local')->put('internal-assistants/'.$filename, 'PK-test');
    config(['internal_assistants.directory' => \Illuminate\Support\Facades\Storage::disk('local')->path('internal-assistants')]);
    $user = new User;
    $user->id = 123;
    $this->actingAs($user, 'web')->get('/user/internal-assistants/xhs/download')->assertOk()->assertDownload($filename);
    $filename = 'jingbei-goofish-internal-v1.0.0.zip';
    \Illuminate\Support\Facades\Storage::disk('local')->put('internal-assistants/'.$filename, 'PK-test');
    $this->get('/user/internal-assistants/goofish/download')->assertOk()->assertDownload($filename);
});
