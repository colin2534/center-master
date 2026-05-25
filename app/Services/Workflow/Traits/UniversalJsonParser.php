<?php

namespace App\Services\Workflow\Traits;

trait UniversalJsonParser
{
    /**
     * 检测字符串是否为有效的JSON
     */
    private function isJsonString($string): bool
    {
        if (!is_string($string) || strlen($string) < 2) {
            return false;
        }

        // 快速检查是否以 { 或 [ 开头和结尾
        $trimmed = trim($string);
        if (($trimmed[0] !== '{' && $trimmed[0] !== '[') ||
            ($trimmed[strlen($trimmed) - 1] !== '}' && $trimmed[strlen($trimmed) - 1] !== ']')) {
            return false;
        }

        json_decode($string);
        return json_last_error() === JSON_ERROR_NONE;
    }

    /**
     * 递归解析嵌套的JSON字符串
     */
    private function recursivelyParseJson($data, int $maxDepth = 10): array
    {
        if ($maxDepth <= 0) {
            return is_array($data) ? $data : [$data];
        }

        if (is_string($data) && $this->isJsonString($data)) {
            $decoded = json_decode($data, true);
            if (is_array($decoded)) {
                return $this->recursivelyParseJson($decoded, $maxDepth - 1);
            }
        }

        if (is_array($data)) {
            $result = [];
            foreach ($data as $key => $value) {
                if (is_string($value) && $this->isJsonString($value)) {
                    $parsedValue = json_decode($value, true);
                    if (is_array($parsedValue)) {
                        $result[$key] = $this->recursivelyParseJson($parsedValue, $maxDepth - 1);
                    } else {
                        $result[$key] = $value;
                    }
                } else {
                    $result[$key] = $value;
                }
            }
            return $result;
        }

        return is_array($data) ? $data : [$data];
    }

    /**
     * 提取目标值，支持模糊匹配
     */
    private function extractTargetValues(array $data, array $targetKeys): array
    {
        $result = array_fill_keys($targetKeys, '');

        // 从整个数据结构中查找目标键
        foreach ($targetKeys as $targetKey) {
            $foundValues = $this->findAllOccurrences($data, $targetKey);

            if (!empty($foundValues)) {
                // 过滤掉复合对象，优先选择原始值（字符串、数字等）
                $primitiveValues = array_filter($foundValues, function($value) {
                    return !is_array($value);
                });

                // 如果有原始值，使用第一个；否则使用第一个找到的值
                if (!empty($primitiveValues)) {
                    $result[$targetKey] = reset($primitiveValues);
                } else {
                    // 对于数组值，根据键类型处理
                    $firstValue = reset($foundValues);
                    if ($targetKey === 'motifs' || strpos(strtolower($targetKey), 'motifs') === 0) {
                        // 对于motifs类型，合并所有找到的值
                        $allMotifs = [];
                        foreach ($foundValues as $values) {
                            if (is_array($values)) {
                                $allMotifs = array_merge($allMotifs, $values);
                            } else {
                                $allMotifs[] = $values;
                            }
                        }
                        $result[$targetKey] = !empty($allMotifs) ? $allMotifs : '';
                    } else {
                        // 对于其他键，尝试将数组转换为字符串或获取有意义的内容
                        if (is_array($firstValue) && count($firstValue) == 1) {
                            $firstElement = reset($firstValue);
                            $result[$targetKey] = $firstElement;
                        } else {
                            $result[$targetKey] = $firstValue;
                        }
                    }
                }
            }
        }

        // 处理motifs模糊匹配（motifs1, motifs2等）
        $motifsPatternMatches = [];
        $this->collectMotifsPatternMatches($data, $motifsPatternMatches);

        if (!empty($motifsPatternMatches) && isset($result['motifs']) && is_array($result['motifs'])) {
            $result['motifs'] = array_merge($result['motifs'], $motifsPatternMatches);
        } elseif (!empty($motifsPatternMatches) && empty($result['motifs'])) {
            $result['motifs'] = $motifsPatternMatches;
        }

        // 扁平化数组值（如果只有一个元素）
        foreach ($result as $key => $value) {
            if (is_array($value) && count($value) === 1) {
                $result[$key] = $value[0];
            } elseif (is_array($value) && count($value) > 1) {
                // 保持数组格式，仅对一维数组去重
                if ($key === 'motifs') {
                    // motifs 特殊处理：展平可能的嵌套数组并去重
                    $flattened = [];
                    array_walk_recursive($value, function($item) use (&$flattened) {
                        $flattened[] = $item;
                    });
                    $result[$key] = array_values(array_unique($flattened));
                } else {
                    // 对于其他键，只对值为标量的一维数组去重
                    $hasOnlyScalars = true;
                    foreach ($value as $item) {
                        if (is_array($item) || is_object($item)) {
                            $hasOnlyScalars = false;
                            break;
                        }
                    }

                    if ($hasOnlyScalars) {
                        $result[$key] = array_values(array_unique($value));
                    } else {
                        // 如果包含数组或对象，则不去重
                        $result[$key] = array_values($value);
                    }
                }
            }
        }

        return $result;
    }

