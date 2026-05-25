<?php
namespace App\Transforms;
use App\Services\WorkFlowV2\Events\Event;

class WorkflowV2 extends Transforms
{
    /**
     * @param  \App\Models\WorkflowV2  $item
     */
    public function transform($item): array
    {
        $return = [
            'id' => $item->id,
            'user_id' => $item->user_id,
            'type' => $item->type,
            'status' => $item->status,
            'execute_id' => $item->execute_id,
            'input_data' => [],
            'output_data' => [],
            'created_at' => $item->created_at?->format(DATE_W3C) ?? null,
            'updated_at' => $item->updated_at?->format(DATE_W3C) ?? null,
        ];

        /** @var Event $class */
        $class = config('workflow_v2.workflow.'.$item->type.'.class');
        if (! empty($class)) {
            $class::transform($this->action_type, $item, $return);
        }

        return $return;
    }

    public function getExtends($extends): array
    {
        return $extends;
    }
}
