<?php

namespace App\Services;

class GoofishAssistantImagePrompt
{
    public function build(string $instruction): string
    {
        return implode("\n", [
            '你是鲸贝AI+闲鱼商品图片二创助手。',
            '先结合用户要求判断图片是实物商品、服务场景、资料截图还是信任背书，再进行自然、可信的差异化优化。',
            '硬性规则：不得改变实物的品牌、型号、数量、颜色、结构、成色、瑕疵和配件；不得伪造价格、成绩、证书、聊天记录、用户评价或服务效果。',
            '保留真实主体和有效文字，改善构图、光线、背景层次与视觉重心；避免生硬广告海报、夸张营销和明显AI质感。',
            '用户本次要求：',
            trim($instruction),
        ]);
    }
}
