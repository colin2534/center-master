<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="鲸贝AI+，面向个人与团队的内容创作和新媒体运营工作台。连接选题、素材、图文视频创作与营销运营，探索小红书、小绿书和求职助手。">
    <meta name="theme-color" content="#087f8c">
    <title>鲸贝AI+ · 内容创作与新媒体运营</title>
    <link rel="icon" href="/favicon.ico">
    <style>
        :root{--canvas:#f3f8f9;--surface:#fbfdfd;--muted:#eaf2f3;--ink:#102a31;--secondary:#60767b;--border:rgba(16,71,82,.12);--accent:#087f8c;--soft:#d9f0f2}
        *{box-sizing:border-box}html{scroll-behavior:smooth;scroll-padding-top:90px}body{margin:0;background:var(--canvas);color:var(--ink);font-family:Inter,"PingFang SC","Microsoft YaHei",sans-serif;line-height:1.7}a{color:inherit;text-decoration:none}button,a{-webkit-tap-highlight-color:transparent}a:focus-visible{outline:3px solid var(--accent);outline-offset:4px}svg{width:22px;height:22px;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round;flex-shrink:0}.wrap{max-width:1180px;margin:auto;padding:0 28px}
        header{background:var(--surface);border-bottom:1px solid var(--border)}.nav{min-height:78px;display:flex;align-items:center;justify-content:space-between;gap:24px}.brand{font-size:21px;font-weight:800;letter-spacing:-.5px;white-space:nowrap}.brand span{color:var(--accent)}.links{display:flex;align-items:center;gap:28px;font-size:14px}.links>a:not(.button){color:var(--secondary)}.links>a:hover{color:var(--accent)}.button{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:11px 20px;border-radius:6px;background:var(--accent);color:#fff;font-size:14px;font-weight:650;border:1px solid var(--accent);min-height:44px}.button:hover{background:#066c77;color:#fff!important}.button.secondary{background:transparent;color:var(--ink);border-color:var(--border)}.button.secondary:hover{background:var(--muted)}
        .hero{display:grid;grid-template-columns:1.05fr 1fr;gap:58px;align-items:center;padding-top:72px;padding-bottom:66px}.eyebrow{color:var(--accent);font-size:13px;font-weight:700;letter-spacing:1px}.hero h1{font-size:44px;line-height:1.25;letter-spacing:-1.5px;margin:18px 0 22px}.hero h1 span{color:var(--accent)}.lead{color:var(--secondary);font-size:16px;max-width:520px}.actions{display:flex;flex-wrap:wrap;gap:12px;margin:28px 0 14px}.hint{font-size:12px;color:var(--secondary)}
        .preview{background:var(--surface);border:1px solid var(--border);border-radius:8px;box-shadow:0 14px 36px rgba(16,71,82,.06);overflow:hidden}.preview-top{padding:15px 20px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;font-size:13px;font-weight:700}.tag{color:var(--secondary);font-size:11px;font-weight:400}.preview-body{display:grid;grid-template-columns:100px 1fr;min-height:270px}.preview-side{background:var(--muted);padding:20px 12px;font-size:11px;color:var(--secondary);display:flex;flex-direction:column;gap:16px}.preview-side strong{color:var(--accent)}.preview-main{padding:20px}.preview-main h3{margin:0 0 6px;font-size:17px}.preview-main>p{font-size:12px;color:var(--secondary);margin:0 0 20px}.preview-row{padding:11px 0;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;gap:10px;font-size:12px}.preview-row:last-child{border:0}.preview-row small{color:var(--accent);white-space:nowrap}.preview-footer{padding:12px 20px;background:var(--soft);color:var(--accent);font-size:12px}
        section{padding:58px 0;scroll-margin-top:24px}.section-heading{display:flex;align-items:end;justify-content:space-between;gap:28px;margin-bottom:28px}.section-heading h2{font-size:28px;line-height:1.4;margin:8px 0}.section-heading p{color:var(--secondary);font-size:14px;margin:0;max-width:480px}.feature-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:18px}.feature{background:var(--surface);border:1px solid var(--border);border-radius:8px;padding:25px}.icon{color:var(--accent);margin-bottom:14px}.feature h3{font-size:18px;margin:0 0 10px}.feature p{font-size:14px;color:var(--secondary);margin:0}.feature ul{padding-left:18px;font-size:13px;color:var(--secondary);margin:16px 0 0}.band{background:var(--surface);border-top:1px solid var(--border);border-bottom:1px solid var(--border)}.steps{display:grid;grid-template-columns:repeat(4,1fr);gap:28px}.step-number{font-size:13px;color:var(--accent);font-weight:700}.step h3{font-size:17px;margin:8px 0}.step p{font-size:13px;color:var(--secondary);margin:0}.plugin{display:flex;flex-direction:column}.plugin .label{font-size:12px;color:var(--accent);margin-bottom:12px}.plugin .plugin-action{margin-top:auto;padding-top:22px;font-size:13px;color:var(--accent);font-weight:700;display:inline-flex;align-items:center;gap:8px}.plugin-action:hover{text-decoration:underline}.plugin-action svg{width:16px;height:16px}.note{margin-top:18px;font-size:12px;color:var(--secondary)}.cta{display:flex;align-items:center;justify-content:space-between;gap:24px;padding:32px;border:1px solid var(--border);background:var(--soft);border-radius:8px}.cta h2{font-size:24px;margin:0 0 8px}.cta p{font-size:14px;color:var(--secondary);margin:0}.cta .button{flex-shrink:0}footer{padding:28px 0;border-top:1px solid var(--border);font-size:12px;color:var(--secondary)}.footer-inner{display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap}
        @media(max-width:1100px){.hero{gap:32px}.hero h1{font-size:38px}.links{gap:18px}.feature{padding:21px}.steps{gap:20px}}
        @media(max-width:760px){.wrap{padding:0 20px}.nav{min-height:70px;gap:12px;flex-wrap:wrap;padding-top:14px;padding-bottom:14px}.brand{font-size:19px}.links{gap:14px}.links .desktop-link{display:none}.links .button{padding:8px 12px;font-size:12px}.hero{grid-template-columns:1fr;padding-top:40px;padding-bottom:32px;gap:30px}.hero h1{font-size:34px;letter-spacing:-1px}.lead{font-size:14px}.actions .button{padding:10px 16px}.preview-body{grid-template-columns:85px 1fr}.preview-main{padding:16px}.section-heading{display:block}.section-heading h2{font-size:25px}.section-heading p{margin-top:12px}.feature-grid{grid-template-columns:1fr}.steps{grid-template-columns:1fr 1fr;gap:24px 18px}section{padding:38px 0}.cta{display:block;padding:24px}.cta h2{font-size:22px}.cta .button{margin-top:20px;width:100%}.footer-inner{flex-direction:column;gap:8px}}
        @media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}}
    </style>
