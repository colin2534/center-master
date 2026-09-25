# 鲸贝AI小红书助手正式版 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 将 `E:\01cloud\xhs-independent-assistant` 制作为可收费交付、可在任意可写目录安装运行、无开发者隐私数据的 `鲸贝AI-小红书助手-v1.0.0.zip`。

**Architecture:** 保留现有 Node.js 本地服务、网页工作台和 Chrome/Edge 扩展，不引入安装器或自动更新。运行配置和用户内容统一落在安装目录下的 `data`；PowerShell 构建脚本只按白名单复制程序文件，随后执行静态隐私扫描、自动化测试、隔离安装和健康检查，最后生成 ZIP、逐文件完整性清单和发布清单。

**Tech Stack:** Windows Batch、PowerShell 5.1+、Node.js 20+、原生 Node test runner、Chrome/Edge Manifest V3、Sharp。

**Spec:** `C:\Users\guo\Desktop\center-master\docs\superpowers\specs\2026-09-26-local-assistants-commercial-release-design.md`

## Global Constraints

- 正式产品名固定为“鲸贝AI小红书助手”，版本固定为 `1.0.0`，ZIP 名固定为 `鲸贝AI-小红书助手-v1.0.0.zip`。
- 最低运行环境为 Windows 10/11、Node.js 20 和 npm；V1 不制作 EXE/MSI、不自动安装扩展、不做自动更新和复杂代码加密。
- 本地服务固定监听 `127.0.0.1:8798`，健康检查为 `GET http://127.0.0.1:8798/api/health`。
- 所有程序路径从脚本或模块自身目录计算；发布内容不得包含 `C:\Users\guo`、`E:\01cloud`、`E:\02nextcloud`。
- 发布包只允许白名单文件进入；不得包含现有 `data`、`node_modules`、`.git`、日志、缓存、Cookie、浏览器 Profile、手机号、验证码、API Key 或 Token。
- 正式包中的 `data` 初始只含 `config.example.json` 与 `.gitkeep`；首次安装生成 `data/config.json`，授权码保持空白。
- 平台默认地址为 `https://ai.gemsbaby.com`；收费能力继续由鲸贝AI+授权码、会员有效期及服务端接口控制。
- 构建扫描命中敏感信息时立即失败，只输出相对文件名和规则名，不打印命中的原文。
- 所有源码更改先通过 `npm test`，最终 ZIP 必须通过隔离目录 `npm ci`、启动和健康检查。

## Review Focus

- 安装路径包含中文、空格或括号时，批处理仍应从自身目录正确运行；Task 3 的临时中文路径安装测试覆盖。
- Node.js 缺失或低于 20、npm 缺失、端口 8798 被占用时，脚本应给出中文提示并以非零状态退出；Task 3 的环境测试覆盖。
- 构建源目录中存在真实 `data/config.json` 和大量历史图片时，发布包仍只能得到空白 `data`；Task 5 的白名单断言覆盖。
- 扫描器遇到密钥、个人信息或开发机绝对路径时，应阻止打包且不泄露原始值；Task 4 的 fixture 测试覆盖。
- 启动后健康接口未在限定时间内可用或进程提前退出时，构建应失败并清理测试进程；Task 5 的隔离烟雾测试覆盖。

---

## File Structure

### 新建文件

- `E:\01cloud\xhs-independent-assistant\lib\runtime-config.mjs`：集中定义应用根目录、数据目录、端口和可选知识库目录，消除开发机绝对路径。
- `E:\01cloud\xhs-independent-assistant\test\runtime-config.test.mjs`：验证默认路径、环境变量覆盖和版本约束。
- `E:\01cloud\xhs-independent-assistant\scripts\release-scan.ps1`：对暂存发布目录执行敏感文件、密钥、个人信息和绝对路径扫描。
- `E:\01cloud\xhs-independent-assistant\scripts\test-release-scan.ps1`：用临时 fixture 验证扫描器通过与拦截行为。
- `E:\01cloud\xhs-independent-assistant\check-environment.bat`：检查 Windows、Node 20、npm、目录写权限和 8798 端口。
- `E:\01cloud\xhs-independent-assistant\install.bat`：调用环境检查、执行 `npm ci --omit=dev`、创建空白数据结构与配置。
- `E:\01cloud\xhs-independent-assistant\使用说明.md`：正式用户安装、授权、加载扩展、使用和排障说明。
- `E:\01cloud\xhs-independent-assistant\更新说明.md`：v1.0.0 发布说明及升级时保留 `data` 的规则。
- `E:\01cloud\xhs-independent-assistant\build-release.ps1`：白名单暂存、扫描、测试、隔离安装/启动、压缩和清单生成。

