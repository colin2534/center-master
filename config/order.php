<?php

return [
    // 订单号前缀
    'out_trade_no_prefix' => env('PAY_OUT_TRADE_NO_PREFIX', 'ORD'),

    // 微信支付回调 URL - {MchId} 会被替换为商户 ID
    'weixin_notify_url' => env('PAY_WEIXIN_NOTIFY_URL', 'https://your-domain.com/api/order/notify/weixin/{MchId}'),

    // 支付宝回调 URL - {MchId} 会被替换为商户 ID
    'alipay_notify_url' => env('PAY_ALIPAY_NOTIFY_URL', 'https://your-domain.com/api/order/notify/alipay/{MchId}'),

    // 默认收款商户 ID
    'default_mch_id' => (int)env('ORDER_DEFAULT_MCH_ID', 0),
];
