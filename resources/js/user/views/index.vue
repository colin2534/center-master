<script setup lang="ts">
import {computed,onMounted,onBeforeUnmount,ref} from 'vue'
import {useRouter} from 'vue-router'
import axios from 'axios'
import {Account} from '@/user/account'
import {PanelLeft,Search,Settings,Wallet,ChartNoAxesCombined,ArrowUpRight,ArrowRight,Sparkles,PanelsTopLeft,Image as Photo,Radar,Mic,ChevronRight,Video,History,SlidersHorizontal,X} from 'lucide-vue-next'
const router=useRouter()
const account=computed(()=>Account.info)
const uid=account.value.user_id
const internal=window.__INTERNAL_BRAND__===true
const options=[
 ['创作画布','自由编排图文与视频','/ai/canvas',PanelsTopLeft,'#6556bb'],
 ['图片视频生成','从描述或参考图生成','/ai/image',Photo,'#d43278'],
 ['选题雷达','发现热门内容与选题','/materials/topic-radar',Radar,'#357ec3'],
 ['数字人口播','让数字人讲述文案','/tools/digital-human/talking-head',Mic,'#138b81'],
 ['产品资产','管理产品资料','/assets/product',PanelsTopLeft,'#6556bb'],
 ['朋友圈','创作私域文案','/ai/workflow?type=private_domain_moments',Sparkles,'#d43278'],
 ['小红书','创作种草图文','/ai/workflow?type=xiaohongshu_bomb',Photo,'#357ec3'],
 ['公众号','创作长文','/ai/workflow?type=half_public_wechat',Sparkles,'#138b81']
] as const
const search=ref(''),input=ref<HTMLInputElement>(),tab=ref('全部'),busy=ref(true),error=ref(false),days=ref<number[]>([])
const editing=ref(false),pins=ref<number[]>([0,1,2,3]),draft=ref<number[]>([]),key='jb.pins.'+uid
try{const arr=JSON.parse(localStorage.getItem(key)||'null');if(Array.isArray(arr)&&arr.length===4&&arr.every(i=>Number.isInteger(i)&&options[i]))pins.value=arr}catch{}
const needle=computed(()=>search.value.trim().toLowerCase())
const tools=computed(()=>needle.value?options.filter(t=>(t[0]+t[1]).toLowerCase().includes(needle.value)):pins.value.map(i=>options[i]))
const note=ref('')
function commit(){pins.value=[...draft.value];editing.value=false;try{localStorage.setItem(key,JSON.stringify(pins.value))}catch{note.value='偏好仅在本次访问生效'}}
async function copy(){try{await navigator.clipboard.writeText(account.value.share_link!);note.value='邀请链接已复制'}catch{note.value='复制失败，请检查浏览器权限'}}
type Item={url:string,type:'image'|'video',createdAt:string,prompt:string,model:string}
const items=ref<Item[]>([]),selected=ref<Item>(),dialog=ref<HTMLDialogElement>()
const shown=computed(()=>items.value.filter(t=>(tab.value==='全部'||tab.value===(t.type==='video'?'视频':'图片'))&&[t.prompt,t.model].join(' ').toLowerCase().includes(needle.value)).slice(0,4))
const points=computed(()=>days.value.map((d,i)=>[i*22+4,46-d*40/Math.max(1,...days.value)].join(',')).join(' '))
async function load(){
 busy.value=true;error.value=false
 let videos:Item[]=[]
 try{videos=JSON.parse(localStorage.getItem('jingbei_image_video_studio_recent_v2_'+uid)||'[]').filter((t:Item)=>t.type==='video'&&Date.parse(t.createdAt)>Date.now()-604800000)}catch{videos=[]}
 try{const {data}=await axios.get('/user/studio-media/recent')
 if(!Array.isArray(data.days))throw Error()
 days.value=data.days;items.value=[...data.items,...videos].sort((a,b)=>Date.parse(b.createdAt)-Date.parse(a.createdAt))
 }catch{error.value=true;items.value=videos}finally{busy.value=false}
}
function hotkey(e:KeyboardEvent){if((e.ctrlKey||e.metaKey)&&e.key==='k'){e.preventDefault();input.value?.focus()}}
onMounted(()=>{load();window.addEventListener('keydown',hotkey)})
onBeforeUnmount(()=>window.removeEventListener('keydown',hotkey))
</script>
<template>
<div class="light">
<header><PanelLeft/><b>工作台</b><label><Search/><input ref="input" type="search" v-model="search" aria-label="搜索工具或作品" placeholder="搜索工具或作品"><kbd>Ctrl K</kbd></label><button title="运行记录" @click="router.push('/ai/records')"><History/></button><button title="设置" @click="router.push('/settings')"><Settings/></button></header>
<article><section class="hero"><svg class="wave" viewBox="0 0 600 240" preserveAspectRatio="none"><defs><linearGradient id="g"><stop stop-color="#ff76ab" stop-opacity="0"/><stop offset=".4" stop-color="#ef478b"/><stop offset=".82" stop-color="#7560d5"/><stop offset="1" stop-color="#a193ff"/></linearGradient></defs><path v-for="i in 78" :key="i" :d="`M0 ${190+50*(i-1)/77} C160 ${265-180*(i-1)/77} 206 ${10+340*(i-1)/77} 352 ${126+61*(i-1)/77} S495 ${-50+285*(i-1)/77} 640 ${87-60*(i-1)/77}`" fill="none" stroke="url(#g)" stroke-width=".95" opacity=".58"/></svg><div><h1>欢迎回来，开始今天的创作</h1><p>从一个想法出发，创作文案、图片和视频。</p><button class="primary" @click="router.push('/ai/workflow')"><Sparkles/> 开始创作 <ArrowRight/></button></div></section>
<section><div><div class="metric"><Wallet/>账户余额</div><strong>¥ {{ Number(account.wallet?.balance||0).toLocaleString('zh-CN',{minimumFractionDigits:2}) }}</strong></div><button v-if="!internal" class="push minor" @click="router.push('/ai/workflow/recharge')">充值 <ArrowUpRight/></button></section>
<section><div><div class="metric"><ChartNoAxesCombined/>近 7 天成功生图</div><strong>{{ days.length?days.reduce((a,b)=>a+b,0):'—' }} <span>次</span></strong></div><svg class="chart" v-if="days.length" viewBox="0 0 140 52"><defs><linearGradient id="area" x2="0" y2="1"><stop stop-color="#c0b5ff"/><stop offset="1" stop-color="#fff"/></linearGradient></defs><polygon :points="'4,52 '+points+' 136,52'" fill="url(#area)"/><polyline :points="points" fill="none" stroke="#6556bb" stroke-width="2"/></svg></section></article>
<div class="row"><h2>常用工具</h2><button class="push" @click="draft=[...pins];editing=!editing"><SlidersHorizontal/>{{editing?'取消':'自定义'}}</button></div>
<div class="prefs" v-if="editing"><label v-for="(o,i) in options" :key="i"><input type="checkbox" v-model="draft" :value="i" :disabled="draft.length>=4&&!draft.includes(i)">{{o[0]}}</label><button :disabled="draft.length!==4" @click="commit">保存 ({{draft.length}}/4)</button></div>
<div class="tools"><button v-for="t in tools" :key="t[2]" :style="{'--c':t[4]}" @click="router.push(t[2])"><i><component :is="t[3]"/></i><div><b>{{t[0]}}</b><span>{{t[1]}}</span></div><ArrowUpRight/></button><p v-if="!tools.length">未找到匹配工具</p></div>
<hr><div class="row"><h2>最近生成</h2><button v-for="t in ['全部','图片','视频']" :key="t" class="tab" :class="{active:tab===t}" @click="tab=t">{{t}}</button><button class="push" @click="router.push('/ai/image')">查看全部<ChevronRight/></button></div>
<div class="row" v-if="error">图片记录加载失败<button @click="load">重新加载</button></div>
<div class="works"><button v-for="t in shown" :key="t.url" @click="selected=t;dialog?.showModal()"><img v-if="t.type==='image'" :src="t.url" alt=""><video v-else :src="t.url" muted playsinline preload="metadata"/><em><component :is="t.type==='image'?Photo:Video"/>{{t.type==='image'?'图片':'本机视频'}}</em><b :title="t.prompt||t.model">{{t.prompt||t.model}}</b><span>{{new Date(t.createdAt).toLocaleString('zh-CN')}}</span></button></div>
<div v-if="!shown.length" class="empty">{{busy?'正在加载…':needle?'没有匹配作品':tab==='视频'?'此设备近 7 天暂无视频':error?'暂时无法显示作品':'近 7 天暂无作品'}}<button v-if="!busy" @click="router.push('/ai/image')">前往图片视频生成 <ArrowRight/></button></div>
<div class="row extra"><button @click="router.push('/ai/records')"><History/>工作流运行记录</button><button class="push" v-if="!internal&&account.share_link" @click="copy">复制邀请链接 · 累计奖励 ¥{{account.referral_reward_total||0}}</button><span role="status">{{note}}</span></div>
<dialog ref="dialog" @close="selected=undefined" @click.self="dialog?.close()"><button class="push" aria-label="关闭" @click="dialog?.close()"><X/></button><template v-if="selected"><img v-if="selected.type==='image'" :src="selected.url" alt="作品预览"><video v-else :src="selected.url" controls/><p>{{selected.prompt}}</p></template></dialog>
</div></template>