### 修改文件

- `E:\01cloud\xhs-independent-assistant\package.json`：版本改为 `1.0.0`，加入发布扫描测试命令。
- `E:\01cloud\xhs-independent-assistant\package-lock.json`：同步根包版本为 `1.0.0`。
- `E:\01cloud\xhs-independent-assistant\extension\manifest.json`：扩展版本统一为 `1.0.0`，正式名称统一。
- `E:\01cloud\xhs-independent-assistant\server.mjs`：使用运行时配置模块；删除旧资产库硬编码；知识库不存在时返回空知识而非崩溃。
- `E:\01cloud\xhs-independent-assistant\start.bat`：增加依赖、端口检查、浏览器打开、中文状态和失败保留窗口。
- `E:\01cloud\xhs-independent-assistant\README.md`：删除旧绝对路径，改为开发者说明并链接正式使用说明。
- `E:\01cloud\xhs-independent-assistant\.gitignore`：排除发布产物、日志、临时目录、真实配置，同时保留示例和空目录占位文件。

### 生成但不提交的发布产物

- `E:\01cloud\xhs-independent-assistant\dist\鲸贝AI-小红书助手-v1.0.0.zip`
- `E:\01cloud\xhs-independent-assistant\dist\鲸贝AI-小红书助手-v1.0.0.sha256`
- `E:\01cloud\xhs-independent-assistant\dist\鲸贝AI-小红书助手-v1.0.0-release.json`

---

### Task 1: 建立可发布版本与可迁移运行路径

**Files:**
- Create: `E:\01cloud\xhs-independent-assistant\lib\runtime-config.mjs`
- Create: `E:\01cloud\xhs-independent-assistant\test\runtime-config.test.mjs`
- Modify: `E:\01cloud\xhs-independent-assistant\server.mjs`
- Modify: `E:\01cloud\xhs-independent-assistant\package.json`
- Modify: `E:\01cloud\xhs-independent-assistant\package-lock.json`
- Modify: `E:\01cloud\xhs-independent-assistant\extension\manifest.json`
- Modify: `E:\01cloud\xhs-independent-assistant\.gitignore`

**Interfaces:**
- Produces: `resolveRuntimeConfig({ appRoot, env }): { appRoot, dataRoot, knowledgeRoot, host, port }`。
- Consumes: `XHS_DATA_DIR` 和 `XHS_KNOWLEDGE_DIR` 可选环境变量；未设置时分别使用 `<appRoot>\data` 和空知识库目录。

- [ ] **Step 1: 编写失败测试，锁定相对路径和覆盖规则**

```js
import test from "node:test";
import assert from "node:assert/strict";
import path from "node:path";
import { resolveRuntimeConfig } from "../lib/runtime-config.mjs";

test("defaults all writable data below the application directory", () => {
  const appRoot = path.resolve("C:/Temp/鲸贝AI 小红书助手");
  const config = resolveRuntimeConfig({ appRoot, env: {} });
  assert.equal(config.dataRoot, path.join(appRoot, "data"));
  assert.equal(config.knowledgeRoot, "");
  assert.equal(config.host, "127.0.0.1");
  assert.equal(config.port, 8798);
});

test("accepts explicit portable overrides", () => {
  const config = resolveRuntimeConfig({
    appRoot: "C:/app",
    env: { XHS_DATA_DIR: "D:/xhs-data", XHS_KNOWLEDGE_DIR: "D:/knowledge", PORT: "18888" }
  });
  assert.equal(config.dataRoot, path.resolve("D:/xhs-data"));
  assert.equal(config.knowledgeRoot, path.resolve("D:/knowledge"));
  assert.equal(config.port, 18888);
});
```

