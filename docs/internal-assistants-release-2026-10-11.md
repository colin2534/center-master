# 小红书与闲鱼助手内部版 v1.0.0

## 交付与边界

- 小红书源码：`E:/01cloud/xhs-internal-assistant`。
- 闲鱼源码：`E:/01cloud/goofish-internal-assistant`。
- 两者由原版白名单复制后改造；原会员版源码、配置、Cookie 和个人数据未修改。
- 支持自配 OpenAI 兼容 Base URL、API Key、文本模型、图片编辑模型；小红书视觉分析模型可留空。
- 采集不要求鲸贝会员。AI 文本和图片发往用户自己的供应商，由该供应商计费。
- ZIP 仅含源码、扩展、依赖清单、安装/启动脚本和说明；不含 data、node_modules、环境文件和日志。
- 依赖 Node.js 20+；安装时 npm ci。内部版与对应会员版使用相同端口，不同时启动。
- Windows 发布包文件名采用 ASCII，ZIP 内安装说明为中文。

## 网站

- 小红书：`/user#/materials/xiaohongshu-benchmarks`，同时在授权设置页显示管理员下载入口。
- 闲鱼：`/user#/marketing/goofish-assistant`。
- 下载包存储在 `storage/app/private/internal-assistants`，不放 public。
- 下载接口只允许已启用的 admin guard 会话；普通用户与访客返回 403。
- 管理员需在同一浏览器登录网站管理后台后访问对应用户菜单，再把原始 ZIP 分发给内部员工。
- 本次不增加员工账号白名单；后续若需员工自行下载，应单独加入授权管理。

## 验证

- 小红书 Node 全套测试 7/7；闲鱼 Node 全套测试 8/8。
- 自配 API 用本地假供应商验证 endpoint、模型、Authorization、配置保存、密钥不回传及配置文件禁止下载；没有调用付费模型。
- 网站新增权限测试 3/3，10 个断言，覆盖访客、普通用户、启用/停用管理员、固定包名及下载响应。
- 两个网站菜单和本地设置弹窗在 1440、1024、390 宽度验证，浏览器无 pageerror；网站管理员状态在 UI 验收中模拟，权限由后端测试独立验证。
- 网站生产构建通过。
- 全站 PHP 测试 246 通过、49 失败；失败包含 AnimatedStorybookBatchedPlanTest、AttachmentServiceTest、旧 Auth/Settings 测试及 YunwuDirectConnectionTest，未因本交付扩展修复。
- ZIP 内容检查：小红书 17 个条目、闲鱼 19 个条目，无禁止文件。
- 线上部署使用 `scripts/deploy-internal-assistants.sh`，仅同步本次控制器、路由、Vue 文件、构建资产与私有 ZIP；未执行迁移或服务重启。
- 线上私有 ZIP SHA256 与本地一致；匿名元数据返回 can_download=false，匿名下载返回 HTTP403。

## 安装包校验

| 文件 | SHA256 |
| --- | --- |
| jingbei-xhs-internal-v1.0.0.zip | 342ee7edca1a856893d9988fbd14d4552116654b1e7e09f030308ca4f56804b1 |
| jingbei-goofish-internal-v1.0.0.zip | a8d6ee103edd928590ea959e5aa7a9afcc116f1738272e1e4066a6cea23922a3 |

员工首次使用仍需用自己的供应商测试：文本联通不代表图片编辑模型可用；图片供应商须支持 multipart `/v1/images/edits`。
