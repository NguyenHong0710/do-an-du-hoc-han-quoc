// Actual React pages + Laravel API; all chat records live only in sqlite::memory:.
import assert from 'node:assert/strict'
import { mkdir, writeFile } from 'node:fs/promises'
import { chromium, expect as baseExpect } from 'playwright/test'
import { chatHarness } from './support/chat-harness.mjs'
const expect=baseExpect.configure({timeout:16000}), h=await chatHarness(), browser=await chromium.launch({channel:'msedge',headless:true})
const output='../work/hp-chat/', errors=[], tokens={}
try {
 await mkdir(output,{recursive:true})
 for(const who of ['customer','other','staff1','staff2','admin']){const r=await h.api('POST','/login',{email:who+'@chat.test',password:'test12345'});assert.equal(r.status,200);tokens[who]=r.data.data.token}
 const api=(who,method,path,data)=>h.api(method,path,data,tokens[who])
 const action=(who,id,action,staff_id=null)=>api(who,'POST',id?'/chat/manage/'+id+'/action':'/chat/action',{action,staff_id,client_id:crypto.randomUUID()})
 const send=async(who,id,message)=>{const r=await api(who,'POST',id?'/chat/manage/'+id+'/messages':'/chat/messages',{message,client_id:crypto.randomUUID()});assert.equal(r.status,200);return r.data.data.thread.last_message_id}
 const snapshot=async()=> (await api('customer','GET','/chat/conversation')).data.data
 const id=(await action('customer',null,'handoff')).data.data.thread.id
 await send('customer',null,'Em cần tư vấn hồ sơ.');await send('customer',null,'Em muốn học tại Busan.')
 await action('other',null,'handoff')
 const page=async(who,path)=>{const p=await browser.newPage({viewport:{width:1440,height:900}});p.on('pageerror',e=>errors.push(e.message));await p.addInitScript(t=>sessionStorage.setItem('hp_token',t),tokens[who]);await p.goto(h.origin+path);return p}
 const staff=await page('staff1','/staff/hoi-thoai'),admin=await page('admin','/admin/hoi-thoai')
 const row=p=>p.locator('.hp-chat-inbox-list>button').filter({hasText:'customer@chat.test'})
 const tab=(p,name)=>p.getByRole('button',{name,exact:true})
 const receipt=(p,text)=>p.locator('.hp-ai-message').filter({hasText:text}).locator('.hp-chat-delivery')
 const unread=async(p,n)=>{if(n)await expect(row(p).locator('.hp-chat-unread')).toHaveText(String(n));else await expect(row(p).locator('.hp-chat-unread')).toHaveCount(0)}
 for(const p of [staff,admin]){await expect(tab(p,'Đang chờ').locator('.hp-chat-tab-count')).toHaveText('2');await unread(p,2);await row(p).click()}
 assert.equal((await snapshot()).thread.staff_read_id,0)
 await expect(row(admin)).toHaveClass(/is-unread/);await expect(row(admin).locator('time')).toHaveAttribute('datetime',/.+/)
 let failReads=true, attempts=0
 await staff.route('**/api/chat/manage/'+id+'/read',async route=>{attempts++;if(failReads)return route.fulfill({status:503,json:{message:'Temporary test failure'}});return route.continue()})
 await staff.bringToFront();await tab(staff,'Tiếp nhận').click();await expect(tab(staff,'Đang tư vấn')).toHaveAttribute('aria-pressed','true')
 await expect.poll(()=>attempts).toBeGreaterThan(0);await unread(staff,2);assert.equal((await snapshot()).thread.staff_read_id,0)
 await tab(admin,'Đang tư vấn').click();await row(admin).click();await unread(admin,2)
 const customer=await page('customer','/lien-he?hp_chat=1')
 await expect(receipt(customer,'Em muốn học tại Busan.')).toHaveText('Đã gửi')
 // A failed read acknowledgement cannot clear counts or show a false receipt.
 failReads=false;await staff.bringToFront();await expect.poll(async()=> (await snapshot()).thread.staff_read_id).toBeGreaterThan(0)
 await unread(staff,0);await expect(receipt(customer,'Em muốn học tại Busan.')).toHaveText('Đã xem')
 await customer.getByRole('button',{name:'Đóng chat',exact:true}).click()
 await staff.getByRole('textbox',{name:'Câu hỏi của bạn',exact:true}).fill('Mình đã nhận hồ sơ của em.');await staff.getByRole('textbox',{name:'Câu hỏi của bạn',exact:true}).press('Enter')
 await expect(receipt(staff,'Mình đã nhận hồ sơ của em.')).toHaveText('Đã gửi')
 await customer.bringToFront();await customer.getByRole('button',{name:'Mở Trợ lý AI Du học HP',exact:true}).click()
 await expect(receipt(staff,'Mình đã nhận hồ sơ của em.')).toHaveText('Đã xem')
 // Unselected inbox, tab changes, reload: counters come from persisted messages.
 await tab(staff,'Đang chờ').click();await send('customer',null,'Tin mới khi chuyển tab')
 await expect(tab(staff,'Đang tư vấn').locator('.hp-chat-tab-count')).toHaveText('1')
 await tab(staff,'Đang tư vấn').click();await unread(staff,1)
 await staff.reload();await tab(staff,'Đang tư vấn').click();await unread(staff,1)
 await staff.bringToFront();await row(staff).click();await unread(staff,0)
 // Returning to the mobile inbox must not read the hidden conversation.
 await staff.setViewportSize({width:390,height:844});await staff.getByRole('button',{name:'Về danh sách hội thoại'}).click()
 const before=(await snapshot()).thread.staff_read_id
 await send('customer',null,'Tin mới khi khung hội thoại ẩn');await unread(staff,1);assert.equal((await snapshot()).thread.staff_read_id,before)
 await staff.screenshot({path:output+'read-staff-mobile.png',fullPage:true});await row(staff).click();await expect.poll(async()=> (await snapshot()).thread.staff_read_id).toBeGreaterThan(before)
 // Looking at old history must not mark new messages read until scrolling to the end.
 await h.seedHistory(35);await expect(staff.getByRole('log').getByText('Tin lịch sử kiểm thử 35',{exact:true})).toBeVisible()
 const area=staff.locator('.hp-ai-conversation');await area.evaluate(el=>{el.scrollTop=0;el.dispatchEvent(new Event('scroll',{bubbles:true}))})
 const viewed=(await snapshot()).thread.staff_read_id
 const newId=await send('customer',null,'Tin mới khi đang xem lịch sử')
 await expect(staff.getByRole('button',{name:'Tin nhắn mới ↓'})).toBeVisible();assert.equal((await snapshot()).thread.staff_read_id,viewed)
 await staff.getByRole('button',{name:'Tin nhắn mới ↓'}).click();await expect.poll(async()=> (await snapshot()).thread.staff_read_id).toBe(newId)
 // Transfer unread messages: old owner cannot read; new owner sees exact count.
 await staff.getByRole('button',{name:'Về danh sách hội thoại'}).click();await send('customer',null,'Tin chờ chuyển giao');await unread(staff,1)
 const options=(await api('admin','GET','/chat/manage/staff')).data.data.items
 const target=options.find(s=>s.name==='staff2@chat.test').id
 await action('admin',id,'transfer',target)
 assert.equal((await api('staff1','POST','/chat/manage/'+id+'/read',{through:999999})).status,403)
 assert.equal((await api('other','POST','/chat/manage/'+id+'/read',{through:999999})).status,403)
 await expect(staff.locator('.hp-chat-desk-thread')).toHaveCount(0)
 const two=await page('staff2','/staff/hoi-thoai?status=HUMAN');await unread(two,1)
 await two.bringToFront();await row(two).click();await unread(two,0)
 await expect(tab(two,'Đang tư vấn').locator('.hp-chat-tab-count')).toHaveText('1')
 await two.screenshot({path:output+'read-staff-desktop.png',fullPage:true})
 await admin.setViewportSize({width:820,height:1000});assert.equal(await admin.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false)
 await admin.screenshot({path:output+'read-admin-tablet.png',fullPage:true})
 await customer.setViewportSize({width:390,height:844});await customer.bringToFront();await expect(customer.locator('.hp-ai-status')).toContainText('staff2@chat.test')
 assert.equal(await customer.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false)
 await customer.locator('.hp-ai-panel').screenshot({path:output+'read-student-mobile.png'})
 await two.bringToFront();await tab(two,'Kết thúc tư vấn').click();await expect(tab(two,'Đã kết thúc').locator('.hp-chat-tab-count')).toHaveText('1')
 await expect(tab(two,'Đang tư vấn').locator('.hp-chat-tab-count')).toHaveText('0')
 assert.deepEqual(errors,[])
 await writeFile(output+'read-state-result.json',JSON.stringify({passed:true,database:'sqlite::memory:',realApi:true,counts:true,receiptsBothWays:true,failedReadRetry:true,tabsReload:true,hiddenPane:true,scrollHistory:true,transferPermissions:true,responsive:true,errors},null,2))
 console.log('PASS: real counts, two-way receipts, retry, tabs/reload, hidden mobile pane, history scroll, transfer/read permissions, responsive.')
}finally{await browser.close();await h.close()}
