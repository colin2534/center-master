# 收钱吧 C 扫 B 支付接入文档

本文档用于记录本项目已完成的收钱吧 C 扫 B 聚合支付接入方案，后续迁移到英语外教网站时可以按本文档复用，避免重复踩坑。

## 1. 当前接入目标

- 用户在工作台选择固定充值金额，生成收钱吧聚合支付二维码。
- 用户使用微信、支付宝、云闪付等渠道扫码支付。
- 系统通过“回调 + 主动查询”共同确认订单状态。
- 支付成功后，系统给用户余额入账。
- 用户端展示全部充值流水。
- 管理后台展示订单流水、余额流水、支付接口日志，便于财务核对和问题排查。

## 2. 商户与开发者参数

以下参数由收钱吧下发。

| 字段 | 当前值 | 说明 |
| --- | --- | --- |
| vendor_sn | `91803614` | 开发者序列号 |
| vendor_key | 不写入仓库 | 开发者密钥，必须只放 `.env` 或服务器密钥配置 |
| app_id | `2026061500011790` | C 扫 B 应用 ID |
| 测试激活码 | `58675719` | 仅验收阶段使用，有效期至 `2026-06-23` |
| 正式激活码 | 待收钱吧提供 | 正式商户验收通过后由收钱吧提供 |
| device_id | `GEMSBABY_AI_RECHARGE_001` | 同一个 app_id 下必须唯一 |

重要原则：

- `vendor_key`、`terminal_key`、正式激活码、公钥私密配置不要提交到 GitHub。
- 测试激活码只用于验收，不代表真实结算主体。
- 正式上线前必须用正式激活码重新激活终端。

## 3. 环境变量

本项目使用 `config/shouqianba.php` 读取以下环境变量：

```env
SHOUQIANBA_BASE_URL="https://vsi-api.shouqianba.com"
SHOUQIANBA_ENABLED=false
SHOUQIANBA_VENDOR_SN=91803614
SHOUQIANBA_VENDOR_KEY=
SHOUQIANBA_APP_ID=2026061500011790
SHOUQIANBA_ACTIVATE_CODE=
SHOUQIANBA_DEVICE_ID="GEMSBABY_AI_RECHARGE_001"
SHOUQIANBA_TERMINAL_SN=
SHOUQIANBA_TERMINAL_KEY=
SHOUQIANBA_CHECKIN_DATE=
SHOUQIANBA_NOTIFY_URL="${APP_URL}/payment/shouqianba/notify"
SHOUQIANBA_RETURN_URL="${APP_URL}/payment/shouqianba/return"
SHOUQIANBA_ORDER_EXPIRE_MINUTES=4
SHOUQIANBA_PAYWAY=3
SHOUQIANBA_SUB_PAYWAY=2
SHOUQIANBA_OPERATOR="GEMSBABY"
SHOUQIANBA_PUBLIC_KEY=
```

支付方式参考：

| payway | 含义 |
| --- | --- |
| `2` | 支付宝 |
| `3` | 微信 |
| `17` | 云闪付 |

当前用户前台已去掉支付方式选择，默认使用收钱吧聚合支付能力。可用渠道以正式商户开通情况为准。

## 4. 核心代码位置

| 文件 | 作用 |
| --- | --- |
| `config/shouqianba.php` | 收钱吧配置 |
| `app/Services/Payment/ShouqianbaService.php` | 激活、签到、预下单、查询、回调同步、退款、接口日志 |
| `app/Http/Controllers/User/RechargeController.php` | 用户充值下单、查询、历史流水、重新支付 |
| `app/Http/Controllers/Payment/ShouqianbaNotifyController.php` | 收钱吧异步回调入口 |
| `app/Http/Controllers/Admin/ShouqianbaController.php` | 后台激活、签到、退款、日志查询 |
| `app/Http/Controllers/Admin/OrderController.php` | 后台订单流水管理 |
| `resources/js/user/views/ai/workflow/Recharge.vue` | 用户端充值页面 |
| `resources/js/admin/views/OrderManagement.vue` | 管理后台订单流水页面 |
| `resources/views/payment/shouqianba-return.blade.php` | 支付 return_url 跳转页 |

## 5. 路由

### 用户端

```text
GET  /user/recharge/options
POST /user/recharge/orders
GET  /user/recharge/orders/pending
GET  /user/recharge/orders/history
GET  /user/recharge/orders/{outTradeNo}
POST /user/recharge/orders/{outTradeNo}/repay
```

