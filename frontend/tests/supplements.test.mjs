import test from 'node:test'
import assert from 'node:assert/strict'
import { mkdir } from 'node:fs/promises'
import { chromium, expect } from 'playwright/test'
import { buoc02Harness } from './support/buoc02-harness.mjs'

test('B03 supplement: student upload, staff review and delivery preserve B04 school statuses without duplicate checklist', { timeout:120000 }, async t => {
  const h=await buoc02Harness({scenario:'supplement'});t.after(()=>h.close())
  const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  const errors=[]
  async function pageFor(role) {
    const context=await browser.newContext({viewport:{width:1440,height:1100},timezoneId:'UTC'})
    await context.route('**/*',route=>new URL(route.request().url()).origin===h.origin?route.continue():route.abort())
    const page=await context.newPage();page.on('pageerror',e=>errors.push(e.message));page.on('dialog',d=>d.accept())
    await page.goto(`${h.origin}/__b02__/documents?role=${role}`);return page
  }
  const staff=await pageFor('STAFF')
  await expect(staff.getByRole('region',{name:'Tổng quan Bước 03'})).toContainText('Đã hoàn thành')
  await staff.getByRole('button',{name:'Tạo yêu cầu bổ sung',exact:true}).click()
  let dialog=staff.getByRole('dialog')
  await dialog.getByRole('combobox',{name:/^Trường yêu cầu/}).selectOption('1')
  await dialog.getByLabel('Giấy tờ cần bổ sung *').fill('Giấy xác nhận số dư ngân hàng')
  await dialog.getByLabel('Nội dung trường yêu cầu *').fill('Trường cần giấy xác nhận còn hiệu lực.')
  await dialog.getByLabel('Ngày yêu cầu * (múi giờ thiết bị)').fill(new Date(h.now).toISOString().slice(0,16))
  await dialog.getByRole('button',{name:'Lưu yêu cầu bổ sung',exact:true}).click()
  await expect(dialog).toHaveCount(0)
  const requirements=staff.getByRole('region',{name:'Yêu cầu bổ sung giấy tờ',exact:true})
  await expect(requirements).toContainText('Chờ bổ sung')
  const dashboard=await staff.context().newPage()
  await dashboard.goto(`${h.origin}/__b02__/workspace?role=STAFF`)
  const supplementMetric=dashboard.locator('.hp-workspace-metrics button').filter({hasText:'Yêu cầu bổ sung đang mở'})
  await expect(supplementMetric.locator('strong')).toHaveText('1')
  const notice=await h.api('STUDENT','GET','/thong-bao');assert.equal(notice.status,200);assert.ok(notice.data.data.items.some(item=>item.tieu_de==='Trường yêu cầu bổ sung giấy tờ'))
  const student=await pageFor('STUDENT')
  await expect(student.getByRole('button',{name:'Tạo yêu cầu bổ sung',exact:true})).toHaveCount(0)
  await student.getByRole('button',{name:'Nộp tài liệu · Xem yêu cầu',exact:true}).click()
  const studentDialog=student.getByRole('dialog')
  const png=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=','base64')
  await studentDialog.locator('input[type=file]').setInputFiles([{name:'mat-truoc.png',mimeType:'image/png',buffer:png},{name:'mat-sau.png',mimeType:'image/png',buffer:png}])
  await studentDialog.getByRole('button',{name:'Tải lên',exact:true}).click()
  await expect(studentDialog).toContainText('Đang xử lý')
  await expect(studentDialog.getByRole('button',{name:'Xác nhận đã gửi bổ sung',exact:true})).toHaveCount(0)
  await staff.reload()
  await staff.getByRole('button',{name:'Xem yêu cầu',exact:true}).click()
  dialog=staff.getByRole('dialog')
  await dialog.getByRole('combobox',{name:/^Thao tác/}).selectOption('DUYET')
  await dialog.getByRole('button',{name:'Lưu đánh giá',exact:true}).click()
  await expect(dialog).toContainText('Đã chuẩn bị xong')
  let records=(await h.api('ADMIN','GET','/ho-so-du-hoc/1/giay-to-bo-sung')).data.data.items
  assert.equal(records[0].gui_bo_sung_luc,null)
  // Keep the simplified B04 status list open while B03 confirms delivery.
  const admin=await pageFor('ADMIN')
  await admin.goto(`${h.origin}/__b02__/admin/ho-so/1?role=ADMIN#buoc-04`)
  const rows=admin.getByRole('table',{name:'Danh sách trường đăng ký'}).locator('tbody tr')
  await expect(rows.first()).toContainText('Đã nộp')
  await dialog.getByLabel('Ngày gửi thực tế * (múi giờ thiết bị)').fill(new Date(h.now).toISOString().slice(0,16))
  await dialog.getByLabel('Tôi xác nhận HP đã gửi giấy tờ này cho trường.').check()
  await dialog.getByRole('button',{name:'Xác nhận đã gửi bổ sung',exact:true}).click()
  await expect(dialog).toHaveCount(0)
  await expect(requirements).toContainText('Đã gửi bổ sung')
  await expect(staff.getByRole('region',{name:'Tổng quan Bước 03'})).toContainText('Đã hoàn thành')
  records=(await h.api('ADMIN','GET','/ho-so-du-hoc/1/giay-to-bo-sung')).data.data.items
  assert.ok(records[0].gui_bo_sung_luc);assert.ok(records[0].nguoi_xac_nhan_gui)
  await dashboard.evaluate(()=>window.dispatchEvent(new Event('focus')))
  await expect(supplementMetric.locator('strong')).toHaveText('0')
  await expect(dashboard.locator('.hp-action-alert')).toHaveCount(0)
  // Returning to an already open tab must refresh without reloading or closing it.
  await admin.evaluate(()=>window.dispatchEvent(new Event('focus')))
  await expect(rows.first()).toContainText('Đã nộp');await expect(rows.nth(1)).toContainText('Đã nộp')
  await expect(admin.locator('#nop-ho-so-truong').getByRole('region',{name:'Giấy tờ bổ sung',exact:true})).toHaveCount(0)
  assert.equal((await h.api('ADMIN','GET','/ho-so-du-hoc/1/dang-ky-truong/1/lich-su')).data.data.items.filter(e=>e.su_kien==='GUI_BO_SUNG').length,1)
  await mkdir('../audits/supplement-ui',{recursive:true})
  for(const width of [1440,390]) {
    await admin.setViewportSize({width,height:1100});assert.ok(await rows.first().evaluate(el=>el.scrollWidth<=el.clientWidth+1))
    await admin.locator('#nop-ho-so-truong').screenshot({path:`../audits/supplement-ui/b04-${width}.png`})
    await staff.setViewportSize({width,height:1100});assert.ok(await staff.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1))
    await requirements.screenshot({path:`../audits/supplement-ui/b03-${width}.png`})
  }
  for (const [page, role, section] of [[staff,'STAFF','staff'],[student,'STUDENT','hoc-sinh']]) {
    await page.goto(`${h.origin}/__b02__/${section}/ho-so/1/tien-do?role=${role}#buoc-04`)
    const school=page.locator('#nop-ho-so-truong')
    await expect(school.locator('.b04-status').first()).toHaveText('Đã nộp')
    await expect(school.getByRole('region',{name:'Giấy tờ bổ sung',exact:true})).toHaveCount(0)
    for (const width of [1440,390]) {
      await page.setViewportSize({width,height:1100})
      assert.ok(await school.evaluate(el=>el.scrollWidth<=el.clientWidth+1))
      await school.screenshot({path:`../audits/supplement-ui/b04-${role}-${width}.png`})
    }
  }
  assert.deepEqual(errors,[]);assert.deepEqual(h.requests.filter(r=>r.status>=500),[])
})
