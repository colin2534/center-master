<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voice_gallery_items', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('voice_id', 180)->unique();
            $table->string('provider', 60)->default('fish_audio');
            $table->string('category', 80)->default('通用');
            $table->string('description', 1000)->nullable();
            $table->json('tags')->nullable();
            $table->string('sample_url', 1000)->nullable();
            $table->unsignedInteger('sort_order')->default(100);
            $table->boolean('enabled')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('voice_gallery_favorites', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->foreignId('voice_gallery_item_id')->constrained('voice_gallery_items')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'voice_gallery_item_id'], 'voice_gallery_favorite_unique');
        });

        DB::table('voice_gallery_items')->insert([
            [
                'name' => '童声绘本',
                'voice_id' => '6b65084226ff45d1a3b5bacb530eff39',
                'provider' => 'fish_audio',
                'category' => '绘本',
                'description' => '偏儿童绘本、温和可爱，适合英语绘本和亲子内容。',
                'tags' => json_encode(['童声', '绘本', '亲子'], JSON_UNESCAPED_UNICODE),
                'sort_order' => 10,
                'enabled' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => '宣传片浑厚男声',
                'voice_id' => 'dd43b30d04d9446a94ebe41f301229b5',
                'provider' => 'fish_audio',
                'category' => '宣传片',
                'description' => '浑厚、稳定，适合宣传片、纪录片和大气旁白。',
                'tags' => json_encode(['宣传片', '纪录片', '男声'], JSON_UNESCAPED_UNICODE),
                'sort_order' => 20,
                'enabled' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => '央视纪录片男声',
                'voice_id' => '59cb5986671546eaa6ca8ae6f29f6d22',
                'provider' => 'fish_audio',
                'category' => '宣传片',
                'description' => '稳重、有纪录片感，适合知识讲解和宣传片备选。',
                'tags' => json_encode(['央视感', '纪录片', '男声'], JSON_UNESCAPED_UNICODE),
                'sort_order' => 30,
                'enabled' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('voice_gallery_favorites');
        Schema::dropIfExists('voice_gallery_items');
    }
};
