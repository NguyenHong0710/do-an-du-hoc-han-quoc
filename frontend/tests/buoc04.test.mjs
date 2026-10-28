import assert from 'node:assert/strict'
import { test } from 'node:test'
import { mkdir } from 'node:fs/promises'
import { chromium, expect } from 'playwright/test'
import { buoc02Harness } from './support/buoc02-harness.mjs'

async function captureForm(page, form, name) {
  await mkdir('../audits/buoc0204-code-tests',{recursive:true})
  for (const width of [1440,390]) {
    await page.setViewportSize({width,height:1100})
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),`${name} overflow at ${width}`)
    await form.screenshot({path:`../audits/buoc0204-code-tests/${name}-${width}.png`})
  }
}

for (const label of ['missing','future','expired']) {
test(`B04 checklist ${label}: advisory schedule and audited reason`, {timeout:60000}, async t=>{
  const h=await buoc02Harness({scenario:label==='expired'?'schedule-checklist':`schedule-checklist-${label}`});t.after(()=>h.close())
  const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  const context=await browser.newContext({timezoneId:'UTC'})
  await context.route('**/*',route=>new URL(route.request().url()).origin===h.origin?route.continue():route.abort())
  const page=await context.newPage(), errors=[];page.on('dialog',dialog=>dialog.accept());page.on('pageerror',error=>errors.push(error.message))
  await page.goto(`${h.origin}/__b02__/checklist?role=STAFF`)
  await expect(page.getByText('Đủ điều kiện để xác nhận lần nộp thực tế.',{exact:true})).toBeVisible()
  await page.getByLabel('Thời điểm nộp thực tế (múi giờ thiết bị)').fill(new Date(h.now).toISOString().slice(0,16))
  await page.getByLabel('Tôi xác nhận đây là lần nộp thực tế cho trường.').check()
  const reasonText=label==='missing'?'Nộp khác thứ tự theo đề nghị của trường.':'Trường nhận hồ sơ ngoài lịch công bố.'
  const writes=()=>h.requests.filter(request=>request.method==='POST'&&request.url.endsWith('/lan-nop'))
  if (label==='missing') {
    await expect(page.getByText('Lịch tuyển sinh: Chưa cập nhật.',{exact:false})).toBeVisible()
    await expect(page.getByLabel('Tôi xác nhận ghi nhận nộp ngoài lịch tuyển sinh.')).toHaveCount(0)
    await page.getByLabel('Ghi chú nội bộ',{exact:true}).fill(reasonText)
  } else {
    const reason=page.getByLabel('Lý do ghi nhận nộp ngoài lịch * (nội bộ)')
    await reason.fill(reasonText)
    await page.getByRole('button',{name:'Xác nhận đã nộp cho trường',exact:true}).click()
    assert.equal(writes().length,0)
    await page.getByLabel('Tôi xác nhận ghi nhận nộp ngoài lịch tuyển sinh.').check()
    await reason.fill('   ')
    await page.getByRole('button',{name:'Xác nhận đã nộp cho trường',exact:true}).click()
    assert.equal(writes().length,0)
    await reason.fill(reasonText)
  }
  await captureForm(page,page.locator('form').first(),`checklist-${label}`)
  await page.getByRole('button',{name:'Xác nhận đã nộp cho trường',exact:true}).click()
  await expect(page.getByText(/Lần 1 · Lần đầu/)).toBeVisible()
  const submissions=(await h.api('STAFF','GET','/ho-so-du-hoc/1/dang-ky-truong/5/lan-nop')).data.data.items
  assert.equal(submissions.length,1)
  assert.equal(submissions[0].ghi_chu_noi_bo,reasonText)
  const history=(await h.api('STAFF','GET','/ho-so-du-hoc/1/dang-ky-truong/5/lich-su')).data.data.items
  assert.equal(history[0].ly_do,reasonText)
  assert.equal(writes().length,1)
  assert.deepEqual(errors,[])
})
}
