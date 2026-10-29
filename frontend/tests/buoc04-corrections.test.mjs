import assert from 'node:assert/strict'
import { test } from 'node:test'
import { mkdir } from 'node:fs/promises'
import { chromium, expect } from 'playwright/test'
import { buoc02Harness } from './support/buoc02-harness.mjs'

test('B04 corrections: dates/results persist, existing journal and read-only student, 390/1440', {timeout:120000}, async t=>{
  const h=await buoc02Harness({scenario:'corrections',appRoutes:true});t.after(()=>h.close())
  const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  const pages={},errors=[]
  const when=hours=>new Date(new Date(h.now).getTime()-hours*3600000).toISOString()
  const local=iso=>new Date(new Date(iso).getTime()+7*3600000).toISOString().slice(0,19)
  async function fill(row,kind,date){const field=row.locator(`[data-date-field="${kind}"]`),[day,time]=local(date).split('T');await field.locator('input[type="date"]').fill(day);await field.locator('input[type="time"]').fill(time)}
  const row=page=>page.locator('[data-registration-id="1"]')
  const list=async()=> (await h.api('ADMIN','GET','/ho-so-du-hoc/1/dang-ky-truong?buoc_04=1')).data.data.items
  const other=(await list()).filter(r=>r.id!==1)
  for(const role of ['ADMIN','STAFF','STUDENT']) {
    const context=await browser.newContext({viewport:{width:1440,height:1000},timezoneId:'Asia/Ho_Chi_Minh'})
    await context.route('**/*',r=>new URL(r.request().url()).origin===h.origin?r.continue():r.abort())
    const page=await context.newPage();pages[role]=page;page.on('pageerror',e=>errors.push(e.message))
    const path=role==='ADMIN'?'admin/ho-so/1':`${role==='STAFF'?'staff':'hoc-sinh'}/ho-so/1/tien-do`
    await page.goto(`${h.origin}/__b02__/${path}?role=${role}#buoc-04`)
    await expect(page.locator('#nop-ho-so-truong tbody tr')).toHaveCount(5)
  }
  await row(pages.STAFF).getByRole('combobox').selectOption('DA_NOP')
  await fill(row(pages.STAFF),'submission',when(72))
  await row(pages.STAFF).getByRole('button',{name:'Cập nhật',exact:true}).click()
  await expect(row(pages.STAFF).getByRole('button',{name:'Chỉnh sửa',exact:true})).toBeVisible()
  const initialHistory=(await h.api('ADMIN','GET','/ho-so-du-hoc/1/dang-ky-truong/1/lich-su')).data.data.items
  async function edit(role){await pages[role].reload();await row(pages[role]).getByRole('button',{name:'Chỉnh sửa',exact:true}).click();return row(pages[role])}
  async function save(r){await r.getByRole('button',{name:'Cập nhật',exact:true}).click();await expect(r.getByRole('button',{name:'Chỉnh sửa',exact:true})).toBeVisible()}
  let r=await edit('STAFF')
  await expect(r.getByRole('button',{name:'Cập nhật',exact:true})).toBeDisabled()
  await fill(r,'submission',when(71));await save(r)
  r=await edit('ADMIN');await r.getByRole('combobox').selectOption('DAU');await fill(r,'result',when(48));await save(r)
  r=await edit('STAFF');await fill(r,'result',when(47));await save(r)
  r=await edit('ADMIN');await r.getByRole('combobox').selectOption('TRUOT')
  await expect(r.getByLabel('Ngày trượt')).toHaveValue('')
  await expect(r.locator('[data-date-field="submission"] input[type="date"]')).toHaveValue(local(when(71)).split('T')[0])
  await fill(r,'result',when(46));await save(r)
  assert.equal(new Date((await list())[0].ngay_nop).getTime(),new Date(when(71)).getTime())
  r=await edit('STAFF');await fill(r,'result',when(45));await save(r)
  assert.equal(new Date((await list())[0].ngay_nop).getTime(),new Date(when(71)).getTime())
  r=await edit('STAFF');await r.getByRole('combobox').selectOption('DAU');await fill(r,'result',when(44));await save(r)
  assert.equal(new Date((await list())[0].ngay_nop).getTime(),new Date(when(71)).getTime())
  r=await edit('ADMIN');await fill(r,'submission',when(70));await save(r)
  r=await edit('ADMIN');await fill(r,'submission',when(43));await r.getByRole('button',{name:'Cập nhật',exact:true}).click()
  await expect(r.getByRole('alert')).toHaveText('Ngày kết quả không được trước ngày nộp.')
  await r.getByRole('button',{name:'Hủy',exact:true}).click()
  assert.deepEqual((await list()).filter(r=>r.id!==1),other)
  const history=(await h.api('ADMIN','GET','/ho-so-du-hoc/1/dang-ky-truong/1/lich-su')).data.data.items
  for(const old of initialHistory)assert.deepEqual(history.find(e=>e.id===old.id),old)
  assert.ok(history.some(e=>e.ly_do?.includes('"truoc"')&&e.ly_do?.includes('"sau"')))
  const stored=(await list())[0]
  const evidence='../audits/buoc04-acceptance-20261029/browser'
  await mkdir(evidence,{recursive:true})
  for(const [role,page] of Object.entries(pages)) {
    await page.reload();await expect(row(page).locator('.b04-status')).toHaveText('Đã đậu')
    await expect(row(page).locator('td[data-label="Ngày nộp"] time')).toHaveAttribute('datetime',stored.ngay_nop)
    await expect(row(page).locator('td[data-label="Ngày đậu"] time')).toHaveAttribute('datetime',stored.ngay_ket_qua)
    if(role==='STUDENT')await expect(row(page).getByRole('button')).toHaveCount(0)
    else await row(page).getByRole('button',{name:'Chỉnh sửa',exact:true}).click()
    for(const width of [1440,390]) {
      await page.setViewportSize({width,height:1000})
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1))
      await page.locator('#nop-ho-so-truong').screenshot({path:`${evidence}/${role}-${width}.png`})
    }
    await expect(page.locator('#nop-ho-so-truong').getByText('Xem lịch sử',{exact:true})).toHaveCount(0)
    await page.getByRole('tab',{name:'Nhật ký hồ sơ',exact:true}).click()
    const journal=page.getByRole('region',{name:'Nhật ký hồ sơ',exact:true})
    await expect(journal.getByText(/Đính chính ngày nộp/).first()).toBeVisible()
    await expect(journal.getByText(/Đính chính ngày kết quả \(Đã đậu\)/).first()).toBeVisible()
    await expect(journal.getByText(/Đính chính ngày kết quả \(Trượt\)/).first()).toBeVisible()
    await expect(journal.getByText(/Đã đậu → Trượt/).first()).toBeVisible()
    await expect(journal.getByText(/Trượt → Đã đậu/).first()).toBeVisible()
    await journal.locator('details').first().locator('summary').click()
    await expect(journal.getByText(/Ngày nộp:.*giờ Việt Nam/).first()).toBeVisible()
    assert.ok(!(await journal.innerText()).includes('"truoc"'))
    await journal.screenshot({path:`${evidence}/${role}-history.png`})
  }
  const rejected=await h.api('STUDENT','PATCH','/ho-so-du-hoc/1/dang-ky-truong/1/ghi-nhan',{
    chi_trang_thai:true,trang_thai_hien_tai:'DAU',trang_thai:'TRUOT',phien_ban_cap_nhat:stored.phien_ban_cap_nhat,ngay_ket_qua:when(42),
  })
  assert.equal(rejected.status,403)
  assert.deepEqual((await list())[0],stored)
  assert.deepEqual(errors,[])
})
