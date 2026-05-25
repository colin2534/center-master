<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\WorkFlowV2\Events\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkflowV2 extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user('web');
        $perPage = $request->input('per_page', 20);

        $id = $request->input('id');
        $status = $request->input('status', '');

        $query = \App\Models\WorkflowV2::query()->where('user_id', $user->id);
        if (! empty($id)) {
            $query->where('id', $id);
        }
        if ($status !== '' && is_numeric($status)) {
            $query->where('status', $status);
        }

        $paginator = $query->orderBy('id', 'desc')->paginate($perPage);
        $transform = new \App\Transforms\WorkflowV2('user_list');

        return $this->transform(
            $paginator,
            [$transform, 'transform'],
            []
        );
    }

    public function detail(Request $request, \App\Models\WorkflowV2 $workflow): JsonResponse
    {
        $user = $request->user('web');
        if ($workflow->user_id != $user->id) {
            return $this->Error('未知记录');
        }
        $transform = new \App\Transforms\WorkflowV2('user_detail');

        return $this->Success($transform->transform($workflow));
    }

    /**
     * 执行工作流
     *
     * @return JsonResponse
     */
    public function create(Request $request)
    {
        $user = $request->user('web');
        $type = $request->input('type'); // 请求的工作流类型

        $wf_config = config('workflow_v2.workflow.'.$type);
        if (empty($wf_config)) {
            return $this->Error('工作流不存在');
        }

        $input_data = []; // 启动工作流前存储的参数

        try {
            // 执行工作流扩展，扩展需要实现的功能：1.检查用户输入的参数是否正确 2.提交远端api执行工作流 3.返回远端唯一执行编号
            /** @var Event $class */
            $class = $wf_config['class'];
            $execute_id = $class::create(
                workflow_type: $type,
                configItem: $wf_config,
                request: $request,
                input_data: $input_data
            );
            // 记录数据
            $new = new \App\Models\WorkflowV2;
            $new->user_id = $user->id;
            $new->type = $type;
            $new->status = 0;
            $new->input_data = $input_data;
            $new->execute_id = $execute_id;
            $new->save();

            return $this->Success([
                'id' => $new->id,
            ]);
        } catch (\Exception $e) {
            return $this->Error($e->getMessage());
        }
    }
}
