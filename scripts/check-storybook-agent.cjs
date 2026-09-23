const {chromium}=require('C:/Users/guo/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({headless:true});const page=await browser.newPage({viewport:{width:1440,height:960}});
 let saved={revision:0,draft:null},canvas={id:99001,title:'绘本测试',revision:1,graph:{nodes:[],edges:[],viewport:{x:0,y:0,zoom:1}}},paid=0,plans=0;const errors=[];
 page.on('pageerror',e=>errors.push(e.message));page.on('dialog',d=>d.accept());
 const reply=(r,data)=>r.fulfill({json:{code:200,data}});
 await page.route('**/user/info',r=>r.fulfill({json:{status:'success',data:{user_id:99001,nick_name:'测试',wallet:{balance:0,workflow_points:0}}}}));
 await page.route('**/user/storybook-agent/draft',r=>{if(r.request().method()==='PUT'){const b=r.request().postDataJSON();assert.equal(b.revision,saved.revision);saved={revision:saved.revision+1,draft:b.draft};}return reply(r,saved);});
 await page.route('**/user/storybook-agent/plan',r=>{
  const b=r.request().postDataJSON();plans++;
  if(b.stage==='assets')return reply(r,{style:'柔和水彩',assets:[{id:'a1',name:'小兔',kind:'character',visual:'白色小兔',prompt:'小兔四视图'},{id:'a2',name:'花园',kind:'scene',visual:'明亮花园',prompt:'花园场景'}]});
  if(b.stage==='shots')return reply(r,{shots:[{id:'s1',narration:'The rabbit sees a flower.',duration:5,duration_source:'estimated',refs:['a1','a2'],start_state:'兔子站在花前',action:'低头看花',end_state:'轻轻点头',h3_prompt:''}]});
  assert.equal(b.confirmed.shots,true);return reply(r,{shots:[{id:'s1',timeline:[{start:0,end:5,action:'低头后轻轻点头',camera:'缓慢小幅推近'}]}]});
 });
 await page.route('**/user/creative-canvases**',r=>{const m=r.request().method();if(m==='PUT'){canvas={...canvas,...r.request().postDataJSON(),revision:canvas.revision+1};return reply(r,canvas);}if(m==='POST')return reply(r,canvas);return reply(r,{items:[]});});
 for(const path of ['image-studio/generate','animated-storybook-video/shot-video','animated-storybook-video/shot-audio'])await page.route('**/user/'+path,r=>{paid++;return r.abort();});
 await page.goto('http://127.0.0.1:8000/user#/ai/agents',{waitUntil:'domcontentloaded'});
 await page.getByLabel('原始脚本').fill('The rabbit sees a flower. It smiles.');
 await page.getByRole('button',{name:'规划风格与资产'}).click();
 await page.getByRole('button',{name:'确认资产并继续'}).click();
 await page.getByRole('button',{name:'生成旁白分镜',exact:true}).click();
 await page.getByRole('button',{name:'确认旁白与时长'}).click();
 await page.getByRole('button',{name:'生成H3动作时间线与提示词'}).click();
 await page.waitForFunction(()=>document.querySelector('textarea')?.value.includes('subject_definitions:'));
 const prompt=await page.getByLabel('可编辑的完整提示词').inputValue();
 assert.ok(prompt.includes('<Picture 2>'));assert.ok(prompt.includes('5秒'));assert.ok(!prompt.includes('<Audio'));
 await page.getByRole('button',{name:'将资产与提示词加入画布',exact:true}).click();
 await page.getByRole('button',{name:'打开结果画布'}).waitFor();
 assert.equal(canvas.graph.nodes.length,5);assert.equal(canvas.graph.edges.length,2);assert.equal(canvas.graph.nodes.some(n=>n.data.kind==='videoGen'),false);
 for(const width of [1440,1024,390]){await page.setViewportSize({width,height:960});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth),true);await page.screenshot({path:`storage/logs/agent-${width}.png`,fullPage:true});}
 await page.reload();await page.getByRole('button',{name:'4 H3多参考提示词'}).click();assert.equal(await page.getByLabel('可编辑的完整提示词').inputValue(),prompt);
 await page.getByRole('button',{name:'2 资产确认'}).click();await page.getByLabel('资产名称').first().fill('小白兔');await page.getByRole('button',{name:'4 H3多参考提示词'}).click();assert.equal(await page.getByRole('button',{name:'生成H3动作时间线与提示词'}).isDisabled(),true);
 assert.equal(paid,0);assert.equal(plans,3);assert.deepEqual(errors,[]);console.log('UI passed: stages, references, save/resume, canvas import, invalidation, 1440/1024/390; paid image/video/audio calls=0');await browser.close();
})().catch(e=>{console.error(e);process.exit(1);});
