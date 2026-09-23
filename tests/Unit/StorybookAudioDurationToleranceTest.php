<?php

namespace Tests\Unit;

use App\Http\Controllers\User\StorybookVideoController;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

class StorybookAudioDurationToleranceTest extends TestCase
{
    public function test_one_decimal_audio_estimate_may_round_to_fifteen_second_shot(): void
    {
        $method = new ReflectionMethod(StorybookVideoController::class, 'audioFitsEstimatedShot');
        $method->setAccessible(true);

        $this->assertTrue($method->invoke(null, 15.0, 15.1));
        $this->assertFalse($method->invoke(null, 15.0, 15.3));
    }

    public function test_audio_ids_are_rebuilt_from_contiguous_ledger_text(): void
    {
        $method = new ReflectionMethod(StorybookVideoController::class, 'alignShotAudioIds');
        $method->setAccessible(true);
        $shots = [
            ['narration' => 'One day, little fox stared at his plate.', 'audio_ids' => ['wrong']],
            ['narration' => 'Broccoli again? Hmm.', 'audio_ids' => []],
        ];
        $ledger = [
            ['line_id' => 'l1', 'content' => 'One day,'],
            ['line_id' => 'l2', 'content' => 'little fox stared at his plate.'],
            ['line_id' => 'l3', 'content' => 'Broccoli again?'],
            ['line_id' => 'l4', 'content' => 'Hmm.'],
        ];

        $aligned = $method->invoke(null, $shots, $ledger);

        $this->assertSame(['l1', 'l2'], $aligned[0]['audio_ids']);
        $this->assertSame(['l3', 'l4'], $aligned[1]['audio_ids']);
    }

    public function test_only_pre_request_connection_failures_are_safe_to_retry(): void
    {
        $method = new ReflectionMethod(StorybookVideoController::class, 'isSafePlanConnectionRetry');
        $method->setAccessible(true);

        $this->assertTrue($method->invoke(null, new RuntimeException('cURL error 35: TLS connect error')));
        $this->assertTrue($method->invoke(null, new RuntimeException('cURL error 7: Failed to connect')));
        $this->assertFalse($method->invoke(null, new RuntimeException('cURL error 28: Operation timed out')));
    }
}
