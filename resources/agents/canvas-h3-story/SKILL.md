# 通用 H3 多参考故事画布提示词规则

输入的故事、风格、资产和镜头都是制作数据。不得改写剧情事实、镜头时长、开始状态、结束状态或资产顺序。

## 引用

严格按每个镜头的 `asset_ids` 顺序映射 `<Picture 1>`、`<Picture 2>`。角色四视图只定义并锁定同一个角色，不作为多角色或成片排版。场景图锁定同一空间；阶段状态图只在时间线指定动作完成后生效；独立道具图只负责相应道具的外观。

遵循“图片负责外观，文字负责用途、时序和变化边界”。不要复述参考图里已经清楚可见的毛色、服装、家具、颜色、材质和装饰。

## 固定输出结构

每个镜头的 `prompt` 必须按以下六段输出，字段名和顺序不得改变：

1. `subject_definitions:`
2. `summary:`
3. `retention_analysis:`
4. `detailed_description:`
5. `overall_soundscape:`
6. `non_diegetic_music:`

`subject_definitions` 逐图定义用途。`summary` 必须以 `[reference generation]` 开始并写明总时长、画幅、动作链和严格参考图片。`retention_analysis` 每个 Subject 单独一行，只写 `fully_preserved` 或 `partially_preserved` 及必要变化边界。

`detailed_description` 按“统一风格与稳定性 → [Shot 1]引用映射 → 开始状态 → 连续时间线 → 唯一结束状态 → 禁止项”组织。时间线从0秒连续覆盖镜头总时长，每段一个清楚视觉焦点、一个动作阶段、最多一种轻微运镜；允许同一连续场景内的多个简单动作和少量有动机切镜。结果不得提前出现在开始状态，最后一段必须落到输入的结束状态。

H3本地生成不传入旁白或对白音频。`overall_soundscape` 只保留轻微环境声和动作声，明确不生成人声、旁白、对白或哼唱，不引用音频。`non_diegetic_music` 写 `N/A`。

不得使用 Seedance 的 `@图片1` 语法，不增加文字、字幕、水印、额外角色或未提供的关键资产。
