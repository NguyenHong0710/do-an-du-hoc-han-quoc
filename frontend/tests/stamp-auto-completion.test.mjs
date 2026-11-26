import test from 'node:test'
import assert from 'node:assert/strict'
import { chromium, expect } from 'playwright/test'
import { mkdir, writeFile } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { batchHarness } from './support/buoc03-batch-harness.mjs'
const output=fileURLToPath(new URL('../../work/documents-translation-stamps-20261124/screenshots/',import.meta.url))

test('Admin compact stamps: existing forms, validation, automatic completion and role synchronization', {timeout:120000}, async t=>{
 const h=await batchHarness({scenario:'ready',adminPresentation:true});t.after(()=>h.close())
 const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close());await mkdir(output,{recursive:true})
 const docs=(await h.api('ADMIN','GET','')).data.data.items
 const response=await h.api('ADMIN','PATCH','/checklist',{items:docs.map(d=>({id:d.id,phien_ban_cap_nhat:d.phien_ban_cap_nhat,yeu_cau_nop:[2,4].includes(d.id)}))});assert.equal(response.status,200)
 const page=await browser.newPage({viewport:{width:1440,height:1000},timezoneId:'Asia/Ho_Chi_Minh'}),errors=[]
 page.on('pageerror',e=>errors.push(e.message));await page.route('**/*',r=>new URL(r.request().url()).origin===h.origin?r.continue():r.abort())
 await page.goto(h.origin+'/__batch__?role=ADMIN');const cards=page.getByRole('region',{name:'Tem vàng & Tem tím'})
 await expect(cards.locator('article')).toHaveCount(2);await expect(cards.getByRole('button',{name:'Cập nhật tem vàng',exact:true})).toBeEnabled()
 await expect(cards.getByRole('button',{name:'Cập nhật tem tím',exact:true})).toBeDisabled()
 await expect(cards.getByText('Chờ hoàn thành tem vàng',{exact:true})).toBeVisible()
 await expect(cards.locator('details')).toHaveCount(0);await expect(cards.getByRole('button',{name:/hoàn thiện/})).toHaveCount(0)
 async function capture(name){for(const width of [1440,820,390]){
  await page.setViewportSize({width,height:1000});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1))
  const rects=await cards.locator('article').evaluateAll(nodes=>nodes.map(n=>({top:n.offsetTop,width:n.getBoundingClientRect().width})))
  if(width===1440)assert.equal(new Set(rects.map(r=>r.top)).size,1);else assert.equal(new Set(rects.map(r=>r.top)).size,2)
  await cards.screenshot({path:output+name+'-'+width+'.png'})
 }}
 await capture('waiting')
 await cards.getByRole('button',{name:'Cập nhật tem vàng',exact:true}).click();const modal=page.getByRole('dialog')
 await modal.getByRole('combobox',{name:'Trạng thái',exact:true}).selectOption('COMPLETED')
 await modal.getByRole('button',{name:'Lưu tiến độ',exact:true}).click();await expect(modal).toBeVisible()
 await expect(modal.getByLabel('Ngày nộp *',{exact:true})).toHaveAttribute('required','')
 await modal.getByLabel('Ngày nộp *',{exact:true}).fill('2026-10-01T09:00')
 await modal.getByLabel('Ngày có kết quả *',{exact:true}).fill('2026-10-02T09:00')
 for(const width of [1440,390]) {await page.setViewportSize({width,height:1000});assert(await modal.evaluate(e=>e.scrollWidth<=e.clientWidth+1));await page.screenshot({path:output+'stamp-form-'+width+'.png'})}
 await modal.getByRole('button',{name:'Lưu tiến độ',exact:true}).click();await expect(modal).toHaveCount(0)
 await expect(cards.getByRole('button',{name:'Cập nhật tem tím',exact:true})).toBeEnabled()
 await expect(cards.locator('article').first()).toContainText('Đã có kết quả hợp lệ');await expect(cards.locator('article').first()).toContainText('2/10/2026')
 let wf=(await h.api('ADMIN','GET','/quy-trinh-buoc-03')).data.data;assert.equal(wf.hoan_thanh,false)
 await capture('yellow-complete')
 await cards.getByRole('button',{name:'Cập nhật tem tím',exact:true}).click()
 await modal.getByRole('combobox',{name:'Trạng thái',exact:true}).selectOption('COMPLETED')
 await modal.getByLabel('Ngày nộp *',{exact:true}).fill('2026-10-03T09:00');await modal.getByLabel('Ngày có kết quả *',{exact:true}).fill('2026-10-04T09:00')
 await modal.getByRole('button',{name:'Lưu tiến độ',exact:true}).click();await expect(modal).toHaveCount(0)
 await expect(cards.locator('.hp-auto-completion')).toHaveCount(0);await expect(cards.locator('article[data-state=COMPLETED]')).toHaveCount(2)
 await capture('auto-complete')
 for(const role of ['ADMIN','STAFF','STUDENT']){
  wf=(await h.api(role,'GET','/quy-trinh-buoc-03')).data.data;assert.equal(wf.hoan_thanh,true)
  const timeline=await h.timeline(role),b03=timeline.items.find(n=>n.ma_giai_doan==='CHUAN_BI_XU_LY_GIAY_TO');assert.equal(b03.trang_thai_hieu_luc,'COMPLETED');assert.equal(b03.buoc_con.find(n=>n.ma_giai_doan==='HOAN_THIEN_HO_SO').can_cap_nhat,false)
 }
 assert.equal(h.requests.filter(r=>r.method==='PATCH'&&r.url.endsWith('/tien-do/117')).length,0)
 assert.equal(h.requests.filter(r=>r.method==='PATCH'&&/\/tien-do\/(115|116)$/.test(r.url)).length,2)
 assert.deepEqual(errors,[]);await writeFile(output+'../browser-results.json',JSON.stringify({passed:true,errors,requests:h.requests},null,2))
})
