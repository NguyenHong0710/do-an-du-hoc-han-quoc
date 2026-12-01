import assert from 'node:assert/strict'
import fs from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { chromium, expect as baseExpect } from 'playwright/test'
import { chatHarness } from './support/chat-harness.mjs'
const expect = baseExpect.configure({timeout:15000}), harness = await chatHarness(), browser = await chromium.launch({channel:'msedge',headless:true})
const errors=[], output=new URL('../../work/hp-chat/',import.meta.url)
try {
  const tokens={}
  for(const who of ['customer','other','staff1','staff2','admin']){const r=await harness.api('POST','/login',{email:who+'@chat.test',password:'test12345'});assert.equal(r.status,200);tokens[who]=r.data.data.token}
  const api=(who,method,path,data)=>harness.api(method,path,data,tokens[who])
  const action=(who,id,name,staff_id=null)=>api(who,'POST',id?`/chat/manage/${id}/action`:'/chat/action',{action:name,staff_id,client_id:crypto.randomUUID()})
  const list=(who,status)=>api(who,'GET','/chat/manage?status='+status)
  const history=()=>api('customer','GET','/chat/conversation')
  const handoff=await action('customer',null,'handoff');assert.equal(handoff.status,200);const id=handoff.data.data.thread.id
  const makePage=async(who,path)=>{const p=await browser.newPage({viewport:{width:1440,height:1000}});p.on('pageerror',e=>errors.push(e.message));await p.addInitScript(token=>sessionStorage.setItem('hp_token',token),tokens[who]);await p.goto(harness.origin+path);return p}
  const one=await makePage('staff1','/staff/hoi-thoai'),two=await makePage('staff2','/staff/hoi-thoai'),admin=await makePage('admin','/admin/hoi-thoai')
  const row=p=>p.locator('.hp-chat-inbox-list>button').filter({hasText:'customer@chat.test'})
  for(const p of [one,two,admin]){await expect(row(p)).toBeVisible();await row(p).click();await expect(p.locator('.hp-chat-system')).toHaveText(/HP đã nhận được yêu cầu tư vấn của bạn/)}
  await expect(admin.getByRole('button',{name:'Tiếp nhận',exact:true})).toHaveCount(0)
  await expect(admin.getByRole('textbox',{name:'Câu hỏi của bạn',exact:true})).toBeEnabled()
  await expect(admin.locator('.hp-chat-transfer')).toHaveCount(0)
  await one.getByRole('button',{name:'Tiếp nhận',exact:true}).click()
  await expect(one.getByRole('button',{name:'Đang tư vấn',exact:true})).toHaveAttribute('aria-pressed','true')
  await expect(one.locator('.hp-chat-system').filter({hasText:'đã tham gia cuộc trò chuyện.'})).toHaveCount(1)
  await expect(row(two)).toHaveCount(0);await expect(two.locator('.hp-chat-desk-thread')).toHaveCount(0)
  assert.equal((await api('staff2','GET',`/chat/manage/${id}`)).status,403)
  assert.equal((await api('staff2','POST',`/chat/manage/${id}/messages`,{message:'Không được gửi',client_id:crypto.randomUUID()})).status,403)
  const owner=(await history()).data.data.thread.staff_id, systemBefore=(await history()).data.data.messages.filter(m=>m.role==='system').length
  await admin.getByRole('button',{name:'Đang tư vấn',exact:true}).click();await row(admin).click()
  const composer=p=>p.getByRole('textbox',{name:'Câu hỏi của bạn',exact:true})
  await composer(admin).fill('Admin hỗ trợ cùng nhân viên.');await composer(admin).press('Enter')
  await expect(admin.locator('.hp-ai-messages').getByText('Admin hỗ trợ cùng nhân viên.',{exact:true})).toBeVisible()
  await composer(one).fill('Nhân viên tiếp tục tư vấn.');await composer(one).press('Enter')
  await expect(one.locator('.hp-ai-messages').getByText('Nhân viên tiếp tục tư vấn.',{exact:true})).toBeVisible()
  let snapshot=(await history()).data.data
  assert.equal(snapshot.thread.staff_id,owner);assert.equal(snapshot.messages.filter(m=>m.role==='system').length,systemBefore)
  assert.deepEqual(snapshot.messages.filter(m=>m.role==='staff').map(m=>m.sender_name),['admin@chat.test','staff1@chat.test'])
  const oldMessages=snapshot.messages.map(m=>({id:m.id,text:m.text,role:m.role,sender_name:m.sender_name}))
  const options=(await api('admin','GET','/chat/manage/staff')).data.data.items
  await admin.getByRole('button',{name:'Chuyển giao',exact:true}).click()
  await admin.getByLabel('Nhân viên nhận chuyển giao',{exact:true}).selectOption(String(options.find(s=>s.name==='staff2@chat.test').id))
  await admin.getByRole('button',{name:'Xác nhận chuyển giao',exact:true}).click()
  await expect(admin.locator('.hp-chat-transfer')).toHaveCount(0)
  await expect(admin.locator('.hp-chat-system').filter({hasText:'Tư vấn viên staff2@chat.test sẽ tiếp tục hỗ trợ bạn nhé!'})).toHaveCount(1)
  await expect(row(one)).toHaveCount(0);await expect(one.locator('.hp-chat-desk-thread')).toHaveCount(0)
  await two.getByRole('button',{name:'Đang tư vấn',exact:true}).click();await row(two).click()
  await two.getByRole('button',{name:'Kết thúc tư vấn',exact:true}).click()
  await expect(two.getByRole('button',{name:'Đã kết thúc',exact:true})).toHaveAttribute('aria-pressed','true')
  await expect(composer(two)).toHaveCount(0)
  await one.getByRole('button',{name:'Đã kết thúc',exact:true}).click();await expect(row(one)).toBeVisible()
  assert.equal((await list('staff1','CLOSED')).data.data.items.length,1)
  await action('customer',null,'handoff')
  for(const p of [one,two,admin]){await p.getByRole('button',{name:'Đang chờ',exact:true}).click();await expect(row(p)).toBeVisible()}
  await row(admin).click();const beforeAdmin=(await history()).data.data.messages.filter(m=>m.role==='system').length
  await composer(admin).fill('Admin trả lời ngay khi khách đang chờ.');await composer(admin).press('Enter')
  await expect(admin.getByRole('button',{name:'Đang tư vấn',exact:true})).toHaveAttribute('aria-pressed','true')
  await expect(admin.locator('.hp-ai-messages').getByText('Admin trả lời ngay khi khách đang chờ.',{exact:true})).toBeVisible()
  snapshot=(await history()).data.data
  assert.equal(snapshot.thread.staff_name,'admin@chat.test');assert.equal(snapshot.messages.filter(m=>m.role==='system').length,beforeAdmin)
  for(const p of [one,two])await expect(row(p)).toHaveCount(0)
  for(const before of oldMessages)assert.deepEqual(snapshot.messages.filter(m=>m.id===before.id).map(m=>({id:m.id,text:m.text,role:m.role,sender_name:m.sender_name})),[before])
  // Another closed customer verifies both panes switch together, not just the filter styling.
  const otherId=(await action('other',null,'handoff')).data.data.thread.id
  await action('staff1',otherId,'claim');await action('staff1',otherId,'finish')
  await admin.getByRole('button',{name:'Đã kết thúc',exact:true}).click()
  await expect(admin.locator('.hp-chat-desk-thread')).toHaveCount(0)
  await admin.locator('.hp-chat-inbox-list>button').filter({hasText:'other@chat.test'}).click()
  await expect(admin.locator('.hp-chat-desk-heading h2')).toHaveText('other@chat.test')
  await composer(admin).fill('Admin tiếp tục hỗ trợ sau khi kết thúc.');await composer(admin).press('Enter')
  await expect(admin.getByRole('button',{name:'Đang tư vấn',exact:true})).toHaveAttribute('aria-pressed','true')
  await expect(admin.locator('.hp-chat-desk-heading h2')).toHaveText('other@chat.test')
  await admin.getByRole('button',{name:'Đang chờ',exact:true}).click();await expect(admin.locator('.hp-chat-desk-thread')).toHaveCount(0)
  await expect(admin.locator('.hp-chat-inbox-list>button')).toHaveCount(0)
  await admin.getByRole('button',{name:'Đang tư vấn',exact:true}).click();await row(admin).click()
  await expect(admin.locator('.hp-chat-desk-heading h2')).toHaveText('customer@chat.test')
  await expect(admin.locator('.hp-ai-message').filter({hasText:'HP đã nhận được yêu cầu tư vấn'})).toHaveCount(0)
  await expect(admin.locator('.hp-chat-system').first()).toHaveCSS('text-align','center')
  await expect(admin.locator('.hp-ai-message').filter({hasText:'Admin hỗ trợ cùng nhân viên.'}).locator('.hp-ai-message-label')).toHaveText('admin@chat.test')
  await admin.screenshot({path:fileURLToPath(new URL('permissions-admin.png',output)),fullPage:true})
  await admin.setViewportSize({width:390,height:844});assert.equal(await admin.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false)
  await admin.screenshot({path:fileURLToPath(new URL('permissions-mobile.png',output)),fullPage:true})
  assert.deepEqual(errors,[])
  await fs.writeFile(new URL('permissions-browser.json',output),JSON.stringify({passed:true,isolated:true,staffIsolation:true,adminDirectWaiting:true,adminAssistsWithoutReassignment:true,adminReopensClosed:true,realTransfersOnly:true,systemTimeline:true,tabSynchronization:true,historyPreserved:true,errors},null,2))
  console.log('PASS: Staff isolation; Admin direct replies, assistance, transfers; system timeline; tabs and history.')
}finally{await browser.close();await harness.close()}
