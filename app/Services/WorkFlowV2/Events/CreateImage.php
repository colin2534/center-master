<?php

namespace App\Services\WorkFlowV2\Events;

use App\Exceptions\RunException;
use App\Models\WorkflowV2;
use Illuminate\Http\Request;

class CreateImage extends Coze
{
    /**
     * {@inheritDoc}
     */
    public static function Create(int $workflow_type, array $configItem, Request $request, array &$input_data): string
    {
        $prompt = $request->post('prompt');
        if (empty($prompt)) {
            throw new RunException('请填写提示词');
        }
        $res = self::run($configItem, ['prompt' => $prompt]);
        $input_data['debug_url'] = $res['debug_url'];
        $input_data['prompt'] = $prompt;

        return $res['execute_id'];
    }

    public static function transform(string $action_type, WorkflowV2 $workflow, array &$return): void
    {
        if ($action_type == 'user_detail') {
            $return['input_data']['debug_url'] = $workflow->input_data['debug_url'] ?? '';
            $return['input_data']['prompt'] = $workflow->input_data['prompt'] ?? '';
            if ($workflow->status == 1 && ! empty($workflow->output_data['output'])) {
                $out = json_decode($workflow->output_data['output'], true); // 这套娃套的人都麻了
                $out2 = json_decode($out['Output'], true);
                $return['output_data']['image'] = $out2['output'];
            }
        }
    }

    public static function Deduction(WorkflowV2 $workflow, array $configItem): void {
        self::DefaultDeduction($workflow, $configItem);
    }
}
