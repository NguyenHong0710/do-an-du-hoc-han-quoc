import assert from 'node:assert/strict'
import { test } from 'node:test'
import { mkdir } from 'node:fs/promises'
import { chromium, expect } from 'playwright/test'
import { buoc02Harness } from './support/buoc02-harness.mjs'
const localInput = value => new Date(new Date(value).getTime()+7*60*60*1000).toISOString().slice(0,16)
async function fillDate(row,value) {
  const [date,time]=localInput(value).split('T')
  await row.locator('input[type="date"]').fill(date)
  await row.getByLabel('Giờ thực tế').fill(time)
}

test('B04 simple: real API, five independent schools, four statuses and all roles at 390/1440', {timeout:120000},async t=>{
  const h=await buoc02Harness({scenario:'dated-status',appRoutes:true});t.after(()=>h.close())
  const submitted=new Date(new Date(h.now).getTime()-3*86400000).toISOString()
  const passed=new Date(new Date(h.now).getTime()-2*86400000).toISOString()
  const failed=new Date(new Date(h.now).getTime()-86400000).toISOString()
  const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  const errors=[],pages={}
  await mkdir('../audits/buoc04-dates-20261028/browser',{recursive:true})
  for(const role of ['ADMIN','STAFF','STUDENT']) {
    const context=await browser.newContext({viewport:{width:1440,height:1000},timezoneId:'Asia/Ho_Chi_Minh'})
    await context.route('**/*',r=>new URL(r.request().url()).origin===h.origin?r.continue():r.abort())
    const page=await context.newPage();pages[role]=page;page.on('pageerror',e=>errors.push(e.message))
    const path=role==='ADMIN'?'admin/ho-so/1':`${role==='STAFF'?'staff':'hoc-sinh'}/ho-so/1/tien-do`
    await page.goto(`${h.origin}/__b02__/${path}?role=${role}#buoc-04`)
    const panel=page.locator('#nop-ho-so-truong'),table=panel.getByRole('table')
    await expect(table.locator('tbody tr')).toHaveCount(5)
    await expect(table.locator('.b04-status')).toHaveText(Array(5).fill('Chưa nộp'))
    await expect(table.locator('.b04-order')).toHaveText(['Ưu tiên 1','Ưu tiên 2','Ưu tiên 3','Ưu tiên 4','Ưu tiên 5'])
    await expect(panel.locator('.admission-schedule,input[type="date"],.b04-metrics')).toHaveCount(0)
    await expect(table.getByRole('button',{name:'Chi tiết',exact:true})).toHaveCount(0)
    if(role==='STUDENT')await expect(table.getByRole('combobox')).toHaveCount(0)
    else {
      await expect(table.getByRole('combobox')).toHaveCount(5)
      assert.deepEqual(await table.getByRole('combobox').first().locator('option').allTextContents(),['Chưa nộp','Đã nộp','Đã đậu','Trượt'])
      await table.getByRole('combobox').first().selectOption('DA_NOP')
      await expect(table.getByLabel('Ngày nộp thực tế')).toHaveValue('')
    }
    for(const width of [1440,390]) {
      await page.setViewportSize({width,height:1000})
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1))
      await panel.screenshot({path:`../audits/buoc04-dates-20261028/browser/${role}-${width}-input.png`})
    }
  }
  async function update(page,id,status,label,date=submitted) {
    const row=page.locator(`[data-registration-id="${id}"]`)
    await row.getByRole('combobox').selectOption(status)
    await expect(row.locator('input[type="date"]')).toHaveValue('')
    await expect(row.getByLabel('Giờ thực tế')).toHaveValue('')
    await fillDate(row,date)
    await row.getByRole('button',{name:'Cập nhật',exact:true}).click()
    await expect(row.locator('.b04-status')).toHaveText(label)
  }
  // Reverse priority, including future/expired admission windows: each update is independent.
  for(const id of [5,4,3,2,1]) {
    await update(pages.STAFF,id,'DA_NOP','Đã nộp')
    const items=(await h.api('ADMIN','GET','/ho-so-du-hoc/1/dang-ky-truong?buoc_04=1')).data.data.items
    assert.equal(items.filter(r=>r.trang_thai==='DA_NOP').length,6-id)
  }
  await pages.ADMIN.reload();await update(pages.ADMIN,2,'DAU','Đã đậu',passed)
  await pages.STAFF.reload()
  const draft=pages.STAFF.locator('[data-registration-id="4"]')
  await draft.getByRole('combobox').selectOption('DAU')
  await fillDate(draft,passed)
  await draft.getByRole('combobox').selectOption('TRUOT')
  await expect(draft.getByLabel('Ngày trượt')).toHaveValue('')
  await expect(draft.getByLabel('Giờ thực tế')).toHaveValue('')
  await fillDate(draft,new Date(new Date(submitted).getTime()-60000))
  await draft.getByRole('button',{name:'Cập nhật',exact:true}).click()
  await expect(draft.getByRole('alert')).toHaveText('Ngày kết quả không được trước ngày nộp.')
  await fillDate(draft,failed)
  await draft.getByRole('button',{name:'Cập nhật',exact:true}).click()
  await expect(draft.locator('.b04-status')).toHaveText('Trượt')
  for(const [role,page] of Object.entries(pages)) {
    await page.reload()
    await expect(page.locator('.b04-status')).toHaveText(['Đã nộp','Đã đậu','Đã nộp','Trượt','Đã nộp'])
    const items=(await h.api(role,'GET','/ho-so-du-hoc/1/dang-ky-truong?buoc_04=1')).data.data.items
    assert.ok(items.every(r=>new Date(r.ngay_nop).getTime()===new Date(submitted).getTime()))
    for(const [id,date,status] of [[2,passed,'Ngày đậu'],[4,failed,'Ngày trượt']]) {
      assert.equal(new Date(items.find(r=>r.id===id).ngay_ket_qua).getTime(),new Date(date).getTime())
      const cell=page.locator(`[data-registration-id="${id}"] td[data-label="${status}"]`)
      await expect(cell.locator('time')).toHaveAttribute('datetime',items.find(r=>r.id===id).ngay_ket_qua)
      await expect(cell.locator('time')).not.toHaveText('—')
    }
    for(const width of [1440,390]) {
      await page.setViewportSize({width,height:1000})
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1))
      const resultLabel=page.locator('[data-registration-id="2"] .b04-result-label')
      if(width===390) await expect(resultLabel).toBeHidden()
      else await expect(resultLabel).toBeVisible()
      await page.locator('#nop-ho-so-truong').screenshot({path:`../audits/buoc04-dates-20261028/browser/${role}-${width}-saved.png`})
    }
  }
  assert.equal(h.requests.filter(r=>r.method==='PATCH'&&r.url.endsWith('/ghi-nhan')).length,7)
  assert.deepEqual(errors,[])
})

