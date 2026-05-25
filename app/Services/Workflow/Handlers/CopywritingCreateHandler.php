<?php

namespace App\Services\Workflow\Handlers;

use App\Services\Workflow\WorkflowHandlerInterface;
use App\Services\Workflow\Traits\UniversalJsonParser;

class CopywritingCreateHandler extends BaseHandler
{
    use UniversalJsonParser;

    /**
     * 验证输入数据
     */
    public function validateInput(array $inputData): bool
    {
        // 检查必需字段
        if (!isset($inputData['prompt'])) {
            throw new \InvalidArgumentException('文案生成需要提供提示词(prompt)');
        }

        // 检查提示词长度
        if (strlen($inputData['prompt']) < 5) {
            throw new \InvalidArgumentException('提示词长度不能少于5个字符');
        }

        return true;
    }

    /**
     * 解析 Coze 返回的原始 JSON 结果，清洗为前端 Vue 直接可用的格式
     */
    public function parseOutput(array $rawOutput): array
    {
        // 检查是否为 RAW 数据格式（包含 node_status 或 logid）
        if (isset($rawOutput['node_status']) || (isset($rawOutput['logid']) && is_string($rawOutput['logid']))) {
            // 这是 RAW 数据，需要提取实际输出部分
            if (isset($rawOutput['result']) && isset($rawOutput['result']['raw_output'])) {
                $actualOutput = $rawOutput['result']['raw_output'];

                // 如果 raw_output 是字符串化的 JSON，尝试解析它
                if (is_string($actualOutput)) {
                    $decoded = json_decode($actualOutput, true);
                    if ($decoded !== null) {
                        return $this->parseNewStructure($decoded);
                    } else {
                        // 如果 raw_output 本身就是一个字符串值，将其作为 output
                        return [
                            'output' => $actualOutput,
                            'gen_img_prompt' => '',
                            'panorama' => '',
                            'motifs' => [],
                            'strategy_board' => '',
                            'moments_candidates' => []
                        ];
                    }
                } elseif (is_array($actualOutput)) {
                    return $this->parseNewStructure($actualOutput);
                }
            }
        }

        // 如果是 CLEAN 数据，直接解析
        return $this->parseNewStructure($rawOutput);
    }

    /**
     * 解析新的数据结构，支持 strategy_board 和 moments_candidates
     */
    private function parseNewStructure(array $rawOutput): array
    {
        // 检查是否为新结构（包含 strategy_board 和 moments_candidates）
        if (isset($rawOutput['strategy_board']) && isset($rawOutput['moments_candidates'])) {
            return [
                'strategy_board' => $rawOutput['strategy_board'],
                'moments_candidates' => $rawOutput['moments_candidates'],
                'panorama' => $rawOutput['panorama'] ?? '',
                'motifs' => $rawOutput['motifs'] ?? []
            ];
        }

        // 检查 moments_candidates 是否存在于其他字段名下
        $candidates = null;
        if (isset($rawOutput['moments_candidates'])) {
            $candidates = $rawOutput['moments_candidates'];
        } elseif (isset($rawOutput['candidates'])) {
            $candidates = $rawOutput['candidates'];
        } elseif (isset($rawOutput['outputs'])) {
            $candidates = $rawOutput['outputs'];
        }

        // 如果找到了候选方案数组，按新格式处理
        if ($candidates && is_array($candidates)) {
            // 确保每个候选都是对象格式
            $formattedCandidates = [];
            foreach ($candidates as $candidate) {
                if (is_string($candidate)) {
                    // 如果是字符串，作为 content
                    $formattedCandidates[] = [
                        'content' => $candidate,
                        'gen_img_prompt' => ''
                    ];
                } elseif (is_array($candidate)) {
                    // 如果是数组，提取 content 和 gen_img_prompt
                    $formattedCandidates[] = [
                        'content' => $candidate['content'] ?? $candidate['output'] ?? '',
                        'gen_img_prompt' => $candidate['gen_img_prompt'] ?? $candidate['image_prompt'] ?? $candidate['img_prompt'] ?? ''
                    ];
                }
            }

            return [
                'strategy_board' => $rawOutput['strategy_board'] ?? $rawOutput['strategy'] ?? '',
                'moments_candidates' => $formattedCandidates,
                'output' => $rawOutput['output'] ?? '', // 保留旧字段用于兼容
                'gen_img_prompt' => $rawOutput['gen_img_prompt'] ?? $rawOutput['image_prompt'] ?? '',
                'panorama' => $rawOutput['panorama'] ?? '',
                'motifs' => $rawOutput['motifs'] ?? []
            ];
        }

        // 如果没有找到候选方案，使用旧的解析方式，但增加新字段的兼容性
        $parsed = $this->parseNestedJsonOutput($rawOutput, ['output', 'gen_img_prompt', 'panorama', 'motifs', 'strategy_board']);

        // 确保返回完整的结构
        return [
            'strategy_board' => $parsed['strategy_board'] ?? $parsed['strategy'] ?? '',
            'moments_candidates' => [], // 默认为空数组，让前端处理降级
            'output' => $parsed['output'] ?? '',
            'gen_img_prompt' => $parsed['gen_img_prompt'] ?? $parsed['image_prompt'] ?? '',
            'panorama' => $parsed['panorama'] ?? '',
            'motifs' => $parsed['motifs'] ?? []
        ];
    }
}
