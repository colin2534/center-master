<?php

namespace App\Http\Controllers\User\Archive;

use App\Jobs\ArchiveAsyncAnalyzeSolutions;
use App\Models\Archive;
use App\Models\ArchiveAnalyze;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ArchiveAnalyzeController extends Controller
{
    /**
     * 查询咨询列表
     */
    public function index(Request $request, Archive $archive): JsonResponse
    {
        return $this->Success([
            'list' => $archive->analyzes()->map(function (ArchiveAnalyze $analyze) {
                return [
                    'id' => $analyze->id,
                    'status' => $analyze->status,
                    'solutions_status' => $analyze->solutions_status,
                    'summary_status' => $analyze->summary_status,
                    'created_at' => $analyze->created_at?->format(DATE_W3C),
                    'updated_at' => $analyze->updated_at?->format(DATE_W3C),
                ];
            }),
        ]);
    }

    /**
     * 获取咨询详情
     */
    public function show(Request $request, ArchiveAnalyze $analyze): JsonResponse
    {
        $user = $request->user('web');
        // 确保属于当前用户
        if ($analyze->archive->user_id != $user->id) {
            return $this->Error('咨询记录不存在');
        }

        return $this->Success([
            'detail' => [
                'id' => $analyze->id,
                'archive_id' => $analyze->archive_id,
                'solutions' => $analyze->solutions,
                'solutions_status' => $analyze->solutions_status,
                'message_id' => $analyze->message_id,
                'message_history' => $analyze->message_history,
                'file_audio_id' => $analyze->file_audio_id,
                'summary' => $analyze->summary,
                'summary_status' => $analyze->summary_status,
                'status' => $analyze->status,
                'created_at' => $analyze->created_at?->format(DATE_W3C),
                'updated_at' => $analyze->updated_at?->format(DATE_W3C),
            ],
        ]);
    }

    /**
     * 结束咨询
     */
    public function complete(Request $request, ArchiveAnalyze $analyze): JsonResponse
    {
        $user = $request->user('web');

        // 确保属于当前用户
        if ($analyze->archive->user_id != $user->id) {
            return $this->Error('咨询记录不存在');
        }

        // 检查是否已经是完成状态
        if ($analyze->status == ArchiveAnalyze::STATUS_COMPLETED) {
            return $this->Error('该咨询已结束');
        }

        $validated = $request->validate([
            'file_audio_id' => 'nullable|integer|exists:attachments,id',
        ]);

        // 验证录音时长（如果有上传）
        if (! empty($validated['file_audio_id'])) {
            // TODO: 验证录音文件时长（10-120分钟）
            $analyze->file_audio_id = $validated['file_audio_id'];
        }

        // 更新咨询状态
        $analyze->status = ArchiveAnalyze::STATUS_COMPLETED;
        $analyze->save();

        // 更新档案
        $archive = $analyze->archive;
        $archive->analyze_id = null;
        $archive->count += 1;
        $archive->save();

        // TODO: 创建异步任务分析督导（暂不实现）
        // 这里预留接口，后续可以调用AI分析录音并生成总结

        return $this->Success([
            'id' => $analyze->id,
            'status' => $analyze->status,
        ], '咨询已结束');
    }

    /**
     * 生成咨询方案
     */
    public function generateSolutions(Request $request, ArchiveAnalyze $analyze): JsonResponse
    {
        $user = $request->user('web');

        // 确保属于当前用户
        if ($analyze->archive->user_id != $user->id) {
            return $this->Error('咨询记录不存在');
        }

        // 检查是否正在生成中
        if ($analyze->solutions_status == ArchiveAnalyze::SOLUTIONS_STATUS_GENERATING) {
            return $this->Error('方案正在生成中，请稍后再试');
        }

        // 加载档案资料
        $archive = $analyze->archive;
        $datas = $archive->datas()->where('expired', false)->get();

        // 构建消息
        $messages = [];

        // 加载系统提示词
        $systemPrompt = file_get_contents(resource_path('Prompt/Archive/AnalyzeSolutions.md'));
        $messages[] = [
            'role' => 'system',
            'content' => $systemPrompt,
        ];

        // 添加档案资料
        $dataContent = '';
        foreach ($datas as $data) {
            $dataContent .= "## {$data->name}\n\n";
            $dataContent .= $data->text."\n\n";
        }

        $messages[] = [
            'role' => 'user',
            'content' => $dataContent,
        ];

        // 更新状态为生成中
        $analyze->solutions_status = ArchiveAnalyze::SOLUTIONS_STATUS_GENERATING;
        $analyze->save();

        // 派发异步任务
        ArchiveAsyncAnalyzeSolutions::dispatch($analyze->id, $messages);

        return $this->Success([
            'solutions_status' => $analyze->solutions_status,
        ], '方案生成任务已启动');
    }

    /**
     * 获取方案生成状态
     */
    public function solutionsStatus(Request $request, ArchiveAnalyze $analyze): JsonResponse
    {
        $user = $request->user('web');

        // 确保属于当前用户
        if ($analyze->archive->user_id != $user->id) {
            return $this->Error('咨询记录不存在');
        }

        return $this->Success([
            'solutions_status' => $analyze->solutions_status,
            'solutions' => $analyze->solutions,
        ]);
    }

}
