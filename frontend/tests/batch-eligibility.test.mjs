import test from 'node:test'
import assert from 'node:assert/strict'
import { chromium, expect } from 'playwright/test'
import { mkdir } from 'node:fs/promises'
import { batchHarness } from './support/buoc03-batch-harness.mjs'
import { canReceive, canReview } from '../src/pages/documents/documentBatch.js'
const row=(page,id)=>page.locator('[data-document-id="'+id+'"]')
const dialog=page=>page.getByRole('dialog')
const batch=page=>page.getByRole('region',{name:'Thao tác giấy tờ đã chọn'})
test('receipt eligibility preserves scan review and validity confirmation',()=>{
 const paper={scan_da_duyet:true,da_yeu_cau_ban_giay:true,so_ban_can_nop:4,du_ban:true,ban_giay_hop_le:true}
 assert.equal(canReceive({tiep_nhan:paper}),false)
 assert.equal(canReceive({tiep_nhan:{...paper,du_ban:false}}),true)
 assert.equal(canReceive({tiep_nhan:{...paper,ban_giay_hop_le:false}}),true)
 assert.equal(canReceive({tiep_nhan:{...paper,so_ban_can_nop:0,ban_giay_hop_le:false}}),false)
 assert.equal(canReview({tiep_nhan:paper,trang_thai:'SUBMITTED',phien_ban_hien_tai:{trang_thai_duyet:'CHO_DUYET'}}),true)
})
for(const role of ['ADMIN','STAFF']) test(role+': mixed selection submits only eligible documents at desktop and mobile',{timeout:120000},async t=>{
 const h=await batchHarness({scenario:'mixed'});t.after(()=>h.close())
 const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
 const page=await browser.newPage(),errors=[],writes=[]
 page.on('pageerror',error=>errors.push(error.message))
 await page.route('**/*',route=>{const req=route.request();if(new URL(req.url()).origin!==h.origin)return route.abort();if(req.method()==='PATCH')writes.push({url:req.url(),body:req.postDataJSON()});return route.continue()})
 await page.goto(h.origin+'/__batch__?role='+role)
 await expect(row(page,1)).toContainText('Đã nhận đủ bản giấy')
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:1000})
  for(const id of [1,2,5])await expect(row(page,id).getByRole('checkbox')).toBeDisabled()
  await expect(row(page,5)).toContainText('Hoàn thành')
  for(const id of [3,4])await expect(row(page,id).getByRole('checkbox')).toBeEnabled()
  if(width===1440) await page.getByRole('checkbox',{name:'Chọn tất cả giấy tờ có thể thao tác đang hiển thị'}).check()
  else for(const id of [3,4]) await row(page,id).getByRole('checkbox').check()
  await expect(batch(page)).toContainText('Đã chọn 2 giấy tờ')
  await batch(page).getByRole('button',{name:'Xác nhận nhận bản giấy',exact:true}).click()
  await expect(dialog(page).getByRole('heading',{name:'Bằng tốt nghiệp',exact:true})).toBeVisible()
  await expect(dialog(page).getByRole('heading',{name:'Giấy khai sinh',exact:true})).toHaveCount(0)
  await expect(dialog(page)).toContainText('Chỉ xử lý 1/2 giấy tờ')
  assert.ok(await dialog(page).evaluate(el=>el.scrollWidth<=el.clientWidth+1))
  await mkdir('../work/ui-b03-student-fixes/screenshots',{recursive:true})
  await page.screenshot({path:'../work/ui-b03-student-fixes/screenshots/'+role+'-'+width+'.png',fullPage:true})
  await dialog(page).getByRole('button',{name:'Đóng chi tiết',exact:true}).click()
  await batch(page).getByRole('button',{name:'Duyệt file hợp lệ',exact:true}).click()
  await expect(dialog(page).getByRole('heading',{name:'Giấy khai sinh',exact:true})).toBeVisible()
  await expect(dialog(page).getByRole('heading',{name:'Bằng tốt nghiệp',exact:true})).toHaveCount(0)
  await dialog(page).getByRole('button',{name:'Đóng chi tiết',exact:true}).click()
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1))
 }
 await batch(page).getByRole('button',{name:'Xác nhận nhận bản giấy',exact:true}).click()
 await dialog(page).getByLabel('Loại bản · Bằng tốt nghiệp · 1',{exact:true}).selectOption('BAN_GOC')
 await dialog(page).getByLabel('Tổng đã nhận · Bằng tốt nghiệp · 1',{exact:true}).fill('1')
 await dialog(page).getByLabel('Bản giấy đã nhận hợp lệ · Bằng tốt nghiệp',{exact:true}).check()
 await dialog(page).getByRole('button',{name:'Lưu kết quả 1 giấy tờ',exact:true}).click()
 await expect(dialog(page)).toHaveCount(0)
 await expect(row(page,4).getByRole('checkbox')).toBeDisabled()
 assert.deepEqual(writes.find(w=>w.url.endsWith('/nhan-ban-theo-lo')).body.items.map(i=>i.id),[4])
 await row(page,3).getByRole('checkbox').check()
 await expect(batch(page).getByRole('button',{name:'Xác nhận nhận bản giấy',exact:true})).toHaveCount(0)
 await expect(batch(page)).toContainText('Tiếp nhận bản giấy: 0/1')
 await batch(page).getByRole('button',{name:'Duyệt file hợp lệ',exact:true}).click()
 await dialog(page).getByRole('button',{name:'Lưu kết quả 1 giấy tờ',exact:true}).click()
 await expect(dialog(page)).toHaveCount(0)
 assert.deepEqual(writes.find(w=>w.url.endsWith('/duyet-theo-lo')).body.items.map(i=>i.id),[3])
 await page.goto(h.origin+'/__batch__?role=STUDENT')
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:1000})
  for(const id of [1,2,3,4,5])await expect(row(page,id).getByRole('checkbox')).toBeDisabled()
  await row(page,6).getByRole('checkbox').check()
  await expect(batch(page).getByRole('button',{name:'Tải file đã chọn',exact:true})).toBeVisible()
  await expect(page.getByRole('button',{name:'Xác nhận nhận bản giấy',exact:true})).toHaveCount(0)
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1))
 }
 assert.deepEqual(errors,[])
 assert.ok(h.requests.every(r=>r.status<400),JSON.stringify(h.requests.filter(r=>r.status>=400)))
})