    /**
     * 在数据结构中查找所有指定键的出现
     */
    private function findAllOccurrences(array $data, string $targetKey, ?array &$results = null): array
    {
        if ($results === null) {
            $results = [];
        }

        foreach ($data as $key => $value) {
            if (strtolower($key) === strtolower($targetKey)) {
                $results[] = $value;
            }

            if (is_array($value)) {
                $this->findAllOccurrences($value, $targetKey, $results);
            }
        }

        return $results;
    }

    /**
     * 收集motifs模式匹配（motifs1, motifs2等）
     */
    private function collectMotifsPatternMatches(array $data, array &$results): void
    {
        foreach ($data as $key => $value) {
            if (preg_match('/^motifs\d+$/', strtolower($key))) {
                if (is_array($value)) {
                    foreach ($value as $item) {
                        if (!is_array($item)) {
                            $results[] = $item;
                        }
                    }
                } else {
                    $results[] = $value;
                }
            }

            if (is_array($value)) {
                $this->collectMotifsPatternMatches($value, $results);
            }
        }
    }

    /**
     * 辅助方法：将数组转换为字符串
     */
    private function convertArrayToString(array $arr): string
    {
        // 如果数组包含text或其他常见文本键，优先使用
        if (isset($arr['text'])) {
            return (string)$arr['text'];
        }
        if (isset($arr['content'])) {
            return (string)$arr['content'];
        }
        if (isset($arr['prompt'])) {
            return (string)$arr['prompt'];
        }

        // 否则尝试将数组的第一个字符串值作为结果
        foreach ($arr as $value) {
            if (is_string($value)) {
                return $value;
            }
            if (is_array($value)) {
                return $this->convertArrayToString($value);
            }
        }

        // 最后返回序列化的数组
        return json_encode($arr, JSON_UNESCAPED_UNICODE);
    }

    /**
     * 辅助方法：检查数组是否为关联数组
     */
    private function isAssoc(array $arr): bool
    {
        if ([] === $arr) return false;
        return array_keys($arr) !== range(0, count($arr) - 1);
    }

    /**
     * 在多维数组中查找指定键的值
     */
    private function findValueByKey(array $data, string $key): ?string
    {
        foreach ($data as $k => $value) {
            if (strtolower($k) === strtolower($key)) {
                if (is_array($value)) {
                    return $this->convertArrayToString($value);
                }
                return (string)$value;
            }

            if (is_array($value)) {
                $result = $this->findValueByKey($value, $key);
                if ($result !== null) {
                    return $result;
                }
            }
        }

        return null;
    }

    /**
     * 递归遍历数组并应用回调函数
     */
    private function traverseArray(array $array, callable $callback, string $parentKey = ''): void
    {
        foreach ($array as $key => $value) {
            if (is_array($value)) {
                $this->traverseArray($value, $callback, $key);
            } else {
                $callback($value, $key);
            }
        }
    }

    /**
     * 遍历数组以查找目标键
     */
    private function traverseArrayForTargets(array $array, callable $callback, string $parentKey = ''): void
    {
        foreach ($array as $key => $value) {
            if (is_array($value)) {
                $this->traverseArrayForTargets($value, $callback, $key);
            } else {
                $callback($value, $key);
            }
        }
    }

     /**
      * 解析嵌套JSON输出的主方法
      */
     public function parseNestedJsonOutput(array $rawOutput, array $targetKeys = ['output', 'gen_img_prompt']): array
     {
         // 首先对整个输入进行递归解析
         $fullyParsed = $this->recursivelyParseJson($rawOutput);

         // 提取目标字段
         return $this->extractTargetValues($fullyParsed, $targetKeys);
     }

     /**
      * 静态版本：解析嵌套JSON输出的主方法
      */
     public static function parseNestedJsonOutputStatic(array $rawOutput, array $targetKeys = ['output', 'gen_img_prompt']): array
     {
         // 创建一个临时实例来使用trait方法
         $tempInstance = new class {
             use UniversalJsonParser;
         };

         // 首先对整个输入进行递归解析
         $fullyParsed = $tempInstance->recursivelyParseJson($rawOutput);

         // 提取目标字段
         return $tempInstance->extractTargetValues($fullyParsed, $targetKeys);
     }
}