</head>
<body>
<header>
    <nav class="wrap nav" aria-label="主导航">
        <a class="brand" href="/" aria-label="鲸贝AI+首页">鲸贝<span>AI+</span></a>
        <div class="links">
            <a class="desktop-link" href="#features">创作与运营</a>
            <a href="#plugins">插件助手</a>
            <a class="button" href="/user">{{ auth('web')->check() ? '进入控制台' : '登录 / 开始使用' }}</a>
        </div>
    </nav>
</header>
<main>
    <div class="wrap hero">
        <div>
            <div class="eyebrow">为个人创作者与运营团队而建</div>
            <h1>把想法变成内容，<br><span>让内容连接增长。</span></h1>
            <p class="lead">从选题和素材，到图文、视频创作，再到多平台运营。鲸贝AI+把日常创作所需的工具与资产放在同一个工作台，让你的每次积累都能继续使用。</p>
            <div class="actions">
                <a class="button" href="/user">进入创作工作台 <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></a>
                <a class="button secondary" href="#plugins">了解插件助手</a>
            </div>
            <p class="hint">公开了解产品 · 登录后使用具体功能</p>
        </div>
        <div class="preview" aria-label="工作台流程示意">
            <div class="preview-top"><span>鲸贝AI+ / 内容工作台</span><span class="tag">流程示意</span></div>
            <div class="preview-body">
                <div class="preview-side"><span>选题与热点</span><span>素材与文案</span><strong>内容创作</strong><span>资产知识库</span><span>营销运营</span></div>
                <div class="preview-main">
                    <h3>从一个选题开始</h3><p>把零散灵感整理成可执行的创作任务</p>
                    <div class="preview-row"><span>01 / 整理参考素材</span><small>建立内容来源</small></div>
                    <div class="preview-row"><span>02 / 编写文案与脚本</span><small>明确表达</small></div>
                    <div class="preview-row"><span>03 / 生成图片与视频</span><small>完成创作</small></div>
                    <div class="preview-row"><span>04 / 准备多平台内容</span><small>进入运营</small></div>
                </div>
            </div>
            <div class="preview-footer">素材、产品知识与角色资产，持续沉淀与复用。</div>
        </div>
    </div>
    <section id="features" class="wrap">
        <div class="section-heading"><div><div class="eyebrow">创作与运营</div><h2>工具连接起来，工作才走得下去。</h2></div><p>围绕实际内容任务组织功能，减少在素材、文案和生成工具之间来回切换。</p></div>
        <div class="feature-grid">
            <article class="feature"><div class="icon"><svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3M8 11h6m-3-3v6"/></svg></div><h3>找到值得表达的内容</h3><p>发现选题，整理参考内容，把零散素材变成可检索、可复用的创作积累。</p><ul><li>热点发现与选题雷达</li><li>视频文案提取与素材库</li><li>文案沉淀与改写</li></ul></article>
            <article class="feature"><div class="icon"><svg aria-hidden="true" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg></div><h3>把脚本做成图文与视频</h3><p>在创作画布和分步工作台中组织资产、提示词与生成结果，逐步完成作品。</p><ul><li>图片、视频与音频创作</li><li>创作画布与视频工作台</li><li>角色、场景和道具资产管理</li></ul></article>
            <article class="feature"><div class="icon"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M3 3v18h18M7 14l4-4 4 3 6-7m-5 0h5v5"/></svg></div><h3>为持续运营准备内容</h3><p>结合产品知识和平台表达方式，准备公域、半公域与私域的内容，让创作服务业务。</p><ul><li>商品与资产知识库</li><li>多平台文案工作流</li><li>插件助手与运营工具</li></ul></article>
        </div>
    </section>
    <section class="band"><div class="wrap"><div class="section-heading"><div><div class="eyebrow">工作方式</div><h2>从素材到发布，循序推进。</h2></div></div><div class="steps">
        <article class="step"><span class="step-number">01 / 准备</span><h3>收集素材与产品知识</h3><p>整理你的选题、参考内容和业务信息。</p></article>
        <article class="step"><span class="step-number">02 / 创作</span><h3>形成文案与脚本</h3><p>明确受众、表达重点与内容结构。</p></article>
        <article class="step"><span class="step-number">03 / 制作</span><h3>完成图文与视频</h3><p>结合参考资产生成内容，人工检查并调整。</p></article>
        <article class="step"><span class="step-number">04 / 运营</span><h3>发布、反馈与复用</h3><p>按平台准备内容，用实际反馈改进下一次创作。</p></article>
    </div></div></section>
    <section id="plugins" class="wrap">
        <div class="section-heading"><div><div class="eyebrow">插件助手</div><h2>把 AI 带到你的日常工作中。</h2></div><p>围绕平台内容与求职场景，提供更贴近具体任务的助手。</p></div>
        <div class="feature-grid">
            <article class="feature plugin"><span class="label">内容采集与二创</span><h3>小红书助手</h3><p>整理参考笔记与素材，为选题和二次创作提供输入，减少重复整理工作。</p><a class="plugin-action" href="/user#/materials/xiaohongshu-benchmarks">登录查看使用与授权 <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></a></article>
            <article class="feature plugin"><span class="label">图文内容创作</span><h3>小绿书助手</h3><p>围绕主题与专业知识准备图文内容，帮助日常分享形成更清晰的表达。</p><a class="plugin-action" href="/user#/ai/workflow?type=half_public_xiaohongshu">进入图文创作 <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></a></article>
            <article class="feature plugin"><span class="label">求职工作辅助</span><h3>求职助手</h3><p>围绕岗位信息整理与求职准备，辅助处理重复的信息工作，让你更专注于适合自己的机会。</p><a class="plugin-action" href="/user">登录了解求职助手 <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></a></article>
        </div>
        <p class="note">插件安装、授权与开放功能，以各产品实际说明为准。小绿书当前入口为图文创作工作流；求职插件可登录后联系管理员了解。</p>
    </section>
    <section class="wrap"><div class="cta"><div><h2>下一次创作，从这里开始。</h2><p>带上你的选题、脚本或产品信息，进入鲸贝AI+工作台。</p></div><a class="button" href="/user">{{ auth('web')->check() ? '进入控制台' : '登录并开始使用' }}</a></div></section>
</main>
<footer><div class="wrap footer-inner"><span>© {{ date('Y') }} 鲸贝AI+ · 内容创作与新媒体运营</span><div><a href="#plugins">插件助手</a> · <a href="/user">控制台</a></div></div></footer>
</body>
</html>
