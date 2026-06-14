<?php

namespace App\Http\Controllers\Gateway;

use App\Http\Controllers\Controller;
use App\Services\AiGateway\AiGatewayService;
use Illuminate\Http\Request;
use RuntimeException;

class OpenAiGatewayController extends Controller
{
    public function chatCompletions(Request $request, AiGatewayService $gateway)
    {
        $startedAt = microtime(true);
        $apiKey = null;
        $limit = null;
        $policy = null;

        try {
            @set_time_limit(240);
            $apiKey = $gateway->authenticate($request);
            [$limit, $policy] = $gateway->prepareAccess($apiKey, 'chat', $request->input('model'), $request);
            $response = $gateway->forwardChat($request, $policy);
            $gateway->recordResult($request, $apiKey, $limit, $policy, 'chat', '/v1/chat/completions', $startedAt, $response);
            if (!$response->successful()) {
                return $gateway->openAiError('AI service is temporarily unavailable. Please try again later.', 502);
            }

            return response($response->body(), $response->status())
                ->withHeaders(['Content-Type' => $response->header('Content-Type', 'application/json')]);
        } catch (RuntimeException $e) {
            if ($apiKey && $limit && $policy) {
                $gateway->recordResult($request, $apiKey, $limit, $policy, 'chat', '/v1/chat/completions', $startedAt, null, $e->getMessage());
            }

            return $gateway->openAiError($e->getMessage(), $this->statusForError($e->getMessage()));
        }
    }

    public function imageEdits(Request $request, AiGatewayService $gateway)
    {
        $startedAt = microtime(true);
        $apiKey = null;
        $limit = null;
        $policy = null;

        try {
            @set_time_limit(300);
            $apiKey = $gateway->authenticate($request);
            [$limit, $policy] = $gateway->prepareAccess($apiKey, 'image_edit', $request->input('model'), $request);
            $response = $gateway->forwardImageEdit($request, $policy);
            $gateway->recordResult($request, $apiKey, $limit, $policy, 'image_edit', '/v1/images/edits', $startedAt, $response);
            if (!$response->successful()) {
                return $gateway->openAiError('AI service is temporarily unavailable. Please try again later.', 502);
            }

            return response($response->body(), $response->status())
                ->withHeaders(['Content-Type' => $response->header('Content-Type', 'application/json')]);
        } catch (RuntimeException $e) {
            if ($apiKey && $limit && $policy) {
                $gateway->recordResult($request, $apiKey, $limit, $policy, 'image_edit', '/v1/images/edits', $startedAt, null, $e->getMessage());
            }

            return $gateway->openAiError($e->getMessage(), $this->statusForError($e->getMessage()));
        }
    }

    public function imageGenerations(Request $request, AiGatewayService $gateway)
    {
        $startedAt = microtime(true);
        $apiKey = null;
        $limit = null;
        $policy = null;

        try {
            @set_time_limit(360);
            $apiKey = $gateway->authenticate($request);
            [$limit, $policy] = $gateway->prepareAccess($apiKey, 'image_generation', $request->input('model'), $request);
            $response = $gateway->forwardImageGeneration($request, $policy);
            $gateway->recordResult($request, $apiKey, $limit, $policy, 'image_generation', '/v1/images/generations', $startedAt, $response);
            if (!$response->successful()) {
                return $gateway->openAiError('AI image service is temporarily unavailable. Please try again later.', 502);
            }

            return response($response->body(), $response->status())
                ->withHeaders(['Content-Type' => $response->header('Content-Type', 'application/json')]);
        } catch (RuntimeException $e) {
            if ($apiKey && $limit && $policy) {
                $gateway->recordResult($request, $apiKey, $limit, $policy, 'image_generation', '/v1/images/generations', $startedAt, null, $e->getMessage());
            }

            return $gateway->openAiError($e->getMessage(), $this->statusForError($e->getMessage()));
        }
    }

    private function statusForError(string $message): int
    {
        if (str_contains($message, 'Rate limit')) {
            return 429;
        }

        if (str_contains($message, 'balance') || str_contains($message, 'limit')) {
            return 402;
        }

        return 401;
    }
}
