import assert from 'node:assert/strict'
import {mkdir,writeFile} from 'node:fs/promises'
import {chromium,expect} from 'playwright/test'
import {chatHarness} from './support/chat-harness.mjs'
const h=await chatHarness(),browser=await chromium.launch({channel:'msedge',headless:true}),checks=[],errors=[]
try{
 await mkdir('../work/hp-chat',{recursive:true})
 for(const who of ['admin','staff1','customer','guest']){
  const token=who==='guest'?null:(await h.api('POST','/login',{email:who+'@chat.test',password:'test12345'})).data.data.token
  const context=await browser.newContext({viewport:{width:1440,height:900},deviceScaleFactor:1});if(token)await context.addInitScript(t=>sessionStorage.setItem('hp_token',t),token)
  const p=await context.newPage(),requests=[];p.on('pageerror',e=>errors.push(e.message));p.on('request',r=>{if(/\/api\/(chat|public\/ai)/.test(r.url()))requests.push(r.url())})
  await p.goto(h.origin+'/lien-he?hp_chat=1');await expect(p.locator('.hp-contact')).toBeVisible()
  if(['admin','staff1'].includes(who)){
   await expect(p.getByRole('link',{name:'Mở Hội thoại tư vấn',exact:true})).toBeVisible();await expect(p.locator('.hp-ai-widget')).toHaveCount(0);await expect(p.locator('.hp-contact-submit')).toHaveCount(0)
   await p.goto(h.origin+'/?hp_chat=1');await expect(p.locator('.hp-ai-widget')).toHaveCount(0);assert.deepEqual(requests,[])
  }else{
   await expect(p.locator('.hp-ai-panel')).toBeVisible();if(who==='customer')await expect(p.getByRole('textbox',{name:'Câu hỏi của bạn',exact:true})).toBeEnabled();else await expect(p.getByRole('heading',{name:'Đăng nhập để trò chuyện'})).toBeVisible()
   for(const [width,height] of [[1440,900],[768,900],[390,844],[320,568],[844,390]]){
    await p.setViewportSize({width,height});const bounds=await p.locator('.hp-ai-panel').evaluate(e=>{const r=e.getBoundingClientRect();return{ok:r.left>=0&&r.top>=0&&r.right<=innerWidth+1&&r.bottom<=innerHeight+1,pageOverflow:document.documentElement.scrollWidth>innerWidth+1,font:getComputedStyle(e).fontFamily}});assert.equal(bounds.ok,true);assert.equal(bounds.pageOverflow,false);await p.locator('.hp-ai-panel').screenshot({path:'../work/hp-chat/role-'+who+'-'+width+'.png'});checks.push({who,width,height,...bounds})
   }
  }
  checks.push({who,passed:true});await context.close()
 }
 assert.deepEqual(errors,[]);await writeFile('../work/hp-chat/role-visibility.json',JSON.stringify({checks,errors},null,2));console.log('PASS: Admin/Staff widget hidden with no customer requests; customer/guest Chat HP responsive at 100% zoom.')
}finally{await browser.close();await h.close()}