test('B04 simple: stale/API failure blocks resubmit and reload restores a verified state', {timeout:60000},async t=>{
  const h=await buoc02Harness({scenario:'compact'});t.after(()=>h.close())
  const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  const page=await browser.newPage({viewport:{width:390,height:1000},timezoneId:'Asia/Ho_Chi_Minh'})
  await page.route('**/*',r=>new URL(r.request().url()).origin===h.origin?r.continue():r.abort())
  await page.goto(`${h.origin}/__b02__/staff/ho-so/1/tien-do?role=STAFF#buoc-04`)
  const panel=page.locator('#nop-ho-so-truong'),row=panel.locator('[data-registration-id="1"]')
  await expect(panel.locator('tbody tr')).toHaveCount(4)
  await expect(panel.locator('[data-registration-id="4"]')).toHaveCount(0)
  await expect(panel.locator('[data-registration-id="5"]')).toContainText('Đã đậu')
  const previous=(await h.api('STAFF','GET','/ho-so-du-hoc/1/dang-ky-truong/5')).data.data
  for(const status of [409,503]) {
    let writes=0
    const match='**/api/ho-so-du-hoc/1/dang-ky-truong/1/ghi-nhan'
    await page.route(match,r=>{writes++;return r.fulfill({status,contentType:'application/json',body:JSON.stringify({message:'Lỗi thử nghiệm; tải lại danh sách.'})})})
    await row.getByRole('combobox').selectOption('DA_NOP')
    await fillDate(row,h.now)
    await row.getByRole('button',{name:'Cập nhật',exact:true}).click()
    await expect(row.getByRole('alert')).toContainText('Lỗi thử nghiệm')
    await expect(row.getByRole('combobox')).toBeDisabled()
    assert.equal(writes,1)
    await page.unroute(match)
    await panel.getByRole('button',{name:'Tải lại',exact:true}).click()
    await expect(row.getByRole('combobox')).toBeEnabled()
    await expect(row.locator('.b04-status')).toHaveText('Chưa nộp')
  }
  const after=(await h.api('STAFF','GET','/ho-so-du-hoc/1/dang-ky-truong/5')).data.data
  assert.deepEqual(after,previous)
})
