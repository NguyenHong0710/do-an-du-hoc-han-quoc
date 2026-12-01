import test from 'node:test'
import assert from 'node:assert/strict'
import { chromium, expect } from 'playwright/test'
import { mkdir } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { journeyHarness } from './support/school-journey-harness.mjs'

const output=fileURLToPath(new URL('../../work/hp-workflow-v2-20261121/test-screenshots/',import.meta.url))
const pdf=name=>({name,mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4\nSchool tuition proof')})
async function setup(t,scenario='') {
 const h=await journeyHarness({scenario});t.after(()=>h.close())
 const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
 const errors=[],page=await h.session(browser,errors)
 return {h,page,errors,browser}
}
async function step(page,n) {
 const id='#buoc-'+String(n).padStart(2,'0'),box=page.locator(id)
 await expect(box).toBeVisible()
 if(!await box.locator(':scope > details').getAttribute('open').then(v=>v!==null)) await box.locator(':scope > details > summary').click()
 await expect(box.locator('.journey-panel')).toBeVisible()
 return box
}
const school=(box,n)=>box.locator('.journey-school').filter({has:box.page().getByRole('heading',{name:new RegExp('NV'+n+' ·')})})
async function event(box,title,date,options={}) {
 const form=box.getByRole('form',{name:title,exact:true})
 await expect(form).toBeVisible()
 if(options.requirement)await form.getByLabel('Yêu cầu phỏng vấn').selectOption(options.requirement)
 if(options.status)await form.locator('select[name=trang_thai]').selectOption(options.status)
 if(date)await form.locator('input[name=ngay]').fill(date)
 if(options.reason)await form.locator('textarea[name=ly_do]').fill(options.reason)
 if(options.file)await form.locator('input[type=file]').setInputFiles(options.file)
 const response=box.page().waitForResponse(r=>r.request().method()!=='GET'&&r.url().includes('/quy-trinh')&&r.status()<300)
 await form.getByRole('button',{name:title,exact:true}).click()
 await response
 await expect(box.page().locator('.journey-loading')).toHaveCount(0)
 await expect(form.getByRole('alert')).toHaveCount(0)
 if(options.file)await expect(box).toContainText(options.file.name)
}
async function screenshots(page,name) {
 await mkdir(output,{recursive:true})
 for(const width of [1440,768,390]) {
  await page.setViewportSize({width,height:1000})
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'No page overflow at '+width)
  await page.screenshot({path:output+name+'-'+width+'.png',fullPage:true})
 }
}

test('Staff completes multi-school timeline 04–13; visa retry and explicit choice',{timeout:120000},async t=>{
 const {h,page,errors}=await setup(t)
 await page.goto(h.origin+'/__journey__?role=STAFF#buoc-04')
 const s4=await step(page,4)
 await expect(s4.locator('.journey-history')).toHaveCount(0)
 const second=school(s4,2).getByRole('form',{name:'Ghi nhận đã nộp',exact:true})
 await second.getByLabel('Ngày nộp thực tế').fill('2026-02-02T09:00')
 const first=school(s4,1).getByRole('form',{name:'Ghi nhận đã nộp',exact:true})
 await first.getByLabel('Ngày nộp thực tế').fill('2026-02-01T09:00')
 await first.getByRole('button',{name:'Ghi nhận đã nộp',exact:true}).click()
 await expect(first.locator('input[name=ngay]')).toBeDisabled()
 await expect(second.getByLabel('Ngày nộp thực tế')).toHaveValue('2026-02-02T09:00')
 await expect(school(await step(page,5),1)).toBeVisible()
 await expect(school(await step(page,5),2)).toHaveCount(0)
 await second.getByRole('button',{name:'Ghi nhận đã nộp',exact:true}).click()
 await expect(second.locator('input[name=ngay]')).toBeDisabled()
 await expect(s4).toContainText('Đã nộp 2 trường')
 await expect(s4.getByRole('button',{name:'Cập nhật tiến độ Bước 04'})).toHaveCount(0)
 const s5=await step(page,5)
 await event(school(s5,2),'Cập nhật phỏng vấn',null,{requirement:'KHONG'})
 await expect(school(s5,2).getByLabel('Yêu cầu phỏng vấn')).toHaveValue('KHONG')
 await expect(school(s5,2).getByRole('button',{name:'Kết quả tuyển sinh',exact:true})).toBeVisible()
 await event(school(s5,2),'Kết quả tuyển sinh','2026-02-02T12:00',{status:'DAU'})
 const s6=await step(page,6)
 await event(school(s6,2),'Ghi nhận Invoice','2026-02-03T09:00')
 const s7=await step(page,7)
 await s7.getByRole('combobox',{name:'Trường đóng học phí',exact:true}).selectOption('2')
 await s7.getByRole('button',{name:'Lưu lựa chọn trường',exact:true}).click()
 await expect(s7).toContainText('Đang chọn đóng học phí')
 await event(s7,'Gửi chứng từ','2026-02-04T09:00',{file:pdf('proof-staff.pdf')})
 await expect(s7).toContainText('Chờ xác nhận')
 await event(s7,'Xác nhận đã nộp học phí','2026-02-05T09:00')
 await expect(s7).toContainText('Trường chính thức · Đã khóa')
 await event(school(await step(page,8),2),'Ghi nhận Code / Thư mời','2026-02-06T09:00')
 await event(school(await step(page,9),2),'Ghi nhận nộp visa','2026-02-07T09:00')
 await event(school(await step(page,10),2),'Kết quả visa','2026-02-08T09:00',{status:'TRUOT',reason:'Bổ sung thông tin'})
 await expect(page.locator('#buoc-10')).toContainText('Visa trượt')
 await event(school(await step(page,9),2),'Ghi nhận nộp visa','2026-02-09T09:00',{reason:'Đã bổ sung'})
 await event(school(await step(page,10),2),'Kết quả visa','2026-02-10T09:00',{status:'DAU'})
 await event(school(await step(page,11),2),'Ghi nhận đã nhận visa','2026-02-11T09:00')
 await expect((await step(page,13)).locator(':scope > details > summary .timeline-status')).toHaveCount(0)
 await event(school(await step(page,12),2),'Lưu lịch bay dự kiến','2027-02-12T09:00')
 await expect(await step(page,13)).toContainText('Chờ xuất cảnh')
 await event(school(await step(page,13),2),'Xác nhận đã xuất cảnh','2026-02-12T09:00')
 await expect(page.locator('#buoc-13')).toContainText('Đã xuất cảnh')
 await screenshots(page,'staff-complete')
 const result=(await h.api('STAFF','GET','/quy-trinh')).data.data
 assert.equal(result.chinh_thuc_id,2)
 assert.equal(result.items[1].quy_trinh.nop_visa.lan,2)
 assert.equal(result.items[2].ngay_nop,null)
 assert.deepEqual(errors,[])
 assert.ok(!h.requests.some(r=>r.status>=500),JSON.stringify(h.requests.filter(r=>r.status>=500)))
})

for(const role of ['ADMIN','STAFF','STUDENT'])test(role+' uploads tuition proof, keeps old version and shows only permitted actions',{timeout:90000},async t=>{
 const {h,page,errors}=await setup(t,'invoice')
 await page.goto(h.origin+'/__journey__?role='+role+'#buoc-07')
 const s7=await step(page,7),card=s7
 const form=card.getByRole('form',{name:'Gửi chứng từ',exact:true})
 await form.locator('input[name=ngay]').fill('2026-02-04T09:00')
 await form.locator('input[type=file]').setInputFiles({name:'fake.pdf',mimeType:'application/pdf',buffer:Buffer.from('not pdf')})
 await form.getByRole('button',{name:'Gửi chứng từ',exact:true}).click()
 await expect(form.getByRole('alert')).toContainText('PDF')
 await form.locator('input[type=file]').setInputFiles(pdf('first.pdf'))
 await form.evaluate(f=>{f.requestSubmit();f.requestSubmit()})
 await expect(card).toContainText('File đã tải (1)')
 assert.equal(h.requests.filter(r=>r.method==='POST'&&r.url.endsWith('/quy-trinh/tep')&&r.status===201).length,1)
 await event(card,'Gửi chứng từ','2026-02-04T09:00',{file:pdf('second.pdf')})
 await expect(card).toContainText('File đã tải (2)')
 await card.locator('.journey-files summary').click()
 await expect(card).toContainText('first.pdf')
 await expect(card).toContainText('second.pdf')
 await expect(card.getByRole('button',{name:'Xác nhận đã nộp học phí',exact:true})).toHaveCount(role==='STUDENT'?0:1)
 await screenshots(page,role.toLowerCase()+'-proof')
 await page.goto(h.origin+'/__journey__?role=STUDENT#buoc-07')
 const student=await step(page,7)
 await expect(student).toContainText('File đã tải (2)')
 await expect(student.getByRole('button',{name:'Xác nhận đã nộp học phí',exact:true})).toHaveCount(0)
 if(role==='STUDENT'){
  // Verify the student remains read-only after staff confirms the current proof.
  const snapshot=(await h.api('STUDENT','GET','/quy-trinh')).data.data
  const row=snapshot.items.find(item=>item.id===snapshot.dang_chon_id)
  const confirmed=await h.api('STAFF','PATCH','/'+row.id+'/quy-trinh',{su_kien:'XAC_NHAN_HOC_PHI',phien_ban:row.phien_ban,phien_ban_lua_chon:snapshot.phien_ban_lua_chon,ma_yeu_cau:crypto.randomUUID(),ngay:'2026-02-05T09:00:00+07:00',trang_thai:'DA_NOP',chung_tu_id:row.quy_trinh.hoc_phi.chung_tu_id})
  assert.equal(confirmed.status,200)
  await page.reload();await step(page,7)
  await expect(student.locator('form[aria-label="Gửi chứng từ"] input[type=file]')).toBeDisabled()
  await expect(student.locator('form[aria-label="Gửi chứng từ"] button[type], form[aria-label="Gửi chứng từ"] button.btn-primary').first()).toBeDisabled()
  await expect(student.getByRole('button',{name:'Xác nhận đã nộp học phí',exact:true})).toHaveCount(0)
  await student.locator('.journey-files summary').click()
  const download=page.waitForEvent('download');await student.getByRole('button',{name:'1. first.pdf',exact:true}).click()
  assert.equal((await download).suggestedFilename(),'first.pdf')
 }
 const s6=await step(page,6)
 await expect(s6.getByRole('button',{name:'Chọn trường chính thức',exact:true})).toHaveCount(0)
 assert.deepEqual(errors,[])
})

test('Admin edits Top through real API; public cards retain responsive 3/2/1 grid and region badges',{timeout:90000},async t=>{
 const {h,page,errors}=await setup(t)
 await page.goto(h.origin+'/__journey__/school/1?role=ADMIN')
 await page.getByLabel('Phân loại Top').selectOption('3')
 await page.getByRole('button',{name:'Lưu thay đổi',exact:true}).click()
 await expect(page).toHaveURL(/\/admin\/truong-chuong-trinh$/)
 await expect(page.locator('.school-card').filter({hasText:'Đại học thử nghiệm 1'})).toContainText('Top 3')
 await page.goto(h.origin+'/__journey__/schools')
 await expect(page.locator('.public-school-card')).toHaveCount(3)
 await expect(page.locator('.public-school-card').first().locator('.public-school-top')).toHaveText('Top 3')
 for(const [width,columns]of [[1440,3],[768,2],[390,1]]){
  await page.setViewportSize({width,height:1000})
  assert.equal(await page.locator('.public-school-grid').evaluate(e=>getComputedStyle(e).gridTemplateColumns.split(' ').length),columns)
  await expect(page.locator('.public-school-card').first().locator('.public-school-region')).toContainText('Seoul')
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1))
  await mkdir(output,{recursive:true});await page.screenshot({path:output+'public-top-'+width+'.png',fullPage:true})
 }
 assert.deepEqual(errors,[])
})