### 支付回调与返回页

```text
POST /payment/shouqianba/notify
GET  /payment/shouqianba/return
```

线上返回页：

```text
https://ai.gemsbaby.com/payment/shouqianba/return
```

注意：

- `return_url` 只用于展示支付后的返回页，不能作为支付成功依据。
- 订单最终状态必须以收钱吧回调和主动查询为准。

### 管理后台

```text
GET  /api/admin/orders
GET  /api/admin/orders/{id}
GET  /api/admin/shouqianba/status
POST /api/admin/shouqianba/activate
POST /api/admin/shouqianba/checkin
POST /api/admin/shouqianba/orders/{order}/refund
GET  /api/admin/shouqianba/logs
```

## 6. 数据库改动

### orders 表新增字段

用于保存收钱吧订单号、交易号、支付方式、支付金额、退款等信息。

关键字段：

```text
channel
channel_order_id
channel_trade_no
channel_payway
channel_payway_name
channel_sub_payway
channel_order_status
channel_payment
channel_data
refund_price
refund_data
refunded_at
expired_at
```

### payment_api_logs 表

用于记录每一次收钱吧接口请求和响应，便于验收和线上排查。

关键字段：

```text
provider
order_id
out_trade_no
endpoint
method
request_payload
response_payload
http_status
result_code
biz_result_code
success
duration_ms
error_message
```

## 7. 支付流程

### 7.1 终端激活

1. 后台输入激活码。
2. 请求收钱吧 `/terminal/activate`。
3. 成功后获得：
   - `terminal_sn`
   - `terminal_key`
4. 系统写入 `.env`，同时写入 `storage/app/shouqianba_terminal.json`。
5. `SHOUQIANBA_ENABLED=true`。

注意：

- 测试商户激活码只用于验收。
- 正式激活码拿到后，必须重新激活正式商户。

### 7.2 签到

1. 每天第一次调用支付接口前自动签到。
2. 请求收钱吧 `/terminal/checkin`。
3. 成功后更新当天 `terminal_key` 和 `checkin_date`。
4. 如果当天已签到，系统跳过重复签到。

### 7.3 创建充值订单

1. 用户选择金额。
2. 系统创建本地订单，生成网站订单号 `out_trade_no`。
3. 当前固定金额：
   - 10
   - 20
   - 50
   - 100
4. 本地开发环境允许 `0.01` 等自定义金额，方便验收测试。
5. 订单有效期当前为 4 分钟。

### 7.4 预下单生成二维码

1. 请求收钱吧 `/upay/v2/precreate`。
2. `client_sn` 使用网站订单号 `out_trade_no`。
3. 金额使用“分”为单位传递。
4. 返回 `qr_code` 后前端展示二维码。
5. 同步写入：
   - 收钱吧订单号 `sn`
   - 支付方式
   - 订单状态
   - 原始响应 `channel_data.precreate`

### 7.5 轮询查询

用户支付页会主动查询订单状态。

建议策略：

- 创建订单后，前几分钟每 `3-5` 秒查询一次。
- 未支付状态继续等待。
- 支付成功后立即刷新余额与充值流水。
- 超过本地订单过期时间后，关闭订单或提示重新下单。

当前查询接口请求收钱吧：

```text
/upay/v2/query
```

### 7.6 异步回调

收钱吧回调地址：

```text
/payment/shouqianba/notify
```

处理规则：

1. 读取原始请求体。
2. 使用收钱吧公钥验证回调签名。
3. 验签失败返回 `400`。
4. 根据 `client_sn` 查找本地订单。
5. 如果订单不存在，记录日志后返回 `success`，避免收钱吧无限重试。
6. 如果订单存在，按回调数据同步本地订单状态。
7. 处理成功后必须返回字符串：

```text
success
```

### 7.7 入账

只有满足以下条件才入账：

- 通信层成功。
- 收钱吧业务状态为支付成功。
- 金额与本地订单金额一致。
- 本地订单仍处于待支付状态。

入账过程使用数据库事务和订单行锁，防止重复回调、重复查询导致重复加余额。

### 7.8 重新支付

当前设计不是重新创建新订单，而是复用同一笔未支付订单。

规则：

- 订单必须是待支付。
- 订单不能过期。
- 点击“重新支付”前会先查询收钱吧状态。
- 如果已支付，直接同步为成功。
- 如果仍待支付，继续展示原订单二维码。

