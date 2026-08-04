<?php

namespace Tests\Feature;

use App\Http\Controllers\User\AiWorkflowController;
use Illuminate\Http\Client\PendingRequest;
use ReflectionMethod;
use ReflectionProperty;
use Tests\TestCase;

class ProductAssetCleanerConnectionTest extends TestCase
{
    public function test_workflow_chat_request_uses_the_configured_server_proxy(): void
    {
        config()->set('ai_gateway.proxy', 'http://127.0.0.1:7890');

        $controller = app(AiWorkflowController::class);
        $method = new ReflectionMethod($controller, 'workflowChatRequest');
        $request = $method->invoke($controller, 'secret-token');

        $this->assertInstanceOf(PendingRequest::class, $request);

        $property = new ReflectionProperty(PendingRequest::class, 'options');
        $options = $property->getValue($request);

        $this->assertSame('http://127.0.0.1:7890', $options['proxy'] ?? null);
        $this->assertSame('', $options['curl'][CURLOPT_NOPROXY] ?? null);
    }
}