- [ ] **Step 2: 运行测试并确认失败**

Run: `node --test test/runtime-config.test.mjs`

Expected: FAIL，错误包含 `ERR_MODULE_NOT_FOUND`。

- [ ] **Step 3: 实现运行时配置并接入服务**

`runtime-config.mjs` 导出唯一配置函数；`server.mjs` 用返回值建立 `DATA_ROOT`、`CONFIG_PATH`、草稿和候选池目录。知识库路径仅在 `XHS_KNOWLEDGE_DIR` 存在时启用，否则项目资产 API 返回内置项目信息和空知识内容，不读取任何开发机目录。

```js
export function resolveRuntimeConfig({ appRoot, env = process.env }) {
  const dataRoot = path.resolve(env.XHS_DATA_DIR || path.join(appRoot, "data"));
  const knowledgeRoot = String(env.XHS_KNOWLEDGE_DIR || "").trim();
  return {
    appRoot,
    dataRoot,
    knowledgeRoot: knowledgeRoot ? path.resolve(knowledgeRoot) : "",
    host: "127.0.0.1",
    port: Number(env.PORT || 8798)
  };
}
```

同步版本：`package.json.version`、`package-lock.json.version`、`package-lock.json.packages[""].version`、`extension/manifest.json.version` 均为 `1.0.0`。

- [ ] **Step 4: 执行版本与绝对路径断言**

Run:

```powershell
npm test
$p = Get-Content package.json -Raw | ConvertFrom-Json
$m = Get-Content extension/manifest.json -Raw | ConvertFrom-Json
if ($p.version -ne '1.0.0' -or $m.version -ne '1.0.0') { throw 'Version mismatch' }
rg -n 'C:\\Users\\guo|E:\\01cloud|E:\\02nextcloud|E:/01cloud|E:/02nextcloud' server.mjs lib extension web README.md
```

Expected: 所有 Node 测试 PASS；版本断言通过；`rg` 无命中并返回 1。

- [ ] **Step 5: 初始化本地 Git 历史并提交可迁移基线**

Run:

```powershell
git init
git add .gitignore package.json package-lock.json server.mjs lib extension web test README.md
git commit -m "refactor: make xhs assistant portable"
```

Expected: 首次提交成功；`git status --short` 不显示 `data` 或 `node_modules`。

---

### Task 2: 正式配置样例、中文使用说明和版本说明

**Files:**
- Create: `E:\01cloud\xhs-independent-assistant\data\config.example.json`
- Create: `E:\01cloud\xhs-independent-assistant\data\.gitkeep`
- Create: `E:\01cloud\xhs-independent-assistant\使用说明.md`
- Create: `E:\01cloud\xhs-independent-assistant\更新说明.md`
- Modify: `E:\01cloud\xhs-independent-assistant\README.md`

**Interfaces:**
- Produces: 安装脚本可复制的 `data/config.example.json`，字段为 `platform_api_key`、`platform_base_url`、`image_model`、`vision_model`。
- Consumes: 服务端 `DEFAULT_CONFIG` 中相同字段名称。

- [ ] **Step 1: 增加配置一致性测试**

在 `test/runtime-config.test.mjs` 中读取样例并断言：授权码为空、平台地址为 `https://ai.gemsbaby.com`、不存在未定义字段和绝对路径。

```js
const example = JSON.parse(await readFile(new URL("../data/config.example.json", import.meta.url), "utf8"));
assert.deepEqual(Object.keys(example).sort(), ["image_model", "platform_api_key", "platform_base_url", "vision_model"]);
assert.equal(example.platform_api_key, "");
assert.equal(example.platform_base_url, "https://ai.gemsbaby.com");
```

- [ ] **Step 2: 运行测试并确认样例缺失**

Run: `node --test test/runtime-config.test.mjs`

Expected: FAIL，错误为找不到 `data/config.example.json`。

- [ ] **Step 3: 创建空白样例与两份正式文档**

