import test from 'node:test'
import assert from 'node:assert/strict'
import { chromium, expect } from 'playwright/test'
import { mkdir } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { journeyHarness } from './support/school-journey-harness.mjs'

const output=fileURLToPath(new URL('../../work/dossier-stage-content-20261124/screenshots/',import.meta.url))
const pdf=name=>({name,mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4\nSchool tuition proof')})
async function setup(t,scenario='') {
 const h=await journeyHarness({scenario,adminDetail:true});t.after(()=>h.close())
 const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
 const errors=[],page=await h.session(browser,errors)
 // The journey SQLite fixture does not install supplemental-paper tables from the separate Documents tab.
 await page.route('**/api/ho-so-du-hoc/1/giay-to-bo-sung?*',route=>route.fulfill({json:{data:{items:[],can_tao:false,pagination:{current_page:1,last_page:1,total:0}}}}))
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

test('Admin content: full 04–13 workflow, drafts, preview and responsive',{timeout:120000},async t=>{
 const {h,page,errors}=await setup(t)
 await page.goto(h.origin+'/__journey__/1?role=ADMIN#buoc-04')
 const s4=await step(page,4)
 await expect(s4.locator('.journey-history')).toHaveCount(0)
 const second=school(s4,2).getByRole('form',{name:'Ghi nhận đã nộp',exact:true,includeHidden:true})
 await second.getByLabel('Ngày nộp thực tế').fill('2026-02-02T09:00')
 const first=school(s4,1).getByRole('form',{name:'Ghi nhận đã nộp',exact:true,includeHidden:true})
 await first.getByLabel('Ngày nộp thực tế').fill('2026-02-01T09:00')
 await page.waitForLoadState('networkidle')
 const beforeToggle=h.requests.filter(r=>r.url.endsWith('/dang-ky-truong/quy-trinh')).length
 await s4.locator(':scope > details > summary').click();await s4.locator(':scope > details > summary').click()
 await expect(second.getByLabel('Ngày nộp thực tế')).toHaveValue('2026-02-02T09:00');assert.equal(h.requests.filter(r=>r.url.endsWith('/dang-ky-truong/quy-trinh')).length,beforeToggle)
 await screenshots(page,'admin-submission')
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
 await screenshots(page,'admin-interview')
 await event(school(s5,2),'Kết quả tuyển sinh','2026-02-02T12:00',{status:'DAU'})
 const s6=await step(page,6)
 await event(school(s6,2),'Ghi nhận Invoice','2026-02-03T09:00')
 const s7=await step(page,7)
 await s7.getByLabel('Trường đóng học phí',{exact:true}).selectOption('2')
 await s7.getByRole('button',{name:'Lưu lựa chọn trường',exact:true}).click()
 await expect(s7).toContainText('Đang chọn đóng học phí')
 await screenshots(page,'admin-tuition')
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
 await screenshots(page,'admin-complete')
 const result=(await h.api('ADMIN','GET','/quy-trinh')).data.data
 assert.equal(result.chinh_thuc_id,2)
 assert.equal(result.items[1].quy_trinh.nop_visa.lan,2)
 assert.equal(result.items[2].ngay_nop,null)
 assert.deepEqual(errors,[])
 assert.ok(!h.requests.some(r=>r.status>=500),JSON.stringify(h.requests.filter(r=>r.status>=500)))
})


test('Admin locked previews, five paper steps, history modal, no writes or toggle refetch',{timeout:120000},async t=>{
 const {h,page,errors}=await setup(t,'blocked')
 await page.goto(h.origin+'/__journey__/1?role=ADMIN#buoc-04')
 for(let n=4;n<=13;n++){
  const box=await step(page,n)
  await expect(box.locator('.hp-stage-condition').first()).toBeVisible()
  await expect(box.locator('form').first()).toBeHidden()
  for(const summary of await box.locator('.hp-stage-preview > summary:not([hidden])').all())await summary.click()
  for(const control of await box.locator('form input,form select,form textarea,form button').all())await expect(control).toBeDisabled()
  await page.waitForLoadState('networkidle')
  const count=h.requests.filter(r=>r.url.endsWith('/dang-ky-truong/quy-trinh')).length
  await box.locator(':scope > details > summary').click();await box.locator(':scope > details > summary').click()
  assert.equal(h.requests.filter(r=>r.url.endsWith('/dang-ky-truong/quy-trinh')).length,count)
  await box.locator('form').evaluateAll(forms=>forms.forEach(f=>f.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))))
  for(const width of [1440,820,390]){await page.setViewportSize({width,height:1000});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Expanded overflow '+n+' '+width)}
 }
 assert.equal(h.requests.filter(r=>r.method!=='GET').length,0)
 await screenshots(page,'admin-locked-preview')
 const step3=page.locator('.dossier-timeline > .timeline-list > li').nth(2)
 await step3.locator(':scope > details > summary').click()
 await expect(step3.locator('.b03-stage-line')).toHaveCount(5)
 await step3.getByRole('link',{name:'Xử lý giấy tờ',exact:true}).click()
 await expect(page.getByRole('tab',{name:'Giấy tờ',exact:true})).toHaveAttribute('aria-selected','true')
 await page.getByRole('tab',{name:'Tiến độ',exact:true}).click()
 const step2=page.locator('#buoc-02');await step2.locator(':scope > details > summary').click()
 await expect(step2.locator('.b02-list > li')).toHaveCount(3)
 const search=step2.getByLabel('Tìm trường hoặc chương trình');await search.fill('Bản nháp giữ nguyên')
 await step2.locator(':scope > details > summary').click();await step2.locator(':scope > details > summary').click();await expect(search).toHaveValue('Bản nháp giữ nguyên')
 await screenshots(page,'admin-school-choices')
 await step2.getByRole('button',{name:'Xem lịch sử',exact:true}).click()
 const dialog=page.getByRole('dialog');await expect(dialog).toBeVisible();await expect(dialog.locator('[role=status]')).toHaveCount(0)
 for(const width of [1440,820,390]){await page.setViewportSize({width,height:1000});assert(await dialog.evaluate(el=>el.getBoundingClientRect().height<=innerHeight*.85+1));assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));await page.screenshot({path:output+'/admin-history-'+width+'.png'})}
 await dialog.getByRole('button',{name:'Đóng chi tiết'}).click();await expect(dialog).toHaveCount(0);await expect(step2.getByRole('button',{name:'Xem lịch sử',exact:true})).toBeFocused()
 await expect(page.locator('.journey-loading')).toHaveCount(0)
 assert.deepEqual(errors,[]);assert.equal(h.requests.filter(r=>r.method!=='GET').length,0)
})

