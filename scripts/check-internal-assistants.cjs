const {chromium} = require('C:/Users/guo/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const os = require('node:os');
const {spawn} = require('node:child_process');

(async () => {
  const browser = await chromium.launch({headless:true});
  const output = path.resolve(__dirname,'../storage/app/internal-assistant-verification');
  await fs.mkdir(output,{recursive:true});
  const errors=[];
  try {
    const page = await browser.newPage();
    page.on('pageerror',e=>errors.push(e.message));
    await page.route('**/user/info',r=>r.fulfill({json:{status:'success',data:{user_id:9001,nick_name:'UI Test',wallet:{balance:100,workflow_points:0}}}}));
    await page.route('**/user/internal-assistants',r=>r.fulfill({json:{can_download:true,packages:{xhs:{name:'小红书助手内部版',available:true,url:'/user/internal-assistants/xhs/download'},goofish:{name:'闲鱼助手内部版',available:true,url:'/user/internal-assistants/goofish/download'}}}}));
    await page.route('**/user/*/subscription',r=>r.fulfill({json:{status:'success',data:{active:false,price:15,duration_days:30}}}));
    await page.route('**/user/goofish-assistant/devices',r=>r.fulfill({json:{status:'success',data:[]}}));
    await page.route('**/user/api-keys',r=>r.fulfill({json:{status:'success',data:{limit:{balance:100}}}}));
    for(const [name,route] of [['xhs','materials/xiaohongshu-benchmarks'],['goofish','marketing/goofish-assistant']]) {
      for(const width of [1440,1024,390]) {
        await page.setViewportSize({width,height:960});
        await page.goto('http://127.0.0.1:8000/user#/'+route);
        const button=page.getByRole('link',{name:'下载内部版 ZIP'});
        await button.waitFor();
        await button.scrollIntoViewIfNeeded();
        const bounds=await button.boundingBox();
        assert.ok(bounds.x>=0 && bounds.x+bounds.width<=width+1, `${name} button escapes ${width}`);
        await page.screenshot({path:path.join(output,`${name}-menu-${width}.png`)});
      }
    }
    await page.close();
    for(const [name,port] of [['xhs',18898],['goofish',18897]]) {
      const temporary=await fs.mkdtemp(path.join(os.tmpdir(),'jingbei-ui-'));
      const child=spawn(process.execPath,['server.mjs'],{cwd:`E:/01cloud/${name}-internal-assistant`,env:{...process.env,PORT:String(port),INTERNAL_DATA_ROOT:temporary,GIA_CONFIG_PATH:path.join(temporary,'config.json')}});
      child.stdout.resume(); child.stderr.resume();
      const local=await browser.newPage();
      local.on('pageerror',e=>errors.push(e.message));
      try {
        for(let i=0;i<60;i++) {try {if((await fetch(`http://127.0.0.1:${port}/api/health`)).ok) break;}catch{} await new Promise(r=>setTimeout(r,100));}
        await local.goto(`http://127.0.0.1:${port}`);
        await local.getByRole('button',{name:name==='xhs'?'设置':'AI 接入设置',exact:true}).click();
        await local.locator('dialog[open]').waitFor();
        for(const width of [1440,1024,390]) {
          await local.setViewportSize({width,height:960});
          const bounds=await local.locator('dialog[open]').boundingBox();
          assert.ok(bounds.x>=0 && bounds.x+bounds.width<=width+1,`${name} settings escapes ${width}`);
          await local.screenshot({path:path.join(output,`${name}-settings-${width}.png`)});
        }
      } finally {
        await local.close();
        const exited=new Promise(resolve=>child.once('exit',resolve)); child.kill(); await exited;
        await fs.rm(temporary,{recursive:true,force:true});
      }
    }
    assert.deepEqual(errors,[]);
    console.log('PASS: two menus and two local settings at 1440/1024/390; no page errors. Website administrator state mocked for UI only.');
  } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1;});
