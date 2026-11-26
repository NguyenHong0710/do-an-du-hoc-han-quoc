import test from 'node:test'
import assert from 'node:assert/strict'
import { chromium, expect } from 'playwright/test'
import { mkdir, readFile } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
const output=fileURLToPath(new URL('../../work/manager-document-upload/screenshots/',import.meta.url))
import { batchHarness } from './support/buoc03-batch-harness.mjs'
const pdf=name=>({name,mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4\nTest manager upload')})
const drawer=page=>page.getByRole('dialog')
for(const role of ['ADMIN','STAFF'])test(role+': uploads in file detail preserve versions and show pending files without navigation',{timeout:120000},async t=>{
 const h=await batchHarness();t.after(()=>h.close())
 const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
 const page=await browser.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message))
 await page.route('**/*',route=>new URL(route.request().url()).origin===h.origin?route.continue():route.abort())
 await page.goto(h.origin+'/__batch__?role='+role)
 await page.locator('[data-document-id="1"]').getByRole('button',{name:'Mở CCCD',exact:true}).click()
 await expect(drawer(page)).toContainText('Chưa nộp')
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:1000})
  await expect(drawer(page).getByRole('button',{name:'Tải file lên',exact:true})).toBeEnabled()
  assert.ok(await drawer(page).evaluate(el=>el.scrollWidth<=el.clientWidth+1))
 }
 await drawer(page).getByRole('button',{name:'Tải file lên',exact:true}).click()
 await page.locator('#gt-file-1').setInputFiles({name:'invalid.pdf',mimeType:'application/pdf',buffer:Buffer.from('not a PDF')})
 await drawer(page).getByRole('button',{name:'Tải lên',exact:true}).click()
 await expect(drawer(page).getByRole('alert')).toContainText(/PDF|nội dung/)
 await drawer(page).getByRole('button',{name:'Bỏ trang 1',exact:true}).click()
 await page.locator('#gt-file-1').setInputFiles([pdf('page-1.pdf'),pdf('page-2.pdf')])
 await expect(drawer(page)).toContainText('page-1.pdf')
 await expect(drawer(page)).toContainText('page-2.pdf')
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:1000})
  assert.ok(await drawer(page).evaluate(el=>el.scrollWidth<=el.clientWidth+1))
  await mkdir(output,{recursive:true})
  await page.screenshot({path:output+role+'-'+width+'.png'})
 }
 await page.evaluate(()=>{window.uploadTestMarker='same-page'})
 await drawer(page).locator('form').evaluate(form=>{form.requestSubmit();form.requestSubmit()})
 await expect(drawer(page)).toContainText('Phiên bản 1 · 2 file · Chờ duyệt')
 await expect(drawer(page).getByRole('status')).toContainText('Đã tải phiên bản mới')
 await expect(drawer(page).getByRole('button',{name:'Tải file lên',exact:true})).toBeEnabled()
 assert.equal(await page.evaluate(()=>window.uploadTestMarker),'same-page')
 assert.equal(h.requests.filter(r=>r.method==='POST'&&r.url.endsWith('/1/phien-ban')&&r.status===201).length,1)
 await drawer(page).getByRole('tab',{name:'Lịch sử',exact:true}).click()
 await expect(drawer(page)).toContainText('Bộ scan 1 · Chờ duyệt')
 await drawer(page).getByRole('button',{name:'Đóng chi tiết',exact:true}).click()
 const current=(await h.api(role,'GET','/1')).data.data
 assert.equal((await h.api(role,'PATCH','/duyet-theo-lo',{items:[{id:1,phien_ban_cap_nhat:current.phien_ban_cap_nhat,phien_ban_giay_to_id:current.phien_ban_hien_tai.id,thao_tac:'DUYET',noi_dung:'Scan hợp lệ',so_ban_can_nop:1,huong_dan_nop:'Bản gốc'}]})).status,200)
 await page.reload()
 await page.locator('[data-document-id="1"]').getByRole('button',{name:'Mở CCCD',exact:true}).click()
 await drawer(page).getByRole('button',{name:'Tải file lên',exact:true}).click()
 await page.locator('#gt-file-1').setInputFiles(pdf('additional.pdf'))
 await drawer(page).getByRole('button',{name:'Tải lên',exact:true}).click()
 await expect(drawer(page)).toContainText('Phiên bản 2 · 1 file · Chờ duyệt')
 await drawer(page).getByRole('tab',{name:'Lịch sử',exact:true}).click()
 await expect(drawer(page)).toContainText('Bộ scan 1 · Chấp nhận')
 await expect(drawer(page)).toContainText('Bộ scan 2 · Chờ duyệt')
 await page.goto(h.origin+'/__batch__?role=STUDENT')
 await page.locator('[data-document-id="1"]').getByRole('button',{name:'Mở CCCD',exact:true}).click()
 await expect(drawer(page)).toContainText('Phiên bản 2 · 1 file · Chờ duyệt')
 await expect(drawer(page).getByTitle('additional.pdf',{exact:true})).toBeVisible()
 await expect(drawer(page).getByRole('button',{name:'Xem file',exact:true})).toBeVisible()
 await expect(drawer(page).getByRole('button',{name:'Tải file lên',exact:true})).toHaveCount(0)
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:1000})
  assert.ok(await drawer(page).evaluate(el=>el.scrollWidth<=el.clientWidth+1))
  await page.screenshot({path:output+role+'-student-synced-'+width+'.png'})
 }
 const downloaded=page.waitForEvent('download')
 await drawer(page).getByRole('button',{name:'Tải file',exact:true}).click()
 const newFile=await downloaded
 assert.equal(newFile.suggestedFilename(),'additional.pdf')
 assert.deepEqual(await readFile(await newFile.path()),pdf('additional.pdf').buffer)
 await drawer(page).getByRole('tab',{name:'Lịch sử',exact:true}).click()
 await expect(drawer(page)).toContainText('Bộ scan 1 · Chấp nhận')
 const oldVersion=drawer(page).locator('.dk-history > li').filter({hasText:'Bộ scan 1 · Chấp nhận'})
 for(const [index,name]of ['page-1.pdf','page-2.pdf'].entries()){
  const pending=page.waitForEvent('download')
  await oldVersion.getByRole('button',{name:'Tải file',exact:true}).nth(index).click()
  const oldFile=await pending
  assert.equal(oldFile.suggestedFilename(),name)
  assert.deepEqual(await readFile(await oldFile.path()),pdf(name).buffer)
 }
 assert.deepEqual(errors,[])
})
test('completed passport stays locked for managers',{timeout:60000},async t=>{
 const h=await batchHarness({scenario:'mixed'});t.after(()=>h.close())
 const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
 const page=await browser.newPage();await page.route('**/*',r=>new URL(r.request().url()).origin===h.origin?r.continue():r.abort())
 for(const role of ['ADMIN','STAFF']){
  await page.goto(h.origin+'/__batch__?role='+role)
  await page.locator('[data-document-id="5"]').getByRole('button',{name:'Mở Hộ chiếu',exact:true}).click()
  await expect(drawer(page)).toContainText('Giấy tờ đã hoàn thành')
  await expect(drawer(page).getByRole('button',{name:'Tải file lên',exact:true})).toHaveCount(0)
 }
})