test('A form keeps its opening revision when another session uploads a newer proof',{timeout:90000},async t=>{
 const {h,page,errors,browser}=await setup(t,'invoice')
 await page.goto(h.origin+'/__journey__?role=STAFF#buoc-07')
 const card=await step(page,7)
 await event(card,'Gửi chứng từ','2026-02-04T09:00',{file:pdf('v1.pdf')})
 const form=card.getByRole('form',{name:'Xác nhận đã nộp học phí',exact:true})
 await form.locator('input[name=ngay]').fill('2026-02-05T09:00')
 const second=await h.session(browser,errors)
 assert.notEqual(second.context(),page.context())
 await second.goto(h.origin+'/__journey__?role=STUDENT#buoc-07')
 await event(await step(second,7),'Gửi chứng từ','2026-02-04T10:00',{file:pdf('v2.pdf')})
 const before=(await h.api('STAFF','GET','/quy-trinh')).data.data.items[0]
 const historyBefore=(await h.api('STAFF','GET','/1/quy-trinh/lich-su')).data.data
 await second.context().close()
 await page.bringToFront()
 // A background refresh must not silently grant the old form the new revision.
 await page.evaluate(()=>window.dispatchEvent(new Event('focus')))
 await expect(card).toContainText('File đã tải (2)')
 await expect(form).toContainText('v1.pdf')
 await form.getByRole('button',{name:'Xác nhận đã nộp học phí',exact:true}).click()
 await expect(form.getByRole('alert')).toContainText('đã thay đổi')
 assert.ok(h.requests.some(r=>r.method==='PATCH'&&r.url.endsWith('/1/quy-trinh')&&r.status===409))
 assert.deepEqual((await h.api('STAFF','GET','/quy-trinh')).data.data.items[0],before)
 assert.deepEqual((await h.api('STAFF','GET','/1/quy-trinh/lich-su')).data.data,historyBefore)
 assert.equal((await h.api('STAFF','GET','/quy-trinh')).data.data.khoa_truong,false)
 await card.getByRole('button',{name:'Tải lại dữ liệu trường',exact:true}).click()
 await event(card,'Xác nhận đã nộp học phí','2026-02-05T09:00')
 const after=(await h.api('STAFF','GET','/quy-trinh')).data.data
 assert.equal(after.khoa_truong,true)
 assert.equal(after.items[0].quy_trinh.hoc_phi.chung_tu_id,before.quy_trinh.hoc_phi.chung_tu_id)
 assert.deepEqual(after.items[0].quy_trinh.hoc_phi.files,before.quy_trinh.hoc_phi.files)
 assert.equal(after.items[0].phien_ban,before.phien_ban+1)
 assert.deepEqual(errors,[])
})