`使用说明.md` 必须按实际顺序写明：运行环境检查、安装、启动、获取授权码、打开工作台、Chrome 加载 `extension`、Edge 加载 `extension`、固定扩展、刷新小红书页面、采集/候选池/草稿/AI改写/图片处理/辅助填入、备份 `data`、端口占用和授权失败排障。`更新说明.md` 写明 v1.0.0 日期、功能、系统要求、升级必须备份并保留 `data`、已知限制（手动加载扩展、需 Node 20、无自动更新）。

- [ ] **Step 4: 验证文档和样例无敏感内容**

Run:

```powershell
npm test
rg -n 'E:\\|C:\\Users\\|sk-[A-Za-z0-9_-]{16,}|1[3-9][0-9]{9}' README.md 使用说明.md 更新说明.md data/config.example.json
```

Expected: 测试 PASS；扫描无命中。

- [ ] **Step 5: 提交用户文档与样例配置**

Run:

```powershell
git add README.md 使用说明.md 更新说明.md data/config.example.json data/.gitkeep test/runtime-config.test.mjs
git commit -m "docs: add xhs assistant release guide"
```

---

### Task 3: 环境检查、安装与启动脚本

**Files:**
- Create: `E:\01cloud\xhs-independent-assistant\check-environment.bat`
- Create: `E:\01cloud\xhs-independent-assistant\install.bat`
- Modify: `E:\01cloud\xhs-independent-assistant\start.bat`
- Create: `E:\01cloud\xhs-independent-assistant\scripts\test-launchers.ps1`

**Interfaces:**
- Produces: `check-environment.bat [--non-interactive]`、`install.bat [--non-interactive]`、`start.bat [--no-browser]`。
- Consumes: `data/config.example.json`；端口 8798；`node_modules/sharp` 安装结果。

- [ ] **Step 1: 编写脚本级失败测试**

`scripts/test-launchers.ps1` 在 `%TEMP%\鲸贝AI 小红书助手 (test)` 建空目录，复制脚本和必要清单；验证正常环境返回 0、只读探针能创建后删除、端口被测试监听器占用时环境检查返回非零且输出包含“8798 端口已被占用”。脚本还用临时 PATH 注入假 `node.cmd`，分别模拟 Node 18 和缺少 npm。

- [ ] **Step 2: 运行测试并确认脚本能力缺失**

Run: `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/test-launchers.ps1`

Expected: FAIL，报告缺少 `check-environment.bat` 或预期参数未实现。

- [ ] **Step 3: 实现三个面向用户的批处理脚本**

`check-environment.bat` 使用 `%~dp0`，验证 `ver`、`node --version` 主版本至少 20、`npm --version`、目录写探针和 `Get-NetTCPConnection -LocalPort 8798 -State Listen`。`install.bat` 先调用检查脚本，再执行 `npm ci --omit=dev`，创建 `data\drafts`、`data\candidate_pools`、`data\logs`，仅在 `config.json` 不存在时复制示例。`start.bat` 检查 `node_modules\sharp`、检查端口、用 `start "" http://127.0.0.1:8798` 打开工作台（`--no-browser` 时跳过），随后在当前窗口运行 `node server.mjs` 并保留异常退出信息。

- [ ] **Step 4: 执行脚本测试和真实环境检查**

