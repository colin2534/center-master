<?php

namespace Tests\Unit;

use App\Http\Controllers\User\StorybookVideoController;
use ReflectionMethod;
use Tests\TestCase;

class AnimatedStorybookVideoCostTest extends TestCase
{
    public function test_charges_wan_and_gemini_by_model_and_resolution(): void
    {
        $controller = new StorybookVideoController();
        $method = new ReflectionMethod($controller, 'animatedShotVideoCost');
        $method->setAccessible(true);

        $this->assertSame(0.80, $method->invoke($controller, 'wan2.6-flash', '720p'));
        $this->assertSame(1.40, $method->invoke($controller, 'wan2.6-flash', '1080p'));
        $this->assertSame(1.00, $method->invoke($controller, 'gemini_omni_flash', '720p'));
        $this->assertSame(1.60, $method->invoke($controller, 'gemini_omni_flash', '1080p'));
        $this->assertSame(0.50, $method->invoke($controller, 'minimax-h3-comfy', '720p'));
        $this->assertSame(0.80, $method->invoke($controller, 'minimax-h3-comfy', '1080p'));
    }
}
