<?php

namespace App\Services\WorkFlowV2\Events;

use App\Exceptions\RunException;
use App\Models\WorkflowV2;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Coze工作流基类
 */
abstract class Coze
{
    use Event;

    /**
     * 调用coze api
     *
     * @return mixed
     *
     * @throws RunException
     * @throws ConnectionException
     */
    public static function callApi(string $token, string $url, bool $post = false, array $data = [])
    {
        $cli = Http::withHeaders([
            'Authorization' => 'Bearer '.$token,
            'Content-Type' => 'application/json',
        ]);
        $res = $post ? $cli->post($url, $data) : $cli->get($url);
        if ($res->getStatusCode() !== 200) {
            throw new RunException('扣子API请求异常');
        }
        $output_data = json_decode($res->getBody(), true);
        if (empty($output_data) || ! is_array($output_data)) {
            throw new RunException('扣子API 响应解析异常');
        }
        if ($output_data['code'] != 0) {
            throw new RunException('扣子API 调用异常：'.$output_data['msg']);
        }

        return $output_data;
    }

    /**
     * 异步执行工作流
     *
     * @param  array  $configItem  工作流类型配置
     * @param  array  $parameters  工作流执行所需参数
     * @return array{
     *     execute_id: string, // 执行编号
     *     debug_url: string, // 调试链接
     * }
     *
     * @throws RunException
     */
    public static function run(array $configItem, array $parameters): array
    {
        $res = self::callApi(
            $configItem['config']['token'],
            'https://api.coze.cn/v1/workflow/run',
            true,
            [
                'workflow_id' => $configItem['config']['workflow_id'],
                'parameters' => $parameters,
                'is_async' => true,
            ]
        );

        return [
            'execute_id' => $res['execute_id'],
            'debug_url' => $res['debug_url'],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public static function Check(WorkflowV2 $workflow, array $configItem): array
    {
        $res = self::callApi(
            $configItem['config']['token'],
            'https://api.coze.cn/v1/workflows/'.$configItem['config']['workflow_id'].'/run_histories/'.$workflow->execute_id
        );

        if ($res['data'][0]['execute_status'] == 'Success') {
            return [
                'status' => 1,
                'output_data' => $res,
            ];
        } elseif ($res['data'][0]['execute_status'] == 'Fail') {
            return [
                'status' => -1,
                'output_data' => $res['data'],
            ];
        } else {
            return [
                'status' => 0,
            ];
        }
    }

    /**
     * 默认coze工作流扣费
     */
    public static function DefaultDeduction(WorkflowV2 $workflow, array $configItem): void {}
}
