# 🤖 AI 工作流引擎计费规则说明文档
1. 概述
   为适配多样化的 AI 应用场景（如：文案生成、AI 绘图、视频生成及复杂混合工作流），本系统的 AI 工作流引擎采用**“异步结算”**机制，统一使用用户的 算力积分（workflow_points） 进行结算。
针对不同底层大模型（Coze/大语言模型/生图模型）的计费特性，系统当前支持 3 种灵活的计费模式。

2. 计费模式详解

模式一：纯 Token 计费模式
适用场景：纯文本类工作流（如：公众号文章生成、文案撰写、知识库问答等）。
触发条件：工作流执行完毕后，Token 消耗量 > 0，且无具体的产出数量（即 count 不计入或为 0）。
计费公式：
实际扣费 = 消耗的总 Token 数 ÷ Token 汇率（token_ratio）

模式二：纯次数（Count）计费模式

适用场景：固定定价的媒体生成类工作流（如：AI 绘画、固定模板的视频生成等）。此类模型通常不返回 Token 消耗，或业务规定按“张数/个/秒”一口价收费。
触发条件：工作流执行完毕后，Token 消耗记录为 0，且通过 Coze 返回了有效的执行次数/产出物数量（count > 0）。
计费公式：
实际扣费 = 产出数量（count） × 单次基准费用（base_fee）

模式三：混合计费模式（Token + Count）
适用场景：复合型高级工作流。例如：先调用 LLM 扩写用户的 Prompt（消耗 Token），再将优化后的 Prompt 传给生图模型生成图片（产生 Count 次数）。
触条件：工作流执行完毕后，Token 消耗量 > 0，且同时返回了有效的产出数量（count > 0）。
计费公式：
实际扣费 = (消耗的总 Token 数 ÷ Token 汇率) + (产出数量 count × 单次基准费用 base_fee)



## 以下价格记录为工作流运行一次“count”为“1”时的插件使用计费，不包含“token”计费
### 文生视频工作流计费价格
- **t2v_test0001**: 每次使用 0.2615 元
- **t2v_test0002**: 每次使用 0.2 元
- **t2v_test0003**: 每次使用 0.269 元
- **t2v_test0004**: 每次使用 0.2 元

### 文生图工作流计费价格

- **xuexiliriqian**: 每次使用 0.25元
- **PsychologicalImg**：每次使用0.259元




## 计费示例

这是扣费配置的示例

return [
        'workflow' => [
        // 工作流 A：AI 朋友圈（便宜）
        'ai_moments' => [
        'name' => '朋友圈文案',
        'workflow_id' => '111111',
        'base_fee' => 5, // 👈 count=1 时，扣 5 算力
        ],

        // 工作流 B：数字人分身视频（很贵）
        'digital_human_video' => [
            'name' => '数字人分身',
            'workflow_id' => '222222',
            'base_fee' => 100, // 👈 count=1 时，扣 100 算力
        ],

        // 工作流 C：纯 Token 计费的小红书爆款（不按次收基础费）
        'xhs_copywriting' => [
            'name' => '小红书文案',
            'workflow_id' => '333333',
            'base_fee' => 0, // 👈 不收基础次费，纯按 Token 算钱
            'token_ratio' => 50,
        ],
    ]
];
具体公式
Token费用 = ceil(实际Token消耗量 ÷ Token汇率)

Count费用 = 提取的Count数量 × 基础费用

最终费用 = Token费用 + Count费用

示例说明
以刚才的例子为例：
Token消耗：46685
配置：token_ratio = 50，base_fee = 0
Token费用：ceil(46685 ÷ 50) = ceil(933.7) = 934
Count费用：0 × 0 = 0
最终费用：934 + 0 = 934
计费模式
系统支持三种计费模式：
纯Token计费：tokenCost > 0, countCost = 0

纯Count计费：tokenCost = 0, countCost > 0

混合计费：tokenCost > 0, countCost > 0
