import { chromium, expect } from 'playwright/test'
import assert from 'node:assert/strict'
import fs from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
const origin='http://127.0.0.1:5173', results=[]
const browser=await chromium.launch({channel:'msedge',headless:true})
try {
 const page=await browser.newPage({viewport:{width:390,height:844}})
 await page.goto(origin)
 await page.getByRole('button',{name:'Mở Trợ lý AI Du học HP',exact:true}).click()
 const input=page.getByRole('textbox',{name:'Câu hỏi của bạn',exact:true})
 const questions=['Em GPA 7/10, TOPIK 0, muốn học D4-1 ở Busan, ngân sách 4 triệu KRW/năm.','Ngân sách 3 triệu KRW/năm.']
 for(let i=0;i<questions.length;i++){
  if(i)await new Promise(resolve=>setTimeout(resolve,12500))
  const start=Date.now()
  const waiting=page.waitForResponse(r=>r.url().endsWith('/api/public/ai/chat')&&r.request().method()==='POST',{timeout:50000})
  await input.fill(questions[i]);await input.press('Enter')
  const response=await waiting,body=await response.json()
  assert.equal(response.status(),200,body.code)
  assert.equal(body.data.provider,'gemini')
  assert.equal(body.data.criteria.topik,0)
  assert.equal(body.data.criteria.scale,10)
  assert.equal(body.data.criteria.gpa,7)
  assert.equal(body.data.criteria.region,'Busan')
  assert.equal(body.data.criteria.system,'D4-1')
  assert.equal(body.data.criteria.budget,i===0?4000000:3000000)
  assert.equal(body.data.cards.length,i===0?2:0)
  results.push({question:questions[i],passed:true,milliseconds:Date.now()-start,cardCount:body.data.cards.length})
 }
 await page.getByRole('button',{name:'Kết nối nhân viên HP',exact:true}).click()
 await expect(page.getByRole('textbox',{name:'Họ và tên',exact:true})).toBeVisible()
 const visible=await page.evaluate(()=>{
  const r=document.querySelector('.hp-ai-panel').getBoundingClientRect(),f=document.querySelector('.hp-ai-composer').getBoundingClientRect()
  return r.top>=0&&r.bottom<=innerHeight+1&&r.left>=0&&r.right<=innerWidth+1&&f.bottom<=r.bottom&&document.documentElement.scrollWidth<=innerWidth
 })
 assert.equal(visible,true)
 await page.screenshot({path:fileURLToPath(new URL('../../work/ai-chat-gemini/live-mobile.png',import.meta.url))})
 await fs.writeFile(new URL('../../work/ai-chat-gemini/live-boundaries.json',import.meta.url),JSON.stringify({liveGemini:true,mobile:true,contactRecordsWritten:0,results},null,2))
 console.log(JSON.stringify(results))
}finally{await browser.close()}