test('Admin tuition selector accessibility',{timeout:60000},async t=>{
 const {h,page}=await setup(t,'invoice');await page.goto(h.origin+'/__journey__/1?role=ADMIN#buoc-07');const box=await step(page,7)
 await expect(box.getByLabel('Trường đóng học phí',{exact:true})).toHaveCount(1)
})

test('Admin activity history preserves actor and before/after, colors and body-only scroll',{timeout:60000},async t=>{
 const {h,page,errors}=await setup(t)
 await page.route('**/buoc-02/lich-su?*',route=>route.fulfill({json:{data:{items:Array.from({length:20},(_,i)=>({id:i+1,su_kien:['B02_DUYET','B02_LUU','B02_GUI_DUYET','B02_TU_CHOI'][i%4],nguoi_thuc_hien:'Nhân viên kiểm thử',created_at:'2026-02-01T09:00:00Z',truoc:{items:[{id:1,thu_tu_uu_tien:2,trang_thai_phe_duyet:'CHO_DUYET',phan_hoi_phe_duyet:'Phản hồi cũ'}]},sau:{items:[{id:1,thu_tu_uu_tien:1,trang_thai_phe_duyet:'DA_DUYET',phan_hoi_phe_duyet:'Phản hồi mới'}]},ly_do:'Đối chiếu lựa chọn'})),pagination:{current_page:1,last_page:1,total:20}}}}))
 await page.goto(h.origin+'/__journey__/1?role=ADMIN#buoc-02');await page.getByRole('button',{name:'Xem lịch sử',exact:true}).click()
 const dialog=page.getByRole('dialog'),items=dialog.locator('.hp-activity');await expect(items).toHaveCount(20);await expect(items.first()).toContainText('Nhân viên kiểm thử');await expect(items.first()).toContainText('Thứ tự 2 → 1');await expect(items.first()).toContainText('Phản hồi cũ → Phản hồi mới')
 for(const width of [1440,820,390]){await page.setViewportSize({width,height:1000});const top=await dialog.locator('header').boundingBox();await dialog.locator('.school-dialog-body').evaluate(el=>el.scrollTop=el.scrollHeight);const after=await dialog.locator('header').boundingBox();assert.equal(top.y,after.y);assert(await dialog.evaluate(el=>el.getBoundingClientRect().height<=innerHeight*.85+1));await dialog.locator('.school-dialog-body').evaluate(el=>el.scrollTop=0);await page.screenshot({path:output+'/admin-activity-history-'+width+'.png'})}
 const colors=await items.locator('.hp-activity-icon').evaluateAll(nodes=>nodes.slice(0,4).map(e=>getComputedStyle(e).color));assert.deepEqual(colors,['rgb(21, 128, 61)','rgb(36, 107, 152)','rgb(151, 91, 19)','rgb(185, 28, 28)'])
 await page.keyboard.press('Escape');await expect(dialog).toHaveCount(0);await expect(page.getByRole('button',{name:'Xem lịch sử',exact:true})).toBeFocused();assert.deepEqual(errors,[])
})

test('Admin preserves selected upload on collapse and distinguishes read-only from not applicable',{timeout:60000},async t=>{
 const {h,page,errors}=await setup(t,'invoice')
 await page.route('**/dang-ky-truong/quy-trinh',async route=>{const response=await route.fetch(),body=await response.json();body.data.can_cap_nhat=false;body.data.buoc.NHAN_VISA={trang_thai:'NOT_APPLICABLE',nhan:'Không áp dụng'};await route.fulfill({response,json:body})})
 await page.goto(h.origin+'/__journey__/1?role=ADMIN#buoc-07');const s7=await step(page,7),file=s7.locator('form[aria-label="Gửi chứng từ"] input[type=file]')
 await file.setInputFiles(pdf('draft-proof.pdf'));await s7.locator(':scope > details > summary').click();await s7.locator(':scope > details > summary').click();assert.equal(await file.evaluate(el=>el.files[0]?.name),'draft-proof.pdf')
 const s4=await step(page,4);await expect(s4.locator('.hp-stage-condition').filter({hasText:'Chỉ xem'}).first()).toBeVisible()
 const s11=await step(page,11);await expect(s11.locator('.hp-stage-condition')).toContainText('Không áp dụng');await expect(s11.locator('form')).toBeHidden();await s11.getByText('Xem trước biểu mẫu',{exact:true}).click();for(const control of await s11.locator('form input,form button').all())await expect(control).toBeDisabled()
 assert.equal(h.requests.filter(r=>r.method!=='GET').length,0);assert.deepEqual(errors,[])
})
