<?php

namespace App\Http\Controllers\User\Archive;

use App\Jobs\ArchiveAsyncMessages;
use App\Models\Archive;
use App\Models\ArchiveAnalyze;
use App\Models\ArchiveMessage;
use App\Services\Archive\Role\RoleBase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ArchiveMessageController extends Controller
{
    /**
     * 获取对话详情
     */
    public function show(Request $request, ArchiveMessage $message): JsonResponse
    {
        $user = $request->user('web');
        // 确保属于当前用户
        if ($message->archive->user_id != $user->id) {
            return $this->Error('对话记录不存在');
        }
        // 过滤消息
        $msg = [];
        foreach ($message->message as $item) {
            if (empty($item['hide'])) {
                $msg[] = $item;
            }
        }
        return $this->Success([
            'id' => $message->id,
            'archive_id' => $message->archive_id,
            'message' => $msg,
            'role' => $message->role,
            'status' => $message->status,
            'created_at' => $message->created_at?->format(DATE_W3C),
            'updated_at' => $message->updated_at?->format(DATE_W3C),
        ]);
    }

    /**
     * 创建新对话（咨询模式）
     */
    public function create(Request $request): JsonResponse
    {
        $user = $request->user('web');
        $archive_id = $request->input('archive_id');
        $analyze_id = $request->input('analyze_id');
        $type = $request->input('type');
        $first_message = $request->json('first_message');
        $role = $request->json('role', 'default');

        if (strlen($first_message) > 10000) {
            return $this->Error('消息内容太长');
        }
        if (empty(config('archive.role.'.$role))) {
            return $this->Error('AI角色选择错误');
        }
        // 请求类型判断
        if ($type == 'archive') {
            $archive = Archive::find($archive_id);
            $analyze = null;
        } elseif ($type == 'analyze') {
            $analyze = ArchiveAnalyze::find($analyze_id);
            if (! $analyze) {
                return $this->Error('咨询记录不存在');
            }
            $archive = Archive::find($analyze->archive_id);
        } else {
            return $this->Error('类型错误');
        }
        // 确保属于当前用户
        if (! $archive || $archive->user_id != $user->id) {
            return $this->Error('咨询记录不存在');
        }
        // 获取角色配置
        $roleConfig = config('archive.role.'.$role);
        // 生成标题（取前20字）
        $title = mb_substr($first_message, 0, 20);
        // 加载档案资料
        $datas = $archive->datas()->where('expired', false)->get();
        // 创建对话记录
        $message = new ArchiveMessage;
        $message->archive_id = $archive->id;
        $message->status = ArchiveMessage::STATUS_WAITING_AI;
        $message->role = $role;
        $message->title = $title;
        $msg = [];
        // AI角色扩展处理。构建消息系统提示和基础数据
        /** @var RoleBase $roleClass */
        $roleClass = $roleConfig['class'];
        $roleClass::StartNewMessage(
            msg: $msg,
            message: $message,
            archive: $archive,
            analyze: $analyze,
        );
        // 添加用户的第一条消息
        $msg[] = [
            'role' => 'user',
            'content' => $first_message,
        ];
        $message->message = $msg;
        // 保存
        $message->save();
        // 派发异步任务请求AI回复
        ArchiveAsyncMessages::dispatch($message->id, $msg);
        // 后续处理
        if ($type == 'analyze') { // 咨询记录内的聊天
            $message_history = $analyze->message_history;
            if ($analyze->message_id && ! in_array($analyze->message_id, $message_history)) {
                $message_history[] = $analyze->message_id;
            }
            $analyze->message_id = $message->id;
            $analyze->message_history = $message_history;
            $analyze->save();

        } else { // 档案内的聊天
            $message_history = $archive->message_history;
            if ($archive->message_id && ! in_array($archive->message_id, $message_history)) {
                $message_history[] = $archive->message_id;
            }
            $archive->message_id = $message->id;
            $archive->message_history = $message_history;
            $archive->save();
        }
        return $this->Success([
            'message_id' => $message->id,
            'message_history' => $message_history,
            'status' => $message->status,
        ], '对话已创建');
    }

    /**
     * 发送用户消息
     */
    public function sendMessage(Request $request, ArchiveMessage $message): JsonResponse
    {
        $user = $request->user('web');

        // 确保属于当前用户
        if ($message->archive->user_id != $user->id) {
            return $this->Error('对话记录不存在');
        }
        // 检查状态
        if ($message->status != ArchiveMessage::STATUS_WAITING_USER) {
            return $this->Error('请等待AI回复后再发送消息');
        }

        $validated = $request->validate([
            'content' => 'required|string|max:10000',
        ], [
            'content.required' => '消息内容不能为空',
            'content.max' => '消息内容不能超过10000个字符',
        ]);

        // 追加用户消息
        $message->appendMessage([
            'role' => 'user',
            'content' => $validated['content'],
        ]);

        // 更新状态为等待AI回复
        $message->status = ArchiveMessage::STATUS_WAITING_AI;
        $message->save();

        // 获取完整消息列表
        $messages = $message->message;

        // 派发异步任务请求AI回复
        ArchiveAsyncMessages::dispatch($message->id, $messages);

        return $this->Success([
            'message_id' => $message->id,
            'status' => $message->status,
        ], '消息已发送');
    }

    /**
     * 获取对话状态
     */
    public function status(Request $request, ArchiveMessage $message): JsonResponse
    {
        $user = $request->user('web');

        // 确保属于当前用户
        if ($message->archive->user_id != $user->id) {
            return $this->Error('对话记录不存在');
        }

        // 只返回最后一条AI回复的消息
        $lastAiMessage = null;
        if ($message->status == ArchiveMessage::STATUS_WAITING_USER) {
            $messages = $message->message ?? [];
            $last = end($messages);
            if ($last['role'] == 'assistant') {
                $lastAiMessage = $last;
            }
        }

        return $this->Success([
            'id' => $message->id,
            'status' => $message->status,
            'message' => $lastAiMessage,
        ]);
    }

    /**
     * AI回答失败后重试
     */
    public function retry(Request $request, ArchiveMessage $message): JsonResponse
    {
        $user = $request->user('web');
        // 确保属于当前用户
        if ($message->archive->user_id != $user->id) {
            return $this->Error('对话记录不存在');
        }
        if ($message->status != ArchiveMessage::STATUS_FAILED) {
            return $this->Error('状态正常');
        }
        // 派发异步任务请求AI回复
        ArchiveAsyncMessages::dispatch($message->id, $message->message);
        return $this->Success([
            'message_id' => $message->id,
            'status' => $message->status,
        ], '消息已发送');
    }

    /**
     * 获取可用的AI角色列表
     */
    public function roles(): JsonResponse
    {
        $roles = config('archive.role', []);
        $result = [];

        foreach ($roles as $key => $config) {
            if (! empty($config['enable'])) {
                $result[] = [
                    'key' => $key,
                    'name' => $config['name'],
                    'detail' => $config['detail'] ?? '',
                ];
            }
        }

        return $this->Success($result);
    }
}