<style scoped>
*{box-sizing:border-box}.light{margin:0;background:#f7f7fa;color:#29273e;font:14px Inter,"Microsoft YaHei",sans-serif;--p:#d43278;--s:#6556bb;--l:1px solid #e5e4ec}button,input{font:inherit;color:inherit;border:none;background:none;padding:0}button,header,footer,.row,section,article,i,em,label{display:flex;align-items:center;gap:10px}button{cursor:pointer;border-radius:6px;transition:.16s}button:hover{color:var(--p);background:#fff4f8}:deep(svg){width:18px;height:18px;flex:none}i{justify-content:center;background:#eeeafa;color:var(--s);border-radius:50%;width:36px;height:36px;font-style:normal;font-weight:bold}.light{margin-left:0}header{height:62px;padding:0 3.4%;background:white;border-bottom:var(--l)}.push,label{margin-left:auto}label{padding:6px 9px;border:var(--l);border-radius:6px;color:#888599;background:#fafafc;margin-right:12px}input{width:170px;outline:none}kbd{font:12px Arial;border:var(--l);padding:2px 5px;border-radius:4px;background:white}header button{padding:7px}article{display:grid;margin:28px auto;width:93.2%;max-width:1380px;gap:16px;grid-template-columns:1.94fr 1fr}section,.tools button,.works button{background:white;border:var(--l);border-radius:8px;box-shadow:0 2px 4px #29273e04}section{position:relative;padding:20px 23px;overflow:hidden;height:105px}.hero{grid-row:span 2;height:226px;background:linear-gradient(112deg,#fff 10%,#fff5f9 56%,#efedff);padding:0 32px}.wave{position:absolute;bottom:0;right:0;width:78%;height:100%;pointer-events:none}.hero div{position:relative}h1{font-size:25px;margin:0 0 10px}p,span,.row button{color:#777387}p{margin:0 0 26px}.primary{background:var(--p);color:white;padding:11px 19px;gap:16px;box-shadow:0 3px 8px #d4327826}.primary:hover{background:#b72c67;color:white}span{display:block;margin-top:6px;font-size:13px}.metric{display:flex;align-items:center;gap:8px;color:#68647a;font-size:13px}.metric :deep(svg){color:var(--s)}section strong{padding:7px 0 0;font:600 24px Arial}.minor{border:var(--l);padding:7px 13px;font-size:13px;color:var(--s)}.chart{width:40%;height:52px;margin-left:auto}.row,.tools,.works{width:93.2%;margin:auto;max-width:1380px}.row{margin:28px auto 15px}h2{margin:0;font-size:18px}.row button{font-size:13px;gap:5px}.row :deep(svg){width:15px}.tools,.works{display:grid;grid-template-columns:repeat(4,1fr);gap:15px}.tools button{padding:22px 17px;text-align:left;gap:13px}.tools i{width:44px;height:44px;border-radius:8px;color:var(--c);background:color-mix(in srgb,var(--c) 10%,white)}i :deep(svg){width:23px;height:23px}.tools button>:deep(svg){margin-left:auto;align-self:start;color:#aaa7ba;width:16px}.works button{display:block;overflow:hidden;text-align:left;position:relative;padding-bottom:15px}.works img{width:100%;aspect-ratio:1.84;object-fit:cover;display:block;margin-bottom:14px}.works b,.works span{margin-left:15px}.works span{font-size:12px}em{position:absolute;top:10px;left:10px;background:#201f2da8;color:white;padding:4px 7px;border-radius:4px;font:12px Arial;gap:5px}em :deep(svg){width:14px;height:14px}.tools button:hover,.works button:hover{transform:translateY(-2px);border-color:#ccbedf;box-shadow:0 6px 16px #29273e0c}.row .tab{padding:5px 11px}.row .active{color:var(--s);background:#ebe8fa;font-weight:bold}hr{border:none;border-top:var(--l);margin:28px auto 0;width:93.2%}#toast{position:fixed;bottom:18px;left:50%;transform:translateX(-50%);background:#29273e;color:white;padding:12px 20px;border-radius:7px}#toast:empty,[hidden]{display:none!important}.light{padding-bottom:32px}
@media(max-width:1180px){.tools,.works{grid-template-columns:repeat(2,1fr)}.hero{padding:18px}.chart{width:30%}}@media(max-width:920px){.light{margin:0}}@media(max-width:700px){article{grid-template-columns:1fr 1fr;gap:9px}.hero{grid-column:span 2;height:190px}section{padding:12px}.chart,.minor,label,.tools button> :deep(svg),.tools span{display:none}.tools button{padding:12px 8px;gap:7px}.tools i{width:30px;height:32px}.tools,.works{gap:9px}h1{font-size:20px}.row{gap:2px}.works b{font-size:12px;margin-left:7px}.wave{height:67%}}

.light{min-height:100vh}h1,h2,b{font-weight:650}.works button,.tools button{min-width:0}.works b{display:block;white-space:nowrap;text-overflow:ellipsis;overflow:hidden;margin-right:12px}.works video{width:100%;aspect-ratio:1.84;object-fit:cover;margin-bottom:14px;background:#222}
.empty,.prefs{width:93.2%;max-width:1380px;margin:12px auto;padding:24px;background:white;border:var(--l);border-radius:8px;color:#777387;display:flex;align-items:center;flex-wrap:wrap;gap:16px}.empty button,.prefs button{color:var(--s)}.prefs label{margin:0}.prefs input{width:auto}.prefs button:disabled{opacity:.5}.extra{flex-wrap:wrap}dialog{margin:auto;max-width:90vw;max-height:90vh;padding:16px;border-radius:8px}dialog::backdrop{background:#19172c88}dialog img,dialog video{max-height:68vh;margin:10px auto}dialog p{overflow-wrap:anywhere}label:focus-within{outline:2px solid var(--s)}
@media(max-width:1300px){.tools button{padding:16px 10px;gap:8px}.tools button> :deep(svg){display:none}}
@media(max-width:700px){header>b,header> :deep(svg),kbd{display:none}header label{display:flex;flex:1;margin:0}header input{width:100%;min-width:0}header{height:52px}article{margin:14px auto}.minor{display:flex;font-size:12px;padding:5px}.minor :deep(svg){display:none}section strong{font-size:17px}.metric{font-size:12px}.tools button{padding:12px 7px;font-size:13px}.row h2{font-size:16px}.works span{font-size:11px;margin-left:7px}.row .tab{padding:6px}.row{gap:5px}.hero{height:172px}.row.extra{gap:12px}.hero p{font-size:13px}.works em{top:5px;left:5px}}
@media(prefers-reduced-motion:reduce){button{transition:none}.tools button:hover,.works button:hover{transform:none}}
</style>