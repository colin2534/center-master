<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * UniversalJsonParser 功能测试
 */
class UniversalJsonParserTest extends TestCase
{
    /**
     * 测试 UniversalJsonParser trait 是否能正确解析嵌套JSON
     */
    public function test_universal_json_parser_can_parse_nested_json()
    {
        // 创建一个临时类来测试trait
        $parser = new class {
            use \App\Services\Workflow\Traits\UniversalJsonParser;

            public function testParse($rawOutput, $targetKeys = ['output', 'gen_img_prompt'])
            {
                return $this->parseNestedJsonOutput($rawOutput, $targetKeys);
            }
        };

        // 测试基本JSON解析
        $rawOutput = [
            'output' => '{"output":"这是一段测试文案","gen_img_prompt":"一只可爱的小猫"}'
        ];

        $result = $parser->testParse($rawOutput);

        $this->assertEquals('这是一段测试文案', $result['output']);
        $this->assertEquals('一只可爱的小猫', $result['gen_img_prompt']);

        // 测试双重嵌套JSON解析
        $rawOutput2 = [
            'output' => '{"Output":"{\\"output\\":\\"双重嵌套测试文案\\",\\"gen_img_prompt\\":\\"双重嵌套图片提示\\"}"}'
        ];

        $result2 = $parser->testParse($rawOutput2);

        $this->assertEquals('双重嵌套测试文案', $result2['output']);
        $this->assertEquals('双重嵌套图片提示', $result2['gen_img_prompt']);

        // 测试motifs模糊匹配
        $rawOutput3 = [
            'output' => '{"output":"测试文案","motifs1":"motif1内容","motifs2":"motif2内容","motifs3":"motif3内容"}'
        ];

        $result3 = $parser->testParse($rawOutput3, ['output', 'motifs']);

        $this->assertEquals('测试文案', $result3['output']);
        $this->assertIsArray($result3['motifs']);
        $this->assertCount(3, $result3['motifs']);
        $this->assertContains('motif1内容', $result3['motifs']);
        $this->assertContains('motif2内容', $result3['motifs']);
        $this->assertContains('motif3内容', $result3['motifs']);

        echo "UniversalJsonParser 测试通过！\n";
    }
}
