// Real React workspace + existing Laravel in-memory chat harness. No persistent data writes.
import assert from 'node:assert/strict'
import { mkdir, writeFile } from 'node:fs/promises'
import { chromium, expect as baseExpect } from 'playwright/test'
import { chatHarness } from './support/chat-harness.mjs'
const expect=baseExpect.configure({timeout:16000}),phase=process.argv[2]||'after'
const output='../work/chat-workspace-compact',h=await chatHarness(),browser=await chromium.launch({channel:'msedge',headless:true})
const errors=[],results=[],tokens={}
await mkdir(output,{recursive:true})
try {
 for(const who of ['customer','staff1','admin']){
  const r=await h.api('POST','/login',{email:who+'@chat.test',password:'test12345'});assert.equal(r.status,200);tokens[who]=r.data.data.token
 }
 const api=(who,method,url,data)=>h.api(method,url,data,tokens[who])
 const handoff=await api('customer','POST','/chat/action',{action:'handoff',client_id:crypto.randomUUID()})
 assert.equal(handoff.status,200)
 const id=handoff.data.data.thread.id
 assert.equal((await api('staff1','POST','/chat/manage/'+id+'/action',{action:'claim',client_id:crypto.randomUUID()})).status,200)
 await h.seedHistory(65)
 async function send(who,message){
  const r=await api(who,'POST',who==='customer'?'/chat/messages':'/chat/manage/'+id+'/messages',{message,client_id:crypto.randomUUID()});assert.equal(r.status,200);return r.data.data.thread.last_message_id
 }
 const content=['Em đang chuẩn bị hồ sơ du học Hàn Quốc.','Em đã có bằng tốt nghiệp và bảng điểm.','Nhờ anh chị hướng dẫn giúp em các giấy tờ còn thiếu.','HP đã nhận thông tin của em.','Em gửi thêm bản scan hộ chiếu và giấy xác nhận số dư nhé.','Mình sẽ kiểm tra rồi cập nhật lại trong hội thoại này.','Em có thể gửi bản scan vào chiều nay.','Địa chỉ email của em: hocvien.kiemthu@example.test','https://example.test/'+('thong-tin-ho-so-'.repeat(12)),'Em cứ gửi đầy đủ, mình sẽ kiểm tra từng giấy tờ.','Mình sẽ hướng dẫn phần dịch thuật và công chứng.','Các bước tiếp theo:\n1. Kiểm tra hồ sơ gốc.\n2. Đối chiếu bản dịch và thông tin cá nhân.\n3. Thông báo kết quả cho học viên.']
 for(let i=0;i<content.length;i++)await send(Math.floor(i/3)%2?'staff1':'customer',content[i])
 for(const role of ['admin','staff1']){
  const page=await browser.newPage({viewport:{width:1440,height:900}})
  page.on('pageerror',e=>errors.push(e.message))
  await page.addInitScript(token=>sessionStorage.setItem('hp_token',token),tokens[role])
  await page.route('**/api/chat/manage?*',async route=>{
   const response=await route.fetch(),json=await response.json()
   if(json.data?.items?.length){const first=json.data.items[0];json.data.items=[first,...Array.from({length:24},(_,i)=>({...first,id:1000+i,name:'Học viên kiểm thử '+(i+1),unread_count:0}))]}
   await route.fulfill({response,json})
  })
  await page.goto(h.origin+(role==='admin'?'/admin':'/staff')+'/hoi-thoai?status=HUMAN')
  await page.locator('.hp-chat-inbox-list>button').filter({hasText:'customer@chat.test'}).click()
  await page.bringToFront()
  await expect(page.getByRole('log')).toContainText('Thông báo kết quả')
  const sizes=phase==='before'?[[1440,900],[390,844]]:[[1440,900],[1366,768],[820,1000],[390,844],[320,568],[844,390],[390,500]]
  for(const [width,height]of sizes){
   await page.setViewportSize({width,height});await page.evaluate(()=>document.fonts.ready)
   await expect(page.locator('.hp-ai-compose-row textarea')).toBeVisible()
   await expect.poll(()=>page.locator('.hp-chat-desk-grid').evaluate(el=>!!el.style.getPropertyValue('--hp-chat-height'))).toBe(true)
   // Allow viewport ResizeObserver/animation frames to settle, not polling/network timings.
   await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))))
   const m=await page.evaluate(()=>{
    const box=s=>{const e=document.querySelector(s),b=e.getBoundingClientRect();return{top:b.top,bottom:b.bottom,width:b.width,height:b.height,scrollHeight:e.scrollHeight,clientHeight:e.clientHeight}}
    return{outerX:document.documentElement.scrollWidth-innerWidth,outerY:document.documentElement.scrollHeight-innerHeight,grid:box('.hp-chat-desk-grid'),area:box('.hp-ai-conversation'),heading:box('.hp-chat-desk-heading'),composer:box('.hp-ai-compose-footer'),input:box('.hp-ai-compose-row textarea'),inbox:box('.hp-chat-inbox-list'),names:document.querySelectorAll('.hp-ai-message-label:not(.hp-ai-sr-only)').length,groups:document.querySelectorAll('.hp-ai-message--continued').length,bodyFont:getComputedStyle(document.querySelector('.hp-ai-message-body')).fontSize}
   })
   results.push({role,width,height,...m})
   await page.screenshot({path:`${output}/${phase}-${role}-${width}x${height}.png`,fullPage:true})
   if(phase!=='before'){
    assert.ok(m.outerX<=1,JSON.stringify({role,width,overflow:m.outerX}));assert.ok(m.outerY<=2,JSON.stringify({role,width,height,outerY:m.outerY}))
    assert.ok(m.grid.bottom<=height+1);assert.ok(m.area.height>=60,JSON.stringify({role,width,height,area:m.area}))
    assert.ok(m.groups>=8);assert.ok(m.composer.bottom<=m.grid.bottom+1)
   }
  }
  if(phase!=='before'){
   await page.setViewportSize({width:1440,height:900});await page.bringToFront()
   const field=page.locator('.hp-ai-compose-row textarea'),area=page.locator('.hp-ai-conversation')
   const gap=()=>area.evaluate(e=>e.scrollHeight-e.scrollTop-e.clientHeight)
   await area.evaluate(e=>{e.scrollTop=e.scrollHeight;e.dispatchEvent(new Event('scroll'))})
   const single=await field.evaluate(e=>e.getBoundingClientRect().height)
   await field.fill('Dòng 1\nDòng 2\nDòng 3\nDòng 4')
   await expect.poll(()=>field.evaluate(e=>e.getBoundingClientRect().height)).toBeGreaterThan(single)
   await expect.poll(gap).toBeLessThan(3)
   await field.fill(Array(20).fill('Một dòng nội dung tư vấn').join('\n'))
   assert.ok(await field.evaluate(e=>e.clientHeight<=96&&e.scrollHeight>e.clientHeight))
   await field.fill('');await expect.poll(()=>field.evaluate(e=>e.getBoundingClientRect().height)).toBe(single)
   const newest='Tin mới khi ở cuối '+role;await send('customer',newest)
   await expect(page.getByRole('log')).toContainText(newest);await expect.poll(gap).toBeLessThan(3)
   await area.evaluate(e=>{e.scrollTop=40;e.dispatchEvent(new Event('scroll'))})
   const oldTop=await area.evaluate(e=>e.scrollTop)
   const older='Tin mới trong lúc đọc lịch sử '+role;await send('customer',older)
   await expect(page.getByRole('log')).toContainText(older)
   await expect(page.getByRole('button',{name:'Tin nhắn mới ↓',exact:true})).toBeVisible()
   assert.ok(Math.abs(await area.evaluate(e=>e.scrollTop)-oldTop)<3)
   await field.fill('Gửi trong lúc đang xem lịch sử '+role);await field.press('Enter')
   await expect(page.getByRole('log')).toContainText('Gửi trong lúc đang xem lịch sử '+role)
   assert.ok(Math.abs(await area.evaluate(e=>e.scrollTop)-oldTop)<3)
   await page.getByRole('button',{name:'Tin nhắn mới ↓',exact:true}).click();await expect.poll(gap).toBeLessThan(3)
   await field.fill('Tin gửi ở cuối '+role);await field.press('Enter')
   await expect(page.getByRole('log')).toContainText('Tin gửi ở cuối '+role);await expect.poll(gap).toBeLessThan(3)
   await area.evaluate(e=>{e.scrollTop=0;e.dispatchEvent(new Event('scroll'))})
   const count=await page.locator('.hp-ai-message,.hp-chat-system').count()
   await page.getByRole('button',{name:'Xem tin nhắn cũ',exact:true}).click()
   await expect.poll(()=>page.locator('.hp-ai-message,.hp-chat-system').count()).toBeGreaterThan(count)
   assert.ok(await area.evaluate(e=>e.scrollTop>0))
   if(role==='admin'){
    await page.getByRole('button',{name:'Chuyển giao',exact:true}).click()
    await expect(page.getByLabel('Nhân viên nhận chuyển giao',{exact:true})).toBeVisible()
    await page.getByRole('button',{name:'Hủy',exact:true}).click()
   }
   await page.setViewportSize({width:390,height:844})
   await page.getByRole('button',{name:'Về danh sách hội thoại',exact:true}).click()
   await expect(page.locator('.hp-chat-inbox')).toBeVisible()
   assert.ok(await page.locator('.hp-chat-inbox-list').evaluate(e=>e.scrollHeight>e.clientHeight))
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1&&document.documentElement.scrollHeight<=innerHeight+2))
   await page.screenshot({path:`${output}/${phase}-${role}-mobile-inbox.png`,fullPage:true})
  }
  await page.close()
 }
 assert.deepEqual(errors,[])
 await writeFile(`${output}/${phase}-results.json`,JSON.stringify({passed:true,database:'sqlite::memory:',results,errors},null,2))
 console.log(JSON.stringify({phase,passed:true,results:results.map(({role,width,height,area,heading,composer,outerX,outerY})=>({role,width,height,messagesHeight:area.height,headerHeight:heading.height,composerHeight:composer.height,outerX,outerY}))}))
}finally{await browser.close();await h.close()}
