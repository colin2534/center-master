# 用户中心 - 子模块：AI 心境
1. 本模块为用户中心下的子模块，用户中心本身已构建完成，只需要完成本模块的功能。
2. 注意：忽略以下文件和目录`app/Http/Controllers/User/AiWorkflowController.php`, `app/Http/Controllers/User/WorkflowConfigController.php`, `resources/js/user/views/ai`

## 模块基本说明
这是一个档案管理、AI对话的功能模块，用来辅助心理咨询师管理客户资料、辅助心理咨询。
用户可为每一个客户建立一个档案，档案内可以录入多种数据：不同类型的测评报告、家长反馈、学校反馈等。
用户跟AI进行对话询问，AI分析客户档案给出回答。

## 基本规则
1. 后端接口文件放置统一放置在`app/Http/Controllers/User/Archive`目录下
2. 后端路由统一放置在`/user/archive`下
3. 前端页面统一放置在`resources/js/user/views/Archive`目录下
4. 文档后续以`本模块`称呼`用户中心 - 子模块：AI 心境`

## 基本数据结构参考

### 档案表 archive
```text
id 自增长id
user_id 归属用户
name 客户名称
count 咨询次数
counseling_id 正在进行的咨询编号
data 该档案已录入多少份资料
analyze_id 当前正在进行的咨询，没有值则说明没有进行咨询
message_id 当前正在进行的AI对话ID
message_history 历史AI对话ID
```

### 档案-资料表 archive_data
```text
archive_id 归属哪份档案
type 资料类型：1=自定义资料,2=青少年学习能力测评数据,2=儿童学习能力测评数据,3=父母效能测评数据
name 资料名称
text 资料内容，纯文本
custom_prompt 自定义资料的提示词
expired 该资料是否已过期，过期资料在AI分析时，需要忽略
```
在调用AI模型时，资料数据前需要拼接提示词，提示词从`resources/Prompt/Archive`目录下加载。例如：type=2的资料，文件路径`resources/Prompt/Archive/DataType_2.md`

### 档案-咨询记录表 archive_analyze
```text
archive_id 归属哪份档案
solutions AI生成的咨询方案
solutions_status 生成状态：0=未生成 1=生成中 2=完成
message_id 当前正在进行的AI对话ID
message_history 历史AI对话ID
file_audio_id 咨询过程录音文件
summary AI对整个咨询过程的总结分析
summary_status 是否已生成总结分析
status 咨询状态：0=咨询中 1=咨询完成
```

### 档案-AI对话记录表 archive_message
```text
archive_id 归属哪份档案
messages 对话记录内容，json格式
status 状态：0=等待AI回复；1=等待用户发送消息
```
messages 字段的内容格式：
```json5
[
    {
        "role": "system", // 消息类型：system=系统提示词 user=用户发送的消息 assistant=ai回复内容
        "content": "" // 消息内容文本
    }
]
```
1. 追加消息内容时，可使用mysql的json追加功能，降低消耗。
2. AI对话过程使用异步任务队列`app/Jobs/ArchiveAsyncCallMessages`，避免PHP超时。
#### 执行流程
##### 1. 开始新对话
1. 生成系统提示词(type=system)，从`resources/Prompt/Archive/Message.md`加载基础系统提示词
2. 加入客户资料`archive_data`内容(type=user)
3. 创建新的数据表记录，1、2步骤生成的内容记录到`message`字段内，status=0
##### 2. 请求大模型
1. 在queue队列`app/Jobs/ArchiveAsyncMessages`请求大模型，避免php超时
2. AI回复内容(type=assistant)写入`messages`，status修改为1
##### 3. 用户发送消息
1. 用户发送消息(type=user)写入`messages`
2. 重复第2步

## 功能
### 1. 档案列表页面
1. 在此页面检索、浏览列表。
2. 输入客户名称创建新的档案。
3. 列表最后一列为操作按钮：当`archive.analyze_id`有值时，显示`继续咨询`。其他情况显示`查看资料`、`开始咨询`、`咨询记录`

### 2 咨询页面
与AI对话时，如果`message_id`为空，则创建新的AI对话记录。

#### 2.1 页面布局
分左右两栏布局，左边为AI聊天框，右侧为资料查看。
1. AI聊天框分上中下三栏。上部分为聊天记录。中间为用户消息内容输入框。下部分为按钮列表：`开启新的对话`、`发送消息`
2. 右侧资料分上下栏，上部分为资料切换tab，当点击某项资料时，加载资料内容后显示在下部分。资料内容为md文档格式。

#### 2.2 本页面承担两项功能：
##### 2.2.1 档案资料
此时`message_id`和`message_history`应该使用`archive`表的字段。
##### 2.2.2 咨询中
- 此时`message_id`和`message_history`应该使用`archive_analyze`表的字段。
- 根据url的query参数type来判断显示哪种功能，当功能为`咨询中`还需要额外的参数`archive_analyze.id`来识别是哪份咨询记录
- 需要在`AI聊天框`下部分增加按钮`结束咨询`。
    - 点击后弹出上传录音文件对话框，录音文件时长不能小于10分钟大于120分钟。
    - 上传完毕后点击确定结束本次咨询。
    - 将`archive_analyze.status`标记为1，`archive.analyze_id`标记为0。
    - 创建异步queue`resources/Prompt/Archive/AnalyzeSummary`，分析督导本次咨询（这功能暂不实现，后端留出空接口即可）
        - 生成系统提示词(type=system)，从`resources/Prompt/Archive/AnalyzeSummary.md`加载基础系统提示词
        - 加入客户资料`archive_data`内容(type=user)
        - 加入从录音中提取的文字
        - 调用大模型，将结果写入`summary`。调用前后需要更新`summary_status`状态
- 右侧资料额外增加一项`AI生成的咨询方案`，显示`solutions`当其中的内容；当`solutions_status`=0时，显示`生成方案`按钮。当`solutions_status`=1时，显示正在生成。当`solutions_status`=2时，显示`重新生成方案`按钮。
    - 生成系统提示词(type=system)，从`resources/Prompt/Archive/AnalyzeSolutions.md`加载基础系统提示词
    - 加入客户资料`archive_data`内容(type=user)
    - 像`app/Jobs/ArchiveAsyncMessages`创建异步queue`app/Jobs/ArchiveAsyncAnalyzeSolutions`，待ai回复后，将结果写入`solutions`。调用前后需要更新`solutions_status`状态