test('Interview status changes keep the saved interview date visible',{timeout:90000},async t=>{
 const {h,page,errors}=await setup(t,'submitted')
 await page.goto(h.origin+'/__journey__?role=STAFF#buoc-05')
 const card=school(await step(page,5),1)
 await event(card,'Cập nhật phỏng vấn','2026-02-02T09:00',{requirement:'CO',status:'CHO_PHONG_VAN'})
 await expect(card).toContainText('Chờ phỏng vấn')
 await event(card,'Cập nhật phỏng vấn',null,{status:'CHO_KET_QUA'})
 await expect(card).toContainText('Chờ kết quả phỏng vấn')
 const interview=(await h.api('STAFF','GET','/quy-trinh')).data.data.items[0].quy_trinh.phong_van.ngay
 await event(card,'Cập nhật phỏng vấn','2026-02-04T09:00',{status:'DAU'})
 await expect(card).toContainText('Ngày có kết quả phỏng vấn:')
 const state=(await h.api('STAFF','GET','/quy-trinh')).data.data.items[0]
 assert.equal(state.quy_trinh.phong_van.ngay,interview)
 assert.equal(state.quy_trinh.phong_van.ngay_ket_qua,'2026-02-04T02:00:00.000000Z')
 assert.equal(state.trang_thai,'DA_NOP');assert.deepEqual(errors,[])
})

