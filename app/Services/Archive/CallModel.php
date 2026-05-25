<?php
namespace App\Services\Archive;
use App\Exceptions\RunException;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * 调用AI大模型
 */
class CallModel
{
    /**
     * 调用qianwen大模型，同步请求，AI生成完成后再返回
     * @param array{
     *     role: string, // 消息类型：system=系统提示词 user=用户发送的消息 assistant=ai回复内容
     *     content: string, // 消息内容文本
     * } $messages
     * @param array{
     *     model: string,
     *     temperature: double,
     *     enable_thinking: bool,
     * } $options
     * @return string AI回复内容
     * @throws \Illuminate\Http\Client\ConnectionException
     */
    public static function CallQianWen(array $messages, $options=[]): string
    {
        $model = $options['model'] ?? config('archive.model.qianwen.model');
        $mode_set = config('archive.model.qianwen.model_list.'.$model);
        $req = Http::withOptions([
            'timeout' => config('archive.require_timeout'),
        ])->withHeaders([
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer '.config('archive.model.qianwen.token'),
        ])->post($mode_set['url'], [
            'model' => $mode_set['name'],
            'input' => [
                'messages' => $messages,
            ],
            'parameters' => [
                'stream' => false,
                'temperature' => $options['temperature'] ?? config('archive.model.qianwen.temperature'),
                'enable_thinking' => $options['enable_thinking'] ?? config('archive.model.qianwen.enable_thinking'), // 深度思考
                'result_format' => 'message',
            ],
        ]);
        if ($mode_set['type'] == 'text') {
            if (empty($req['output']['choices'][0]['message']['content'])) {
                Log::error('['.self::class.'::CallQianWen] AI模型调用失败，res：'.$req->getBody()."\n\n");
                throw new RunException('AI模型调用失败');
            }
            return $req['output']['choices'][0]['message']['content'];
        } elseif ($mode_set['type'] == 'multimodal') {
            if (empty($req['output']['choices'][0]['message']['content'][0]['text'])) {
                Log::error('['.self::class.'::CallQianWen] AI模型调用失败，res：'.$req->getBody()."\n\n");
                throw new RunException('AI模型调用失败');
            }
            return $req['output']['choices'][0]['message']['content'][0]['text'];
        } else {
            throw new RunException('AI模型配置异常');
        }
    }

    /**
     * CallQianWen的并发请求版，输入参数:key=>[$messages, $options]，返回参数：key=>response_text
     * @param array<string, array{
     *      messages: array,
     *      options: array,
     *  }> $req
     */
    public static function MutiCallQianWen(array $req): array
    {
        $responses = Http::pool(function (Pool $pool) use ($req) {
            $requests = [];
            foreach ($req as $key => $opt) {
                // 模型配置
                $model = $opt['options']['model'] ?? config('archive.model.qianwen.model');
                $mode_set = config('archive.model.qianwen.model_list.'.$model);
                // 构建请求参数
                $requests[$key] = $pool->as($key)->withOptions([
                    'timeout' => config('archive.require_timeout'),
                ])->withHeaders([
                    'Content-Type' => 'application/json',
                    'Authorization' => 'Bearer '.config('archive.model.qianwen.token'),
                ])->post($mode_set['url'], [
                    'model' => $mode_set['name'],
                    'input' => [
                        'messages' => $opt['messages'],
                    ],
                    'parameters' => [
                        'stream' => false,
                        'temperature' => $opt['options']['temperature'] ?? config('archive.model.qianwen.temperature'),
                        'enable_thinking' => $opt['options']['enable_thinking'] ?? config('archive.model.qianwen.enable_thinking'), // 深度思考
                        'result_format' => 'message',
                    ],
                ]);
            }
            return $requests;
        });
        // 处理请求结果
        $return = [];
        foreach ($responses as $key => $response) {
            if ($response->successful()) {
                // 模型配置
                $model = $req[$key]['options']['model'] ?? config('archive.model.qianwen.model');
                $mode_type = config('archive.model.qianwen.model_list.'.$model.'.type');

                if ($mode_type == 'text') {
                    if (empty($response['output']['choices'][0]['message']['content'])) {
                        Log::error('['.self::class.'::CallQianWen] AI模型调用失败，res：'.$response->getBody()."\n\n");
                        $return[$key] = null;
                    } else {
                        $return[$key] = $response['output']['choices'][0]['message']['content'];
                    }
                } elseif ($mode_type == 'multimodal') {
                    if (empty($response['output']['choices'][0]['message']['content'][0]['text'])) {
                        Log::error('['.self::class.'::CallQianWen] AI模型调用失败，res：'.$response->getBody()."\n\n");
                        $return[$key] = null;
                    } else {
                        return $response['output']['choices'][0]['message']['content'][0]['text'];
                    }
                } else {
                    $return[$key] = null;
                }
            } else {
                $return[$key] = null;
            }
        }
        // 返回结果
        return $return;
    }
}