验收里的“商户内部订单重复测试”应使用同一笔待支付订单重新支付，而不是新建一笔订单。

## 8. 退款流程

后台退款接口：

```text
POST /api/admin/shouqianba/orders/{order}/refund
```

规则：

- 只允许已支付订单退款。
- 支持部分退款和全额退款。
- `refund_request_no` 做幂等，重复请求同一退款单号不会重复扣余额。
- 如果是余额充值订单，退款时会同步扣减用户余额。
- 用户余额不足时，不自动退款，必须人工核对。

退款成功后写入：

```text
refund_price
refund_data
refunded_at
```

全额退款后订单状态改为已退款。

## 9. 验收重点

### 9.1 基础机制

| 验收项 | 当前实现 |
| --- | --- |
| 激活 | 支持后台激活，保存 `terminal_sn` / `terminal_key` |
| 签到 | 每天自动签到，后台也支持手动签到 |
| 退款 | 支持部分退款和全额退款，带幂等控制 |
| 交易记录 | 订单、余额流水、接口日志均有存储 |
| 接口日志 | 每次收钱吧请求都有请求/响应日志 |
| return_url | 独立返回页，不用 return_url 判断支付结果 |

### 9.2 交易测试

| 验收项 | 当前实现 |
| --- | --- |
| 支付成功 | 主动查询或回调同步订单为成功并入账 |
| 支付失败 | 查询到终态失败后关闭订单 |
| 重复交易 | 同一待支付订单重新支付，不重复创建订单 |

### 9.3 回调机制

| 验收项 | 当前实现 |
| --- | --- |
| 轮询机制 | 用户端主动查询订单状态 |
| 回调 + 轮询机制 | 回调和查询都走同一套订单状态同步逻辑 |
| 回调验签机制 | 使用收钱吧公钥验签 |
| 回调响应机制 | 成功处理后返回 `success` |
| 订单状态判断机制 | 通信层、业务层、订单状态三层判断 |
| 退款流水状态判断机制 | 通信层、业务层、退款流水状态三层判断 |

## 10. 英语外教网站复用步骤

迁移到英语外教网站时建议按以下顺序执行：

1. 新增 `config/shouqianba.php`。
2. 新增收钱吧服务类，保留激活、签到、预下单、查询、回调、退款、日志能力。
3. 新增 `payment_api_logs` 表。
4. 在订单表或支付表中补充收钱吧字段。
5. 用户下单时生成本地订单号，并作为 `client_sn` 传给收钱吧。
6. 用户支付页展示二维码，并做主动查询。
7. 配置 `/payment/shouqianba/notify` 回调。
8. 配置 `/payment/shouqianba/return` 返回页。
9. 后台增加订单流水和接口日志。
10. 测试商户验收通过后，切换正式激活码重新激活。
11. 部署时执行 `php artisan migrate --force`，确保订单字段和支付日志表已创建。

## 11. 关键踩坑点

- 测试激活码对应的是测试商户，不是你的正式收款主体。
- 不能把 `return_url` 当作支付成功依据。
- 不能新建订单来做“重新支付”，应复用原待支付订单。
- 回调必须验签。
- 回调成功必须返回纯文本 `success`。
- 金额必须用“分”传给收钱吧。
- 支付成功前不要给用户入账。
- 回调和主动查询可能同时到达，必须用事务和订单状态防重复入账。
- 退款必须做本地幂等。
- 正式上线前必须确认 `.env` 指向正式商户参数和正式激活后的终端参数。
- 如果生产环境使用 SQLite，部署脚本必须排除 `database/*.sqlite` 和 `database/*.sqlite-*`，否则会用本地数据库覆盖线上用户、订单和余额数据。

## 12. 官方资料

- C 扫 B 对接指南：`https://wosai-files.oss-cn-hangzhou.aliyuncs.com/api_doc/CSB.pdf`
- 验收表：`https://wosai-files.oss-cn-hangzhou.aliyuncs.com/api_doc/CSB_yanshou.xlsx`
- 收钱吧公钥：`https://wosai-files.oss-cn-hangzhou.aliyuncs.com/api_doc/gongyao.txt`
- 回调验签示例：`https://wosai-files.oss-cn-hangzhou.aliyuncs.com/api_doc/qianmingfangan.pdf`