for(const role of ['ADMIN','STAFF'])for(const scenario of ['stale','refresh-failed']){
 test(role+': '+scenario+' blocks retries and recovers by reloading',{timeout:90000},async t=>{
  const h=await batchHarness();t.after(()=>h.close())
  const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  const page=await browser.newPage({viewport:{width:390,height:844}}),errors=[]
  page.on('pageerror',e=>errors.push(e.message))
  await page.route('**/*',r=>new URL(r.request().url()).origin===h.origin?r.continue():r.abort())
  await page.goto(h.origin+'/__batch__?role='+role)
  const open=()=>page.locator('[data-document-id="1"]').getByRole('button',{name:'Mở CCCD',exact:true}).click()
  await open()
  await drawer(page).getByRole('button',{name:'Tải file lên',exact:true}).click()
  await page.locator('#gt-file-1').setInputFiles(pdf('recovery.pdf'))
  const refreshPattern='**/api/ho-so-du-hoc/1/giay-to?*'
  if(scenario==='stale'){
   const competing=await browser.newPage()
   await competing.route('**/*',r=>new URL(r.request().url()).origin===h.origin?r.continue():r.abort())
   await competing.goto(h.origin+'/__batch__?role='+role)
   await competing.locator('[data-document-id="1"]').getByRole('button',{name:'Mở CCCD',exact:true}).click()
   await drawer(competing).getByRole('button',{name:'Tải file lên',exact:true}).click()
   await competing.locator('#gt-file-1').setInputFiles(pdf('competing.pdf'))
   await drawer(competing).getByRole('button',{name:'Tải lên',exact:true}).click()
   await expect(drawer(competing)).toContainText('Phiên bản 1 · 1 file · Chờ duyệt')
   await competing.close()
   assert.ok((await h.api(role,'GET','/1')).data.data.phien_ban_cap_nhat>0)
  }else{
   await page.route(refreshPattern,r=>r.fulfill({status:503,json:{message:'Simulated refresh failure'}}))
  }
  await drawer(page).getByRole('button',{name:'Tải lên',exact:true}).click()
  if(scenario==='stale'){
   await expect(drawer(page).getByRole('button',{name:'Tải lên',exact:true})).toBeDisabled()
   await expect(drawer(page).getByText(/Giấy tờ đã thay đổi/)).toBeVisible()
  }else{
   await expect(drawer(page).getByText(/File đã được lưu nhưng chưa tải được dữ liệu mới/)).toBeVisible()
   await expect(drawer(page).locator('form')).toHaveCount(0)
   await page.unroute(refreshPattern)
  }
  const versions=(await h.api('STUDENT','GET','/1/phien-ban')).data.data.items
  assert.equal(versions.length,1)
  assert.equal(h.requests.filter(r=>r.method==='POST'&&r.url.endsWith('/1/phien-ban')).length,scenario==='stale'?2:1)
  if(scenario==='stale')page.once('dialog',dialog=>dialog.accept())
  await drawer(page).getByRole('button',{name:'Tải lại giấy tờ',exact:true}).click()
  await expect(drawer(page)).toHaveCount(0)
  await open()
  await expect(drawer(page).getByRole('button',{name:'Tải file lên',exact:true})).toBeEnabled()
  if(scenario==='stale'){
   await drawer(page).getByRole('button',{name:'Tải file lên',exact:true}).click()
   await page.locator('#gt-file-1').setInputFiles(pdf('recovery.pdf'))
   await drawer(page).getByRole('button',{name:'Tải lên',exact:true}).click()
  }
  const expected=scenario==='stale'?2:1
  await expect(drawer(page)).toContainText('Phiên bản '+expected+' · 1 file · Chờ duyệt')
  assert.equal((await h.api('STUDENT','GET','/1/phien-ban')).data.data.items.length,expected)
  assert.deepEqual(errors,[])
 })
}
