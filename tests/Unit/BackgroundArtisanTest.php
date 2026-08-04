<?php

namespace Tests\Unit;

use App\Support\BackgroundArtisan;
use ReflectionMethod;
use Tests\TestCase;

class BackgroundArtisanTest extends TestCase
{
    public function test_windows_launcher_uses_hidden_powershell_process_with_safe_arguments(): void
    {
        $method = new ReflectionMethod(BackgroundArtisan::class, 'windowsScript');
        $script = $method->invoke(new BackgroundArtisan(), 'content-materials:prepare-media', ['66', '1', '--transcribe']);

        $this->assertStringContainsString('Start-Process', $script);
        $this->assertStringContainsString('-WindowStyle Hidden', $script);
        $this->assertStringContainsString("'content-materials:prepare-media'", $script);
        $this->assertStringContainsString("'--transcribe'", $script);
    }

    public function test_windows_launcher_uses_an_existing_php_binary(): void
    {
        $method = new ReflectionMethod(BackgroundArtisan::class, 'phpCliBinary');
        $binary = $method->invoke(new BackgroundArtisan());

        $this->assertTrue($binary === 'php' || is_file($binary), "PHP CLI binary does not exist: {$binary}");
    }
}
