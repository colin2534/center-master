const { chromium } = require('C:/Users/guo/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
(async () => {
  const browser = await chromium.launch({headless:true});
  const output = path.join(process.cwd(),'storage/app/ui-unified-ai');
  await fs.mkdir(output,{recursive:true});
  const categories = Object.entries({chat:'文本 / Chat / 推理',vision:'图片理解与分析',image:'图片生成与编辑',asr:'语音识别 ASR',audio:'语音合成 TTS',video_local:'本地视频生成',video_cloud:'云端视频生成'}).map(([value,label])=>({value,label}));
  const groups = Object.fromEntries(categories.map(({value},i)=>[value,[{id:i+1,category:value,name:'默认服务商',provider:'apifan',base_url:'https://provider.example/v1',api_key:null,has_api_key:true,model:'exact-model-ID',model_label:'测试模型',enabled:true,is_default:true}]]));
  try {
    const page=await browser.newPage(); const errors=[];
    page.on('pageerror',e=>errors.push(e.message));
    await page.route('**/api/admin/info',r=>r.fulfill({json:{status:'success',data:{user_id:9001,name:'UI Test',phone:'',avatar:null}}}));
    await page.route('**/api/admin/api-integrations',r=>r.fulfill({json:{status:'success',data:{categories,groups}}}));
    for(const width of [1440,1024,390]) {
      await page.setViewportSize({width,height:1000});
      await page.goto('http://127.0.0.1:8000/admin#/api-integrations');
      await page.getByRole('heading',{name:'AI 接入管理'}).waitFor();
      await page.locator('.provider').last().waitFor({state:'attached'});
      assert.equal(await page.locator('.category').count(),7);
      assert.equal(await page.locator('input[type=password]').count(),7);
      const overflow=await page.locator('.ai-settings').evaluate(el=>el.scrollWidth>el.clientWidth+1);
      assert.equal(overflow,false,`content overflow at ${width}`);
      for(const el of await page.locator('.fields input, .fields select, .provider footer button').all()) {
        const b=await el.boundingBox(); assert.ok(b.x>=0 && b.x+b.width<=width+1,`control outside ${width}`);
      }
      await page.screenshot({path:path.join(output,`admin-${width}.png`),fullPage:true});
    }
    assert.deepEqual(errors,[]);
    console.log('PASS: seven categories, password fields, controls at 1440/1024/390; no runtime errors (mocked admin data).');
  } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