Run:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/test-launchers.ps1
cmd /c check-environment.bat --non-interactive
```

Expected: 测试 PASS；当前机器环境检查返回 0；临时文件全部清理。

- [ ] **Step 5: 提交安装启动体验**

Run:

```powershell
git add check-environment.bat install.bat start.bat scripts/test-launchers.ps1
git commit -m "feat: add Windows install and launch scripts"
```

---

### Task 4: 白名单发布扫描器

**Files:**
- Create: `E:\01cloud\xhs-independent-assistant\scripts\release-scan.ps1`
- Create: `E:\01cloud\xhs-independent-assistant\scripts\test-release-scan.ps1`
- Modify: `E:\01cloud\xhs-independent-assistant\package.json`

**Interfaces:**
- Produces: `release-scan.ps1 -Root <absolute-stage-path>`，无命中返回 0；任一命中返回 1。
- Consumes: 只读的暂存目录；不读取源项目真实 `data`。

- [ ] **Step 1: 编写四类扫描 fixture**

测试创建临时发布树，分别放入 `.env`、伪造 `sk-` 长密钥、`C:\Users\guo` 路径和伪造手机号；每一类都断言返回非零、输出含相对文件名和规则名，同时断言输出不含完整伪密钥。安全 fixture 含官方 URL 和空白授权字段，应返回 0。

- [ ] **Step 2: 运行扫描器测试并确认失败**

Run: `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/test-release-scan.ps1`

Expected: FAIL，原因是扫描器不存在。

- [ ] **Step 3: 实现扫描规则**

文件名规则阻止：`.env*`、`Cookies`、`Local State`、`Login Data`、`History`、`.git`、`node_modules`、日志和转储。文本规则阻止：开发机路径、`sk-`/Bearer/Token 长凭据、中国手机号、身份证和非文档示例邮箱。扫描范围仅包含文本扩展名，二进制文件只检查文件名；命中只记录 `[规则] 相对路径`。

- [ ] **Step 4: 运行全部扫描测试**

Run:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/test-release-scan.ps1
npm test
```

Expected: fixture 测试和 Node 测试全部 PASS。

- [ ] **Step 5: 提交发布安全门**

Run:

```powershell
git add scripts/release-scan.ps1 scripts/test-release-scan.ps1 package.json
git commit -m "feat: block sensitive data from xhs releases"
```

---

### Task 5: 可复现构建、隔离安装和健康检查

**Files:**
- Create: `E:\01cloud\xhs-independent-assistant\build-release.ps1`
- Modify: `E:\01cloud\xhs-independent-assistant\.gitignore`

**Interfaces:**
- Produces: ZIP、`.sha256` 和 `-release.json` 三个发布文件；ZIP 内含 `integrity.json`。
- Consumes: 固定白名单 `extension`、`lib`、`web`、`scripts/release-scan.ps1`、`server.mjs`、`package*.json`、`README.md`、`使用说明.md`、`更新说明.md`、三个 `.bat` 和空白 `data` 模板。

- [ ] **Step 1: 先写构建后的强制断言**

构建脚本在压缩前必须断言：暂存目录不存在 `data/config.json`、`data/drafts` 历史内容、`node_modules`、`.git`；存在 `data/config.example.json` 与 `data/.gitkeep`；所有允许文件的 SHA-256 被写入 `integrity.json`。

- [ ] **Step 2: 实现白名单暂存和安全门**

脚本读取 `package.json.version` 并拒绝非 `1.0.0`；在系统临时目录创建唯一 stage，不对源项目执行递归删除。复制固定白名单后主动创建空白 `data`，依次运行 `npm test`、`test-launchers.ps1`、`test-release-scan.ps1` 及针对 stage 的 `release-scan.ps1`。任何一步非零立即停止，不生成 ZIP。

- [ ] **Step 3: 实现隔离安装和启动验证**

将 stage 再复制到 `%TEMP%\鲸贝AI 小红书助手 release test`，运行 `install.bat --non-interactive`；后台启动 `cmd /c start.bat --no-browser`，最多等待 30 秒，每秒请求一次 `/api/health`。预期 JSON 为 `{ ok: true, port: 8798 }`；成功或失败都只终止本次启动得到的 PID 树，不影响用户已有进程，并删除隔离测试目录。

- [ ] **Step 4: 生成正式产物和机器可读清单**

`integrity.json` 逐项包含 `{ path, sha256 }`。`-release.json` 包含 `product`、`version`、`built_at`、`source_commit`、`zip_file`、`zip_sha256`、`minimum_node` 和 `health_url`。`.sha256` 使用 `<hash>  <zip filename>` 格式。ZIP 根目录必须只有一个 `鲸贝AI-小红书助手-v1.0.0` 文件夹。

- [ ] **Step 5: 执行完整构建并检查 ZIP 内容**

