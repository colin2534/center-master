<?php

namespace App\Services\VideoGeneration;

use App\Models\AiApiIntegration;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CanvasDirectorPlanningService
{
    public function plan(User $user, string $stage, array $plan): array
    {
        $plan['confirmed'] = array_merge(['script'=>false,'bible'=>false,'audio'=>false,'shots'=>false,'review'=>false,'assets'=>false,'prompts'=>false], (array) ($plan['confirmed'] ?? []));
        if ($stage === 'script') {
            $plan['confirmed']['script'] = true;
            $plan['stage'] = 'audio';
            return $this->result($plan, 'script');
        }

        $integration = AiApiIntegration::requireDefault(AiApiIntegration::CATEGORY_CHAT);
        $key = trim((string) ($integration?->api_key ?: config('ai_gateway.minimax_api_key')));
        $base = rtrim((string) ($integration?->base_url ?: config('ai_gateway.minimax_base_url', 'https://api.minimaxi.com/v1')), '/');
        $endpoint = ltrim((string) ($integration?->endpoint_path ?: 'chat/completions'), '/');
        $model = trim((string) ($integration?->model ?: config('ai_gateway.minimax_chat_model', 'MiniMax-M2.7')));
        if ($key === '') throw new RuntimeException('导演台文本模型尚未配置。');

        $skill = (string) file_get_contents(resource_path('agents/canvas-director/SKILL.md'));
        if ($stage === 'review') {
            $plan = $this->reviewStoryboard($key, $base.'/'.$endpoint, $model, $skill, $plan);
            $plan['confirmed']['review'] = ($plan['review']['verdict'] ?? '') === 'passed';
            $plan['stage'] = $plan['confirmed']['review'] ? 'assets' : 'shots';
            return $this->result($plan, 'review');
        }

        $response = Http::connectTimeout(20)->timeout(120)->withToken($key)->post($base.'/'.$endpoint, [
            'model' => $model,
            'messages' => [
                ['role'=>'system','content'=>$skill."\n当前只执行 {$stage} 阶段。只返回完整更新后的plan JSON对象，不要解释，不要提交任何媒体任务。"],
                ['role'=>'user','content'=>json_encode(['stage'=>$stage,'plan'=>$plan], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)],
            ],
            'temperature' => 0.2,
            'response_format' => ['type'=>'json_object'],
        ]);
        if (! $response->successful()) throw new RuntimeException('导演台规划接口返回 '.$response->status().'。');
        $content = trim((string) data_get($response->json(), 'choices.0.message.content', ''));
        $content = preg_replace('/^```(?:json)?\s*|\s*```$/u', '', $content) ?: $content;
        $decoded = json_decode($content, true);
        if (isset($decoded['plan']) && is_array($decoded['plan'])) $decoded = $decoded['plan'];
        if (! is_array($decoded)) throw new RuntimeException('导演台规划结果不是有效JSON。');

        $updated = array_replace_recursive($plan, $decoded);
        $updated['confirmed'][$stage] = true;
        foreach ($this->downstream($stage) as $next) $updated['confirmed'][$next] = false;
        $updated['stage'] = $this->nextStage($stage);
        return $this->result($updated, $stage);
    }

    private function result(array $plan, string $stage): array
    {
        $plan['revision'] = (int) ($plan['revision'] ?? 0) + 1;
        return ['revision'=>$plan['revision'],'stage'=>$stage,'plan'=>$plan,'warnings'=>(array)($plan['warnings']??[]),'validation'=>[$stage=>true]];
    }

    private function downstream(string $stage): array
    {
        $order=['script','bible','audio','shots','review','assets','prompts']; $index=array_search($stage,$order,true);
        return $index === false ? [] : array_slice($order,$index+1);
    }

    private function nextStage(string $stage): string
    {
        return ['script'=>'bible','bible'=>'audio','audio'=>'shots','shots'=>'review','review'=>'assets','assets'=>'prompts','prompts'=>'prompts'][$stage] ?? $stage;
    }

    private function reviewStoryboard(string $key, string $url, string $model, string $skill, array $plan): array
    {
        $reviewers = [
            '景别审核'=>'检查景别是否真实覆盖表情、手部、关键道具和动作落点。',
            '镜头数量审核'=>'检查铺垫、触发、反应和回报是否完整，该拆则拆、该并则并。',
            '运镜审核'=>'检查运镜是否服务信息情绪，以及动作和状态衔接。',
            '相机位置审核'=>'检查机位朝向、轴线、屏幕方向、视线、遮挡和空间几何。',
            '时间轴审核'=>'检查音频、停顿、动作前置、反应和收尾能否在时长内自然完成。',
        ];
        $reports = [];
        foreach ($reviewers as $name => $focus) {
            $response = Http::connectTimeout(20)->timeout(120)->withToken($key)->post($url, [
                'model'=>$model,'temperature'=>0.2,
                'messages'=>[['role'=>'system','content'=>$skill."\n你是全新的{$name}，只做这一维度：{$focus} 不读取或猜测其他审核意见。只返回JSON：{\"conclusion\":\"可保留或需要修改\",\"issues\":[{\"shot_id\":\"\",\"problem\":\"\",\"change\":\"\",\"reason\":\"\"}],\"dependencies\":\"\"}"],['role'=>'user','content'=>json_encode($plan,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]],
                'response_format'=>['type'=>'json_object'],
            ]);
            if (! $response->successful()) throw new RuntimeException("{$name}返回{$response->status()}。");
            $content=preg_replace('/^```(?:json)?\s*|\s*```$/u','',trim((string)data_get($response->json(),'choices.0.message.content','')));
            $decoded=json_decode((string)$content,true); if(!is_array($decoded))throw new RuntimeException("{$name}未返回有效JSON。");
            $reports[]=['name'=>$name,'content'=>json_encode($decoded,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)];
        }
        $director = Http::connectTimeout(20)->timeout(120)->withToken($key)->post($url, [
            'model'=>$model,'temperature'=>0.2,'response_format'=>['type'=>'json_object'],
            'messages'=>[['role'=>'system','content'=>$skill."\n你是全新总导演。依据锁定原稿和五份独立报告合并判断，不增加剧情。只返回JSON：{\"verdict\":\"passed或revise\",\"synthesis\":\"完整、具体的合并结论\"}"],['role'=>'user','content'=>json_encode(['plan'=>$plan,'reports'=>$reports],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]],
        ]);
        if(!$director->successful())throw new RuntimeException('总导演复核失败。');
        $raw=preg_replace('/^```(?:json)?\s*|\s*```$/u','',trim((string)data_get($director->json(),'choices.0.message.content','')));
        $result=json_decode((string)$raw,true); if(!is_array($result))throw new RuntimeException('总导演未返回有效JSON。');
        $plan['review']=['reports'=>$reports,'synthesis'=>(string)($result['synthesis']??''),'verdict'=>(string)($result['verdict']??'revise'),'revision'=>(int)($plan['review']['revision']??0)+1];
        return $plan;
    }
}