test('Journey actions wait for refreshed data and block writes after refresh failure',{timeout:90000},async t=>{
 const {h,page}=await setup(t,'submitted')
 let hold=false,fail=false,release
 const gate=new Promise(resolve=>{release=resolve})
 await page.route('**/api/ho-so-du-hoc/1/dang-ky-truong/quy-trinh',async route=>{
  if(hold)await gate
  if(fail)return route.fulfill({status:503,contentType:'application/json',body:JSON.stringify({message:'Không tải được dữ liệu mới'})})
  await route.continue()
 })
 await page.goto(h.origin+'/__journey__?role=STAFF#buoc-05')
 const box=await step(page,5),card=school(box,1),button=card.getByRole('button',{name:'Cập nhật phỏng vấn',exact:true})
 const form=card.getByRole('form',{name:'Cập nhật phỏng vấn',exact:true})
 await form.getByLabel('Yêu cầu phỏng vấn').selectOption('CO')
 await form.locator('input[name=ngay]').fill('2026-02-02T09:00')
 hold=true
 await form.getByRole('button',{name:'Cập nhật phỏng vấn',exact:true}).click()
 await expect(form).toBeVisible()
 await expect(form.getByRole('button')).toBeDisabled()
 await expect(box).toContainText('Đang đồng bộ tiến độ')
 hold=false;release()
 await expect(button).toBeEnabled()
 await expect(form.getByLabel('Yêu cầu phỏng vấn')).toHaveValue('CO')
 await expect(form.locator('select[name=trang_thai]')).toHaveValue('CHO_PHONG_VAN')

 fail=true
 await page.evaluate(()=>window.dispatchEvent(new Event('focus')))
 await expect(box.getByRole('alert')).toContainText('Không tải được dữ liệu mới')
 await expect(button).toBeDisabled()
 fail=false
 await box.getByRole('button',{name:'Thử lại',exact:true}).click()
 await expect(button).toBeEnabled()
 await expect(box.getByRole('alert')).toHaveCount(0)
})


for(const role of ['ADMIN','STAFF','STUDENT'])test(role+' sees every locked form before step 03 and programmatic submit sends no writes',{timeout:90000},async t=>{
 const {h,page,errors}=await setup(t,'blocked')
 await page.goto(h.origin+'/__journey__?role='+role+'#buoc-04')
 for(let n=4;n<=13;n++){
  const box=await step(page,n)
  await expect(box.getByRole('form').first()).toBeVisible()
  await expect(box.locator(':scope > details > summary .timeline-status')).toHaveCount(0)
  await expect(box.locator('.journey-school-state')).toHaveCount(0)
  await expect(box.locator('.journey-history')).toHaveCount(0)
  for(const control of await box.locator('form input,form select,form textarea,form button').all())await expect(control).toBeDisabled()
  await box.locator('form').evaluateAll(forms=>forms.forEach(f=>f.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))))
 }
 await expect(page.locator('#buoc-04 form')).toHaveCount(3)
 await expect(page.locator('#buoc-05 form')).toHaveCount(2)
 assert.equal(h.requests.filter(r=>r.method!=='GET').length,0)
 assert.deepEqual(errors,[])
})