Run:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\build-release.ps1
Get-FileHash '.\dist\鲸贝AI-小红书助手-v1.0.0.zip' -Algorithm SHA256
tar -tf '.\dist\鲸贝AI-小红书助手-v1.0.0.zip'
```

Expected: 构建成功；哈希与 `.sha256` 一致；ZIP 不含 `config.json`、真实草稿、历史图片、`node_modules`、`.git`、日志或缓存；包含安装、启动、环境检查、使用说明、扩展和 `integrity.json`。

- [ ] **Step 6: 提交构建系统**

Run:

```powershell
git add build-release.ps1 .gitignore
git commit -m "build: add reproducible xhs release package"
```

---

### Task 6: 正式版人工验收与发布记录

**Files:**
- Verify: `E:\01cloud\xhs-independent-assistant\dist\鲸贝AI-小红书助手-v1.0.0.zip`
- Create: `E:\01cloud\xhs-independent-assistant\docs\release-checklist-v1.0.0.md`

**Interfaces:**
- Produces: 一份逐项有结果的人工验收记录。
- Consumes: Task 5 的 ZIP 和发布清单。

- [ ] **Step 1: 在全新目录按用户流程安装**

解压到含中文和空格的目录，依次双击 `check-environment.bat`、`install.bat`、`start.bat`。记录 Node/npm 检查、安装耗时、工作台是否自动打开及健康接口结果。

- [ ] **Step 2: 验证 Chrome 与 Edge 扩展**

分别使用“加载已解压的扩展程序”选择 `extension`；确认能固定到工具栏、能连接 `127.0.0.1:8798`、非小红书页面不注入、刷新小红书页面后可以打开采集入口。

- [ ] **Step 3: 验证授权边界和核心业务**

依次验证：空授权码被拒绝；无效/过期授权显示中文错误；有效授权可以读取会员状态；笔记采集、候选池、草稿、AI 改写/图片处理、辅助填入至少各完成一次。测试账号和授权码只手工输入，不写进验收文档或 Git。

- [ ] **Step 4: 验证数据隔离和升级规则**

确认新安装初始无历史草稿和图片；创建草稿后只写入当前安装的 `data`；复制新版程序文件但保留原 `data` 后草稿仍可读取；日志和界面均不显示完整授权码。

- [ ] **Step 5: 写入验收结论并提交**

`docs/release-checklist-v1.0.0.md` 对每项记录“通过/失败、日期、验证环境、非敏感备注”，不得记录授权码、手机号、Cookie 或个人账号。

Run:

```powershell
git add docs/release-checklist-v1.0.0.md
git commit -m "test: record xhs assistant v1 release acceptance"
git status --short
```

Expected: 最终工作区只允许 `dist/` 被忽略；源码无未提交改动。

---

## Final Verification

- [ ] `npm test` 全部通过。
- [ ] `scripts/test-launchers.ps1` 全部通过。
- [ ] `scripts/test-release-scan.ps1` 全部通过且不会回显完整敏感值。
- [ ] `build-release.ps1` 在单次执行中完成白名单复制、扫描、隔离安装、健康检查和压缩。
- [ ] ZIP 文件名、根目录名、项目版本和扩展版本均为 `1.0.0`。
- [ ] ZIP 内没有真实 `data`、开发机绝对路径、密钥、Cookie、浏览器资料、`node_modules`、`.git`、日志或缓存。
- [ ] SHA-256 文件、发布清单和实际 ZIP 哈希一致。
- [ ] Chrome 与 Edge 手工加载扩展并完成核心功能验收。

## Git Strategy

小红书助手当前不是 Git 仓库。Task 1 在确认 `.gitignore` 已排除 `data/` 与 `node_modules/` 后初始化独立本地仓库；每个任务只提交白名单源码与文档，绝不执行 `git add -A`。正式包验收完成后，以 `v1.0.0` 创建本地注释标签：

```powershell
git tag -a v1.0.0 -m "鲸贝AI小红书助手 v1.0.0"
```

推送远程仓库不属于本计划，只有用户明确指定远程地址后再执行；`dist/` 保留为本机交付产物但不提交 Git。
