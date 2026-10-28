import assert from 'node:assert/strict'
import { test } from 'node:test'
import { mkdir } from 'node:fs/promises'
import { chromium, expect } from 'playwright/test'
import { buoc02Harness } from './support/buoc02-harness.mjs'

test('B02 real API: Student priorities, assigned Staff/Admin decisions, reapproval, stale draft and mobile', {timeout:120000}, async t=>{
  const h=await buoc02Harness();t.after(()=>h.close())
  const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  const contexts=[],errors=[]
  async function pageFor(role,width=1440){const context=await browser.newContext({viewport:{width,height:1100}});contexts.push(context);await context.route('**/*',route=>new URL(route.request().url()).origin===h.origin?route.continue():route.abort());const page=await context.newPage();page.on('pageerror',e=>errors.push(e.message));page.setDefaultTimeout(15000);await page.goto(h.origin+'/__b02__?role='+role);await expect(page.getByRole('button',{name:'Tìm chương trình'})).toBeVisible();return page}
  const student=await pageFor('STUDENT')
  await student.getByRole('button',{name:'Tìm chương trình'}).click()
  await expect(student.getByRole('button',{name:'Thêm lựa chọn'})).toHaveCount(2)
  await student.getByRole('button',{name:'Thêm lựa chọn'}).nth(0).click();await student.getByRole('button',{name:'Thêm lựa chọn'}).nth(1).click()
  await student.getByRole('button',{name:'Đưa trường 2 lên',exact:true}).click()
  await student.getByRole('button',{name:'Lưu danh sách'}).click()
  await expect(student.getByRole('status')).toContainText('Đã lưu')
  let state=(await h.api('STUDENT','GET','/ho-so-du-hoc/1/buoc-02')).data.data
  assert.deepEqual(state.items.map(r=>r.chuong_trinh_truong_id),[2,1])
  assert.equal(await student.getByRole('button',{name:'Gửi danh sách xét duyệt'}).count(),0)
  await expect(student.locator('.b02-CHO_DUYET')).toHaveCount(2)
  assert.equal(await student.getByRole('button',{name:'Xét duyệt',exact:true}).count(),0)
  const staff=await pageFor('STAFF',390)
  await staff.getByRole('button',{name:'Xét duyệt',exact:true}).first().click()
  await staff.getByLabel('Phản hồi cho học viên').fill('Phù hợp kỳ nhập học.')
  await staff.evaluate(()=>window.dispatchEvent(new Event('focus')))
  await expect(staff.getByLabel('Phản hồi cho học viên')).toHaveValue('Phù hợp kỳ nhập học.')
  await staff.getByRole('button',{name:'Phê duyệt lựa chọn'}).click()
  await expect(staff.locator('.b02-DA_DUYET')).toHaveCount(1)
  const admin=await pageFor('ADMIN')
  await admin.getByRole('button',{name:'Xét duyệt',exact:true}).click()
  await admin.getByLabel('Phản hồi cho học viên').fill('Cần chọn lại kỳ nhập học.')
  await admin.getByRole('button',{name:'Từ chối',exact:true}).click()
  await expect(admin.locator('.b02-TU_CHOI')).toHaveCount(1)
  await student.getByRole('button',{name:'Tải lại lựa chọn'}).click()
  await expect(student.locator('.b02-TU_CHOI')).toHaveCount(1)
  await student.getByRole('button',{name:'Đưa trường 2 lên',exact:true}).click()
  assert.equal(await student.getByLabel('Lý do bỏ hoặc thay trường đã duyệt').count(),0)
  await student.getByRole('button',{name:'Lưu danh sách'}).click()
  await expect(student.locator('.b02-CHO_DUYET')).toHaveCount(1)
  await expect(student.locator('.b02-DA_DUYET')).toHaveCount(1)
  assert.equal(await student.getByRole('button',{name:'Gửi danh sách xét duyệt'}).count(),0)
  await staff.getByRole('button',{name:'Tải lại lựa chọn'}).click()
  for(let i=0;i<1;i++){await staff.getByRole('button',{name:'Xét duyệt',exact:true}).first().click();await staff.getByRole('button',{name:'Phê duyệt lựa chọn'}).click();await expect(staff.getByRole('button',{name:'Xét duyệt',exact:true})).toHaveCount(0)}
  state=(await h.api('STUDENT','GET','/ho-so-du-hoc/1/buoc-02')).data.data;assert.equal(state.trang_thai,'COMPLETED')
  await mkdir('../audits/buoc02-code-tests',{recursive:true})
  for(const [page,role] of [[student,'student'],[staff,'staff'],[admin,'admin']]){
    await page.getByRole('button',{name:'Tải lại lựa chọn'}).click();await expect(page.locator('.b02-DA_DUYET')).toHaveCount(2)
    for(const width of [1440,390]){await page.setViewportSize({width,height:1100});assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));await page.screenshot({path:`../audits/buoc02-code-tests/${role}-${width}.png`,fullPage:true})}
  }
  await student.getByRole('button',{name:'Đưa trường 2 lên',exact:true}).click()
  const changed=await h.api('ADMIN','PATCH','/ho-so-du-hoc/1/buoc-02',{thao_tac:'LUU',phien_ban:state.phien_ban,chuong_trinh_ids:[2,1]});assert.equal(changed.status,200)
  await student.evaluate(()=>window.dispatchEvent(new Event('focus')))
  await expect(student.getByRole('alert')).toContainText('Bản đang sửa được giữ')
  await expect(student.getByRole('button',{name:'Lưu danh sách'})).toBeDisabled()
  await expect(student.locator('.b02-school>strong').first()).toHaveText('Trường 2')
  const history=await h.api('STUDENT','GET','/ho-so-du-hoc/1/buoc-02/lich-su')
  assert.equal(history.status,200);assert.ok(history.data.data.items.length);assert.ok(!JSON.stringify(history.data).includes('nguoi_thuc_hien_id'))
  // Exercise the actual dossier pages, deep links and embedded B04 against the same real API.
  for(const [page,role,route] of [[student,'STUDENT','hoc-sinh/ho-so/1/dang-ky-truong'],[staff,'STAFF','staff/ho-so/1/dang-ky-truong'],[admin,'ADMIN','admin/ho-so/1#dang-ky-truong']]){
    const [path,hash]=route.split('#')
    await page.goto(h.origin+'/__b02__/'+path+'?role='+role+(hash?'#'+hash:''))
    await expect(page.locator('#buoc-02 .b02')).toBeVisible()
    assert.equal(await page.getByRole('tab',{name:'Đăng ký trường',exact:true}).count(),0)
    if(role==='ADMIN'){
      await page.getByText('Chuẩn bị hồ sơ',{exact:true}).click()
      await page.getByRole('link',{name:'Mở giấy tờ để xử lý'}).click()
      await expect(page.getByRole('tab',{name:'Giấy tờ',exact:true})).toHaveAttribute('aria-selected','true')
      await page.getByRole('tab',{name:'Tiến độ',exact:true}).click()
    }
    await expect(page.locator('.choice-history')).toHaveCount(0)
    await page.getByRole('button',{name:'Xem lịch sử',exact:true}).click()
    await expect(page.getByRole('dialog')).toContainText('Lưu danh sách trường')
    await expect(page.getByRole('dialog')).not.toContainText('Thứ tự 2 → 2')
    await expect(page.getByRole('dialog')).not.toContainText('Cập nhật theo lựa chọn và xét duyệt Bước 02.')
    await page.getByRole('button',{name:'Đóng chi tiết',exact:true}).click()
    await page.locator('#buoc-04>details>summary').click()
    await expect(page.getByRole('heading',{name:'Bước 04 – Nộp hồ sơ cho trường'})).toBeVisible()
    assert.equal(await page.getByRole('button',{name:'Thêm đăng ký',exact:true}).count(),0)
    if(role==='STUDENT')assert.equal(await page.getByRole('button',{name:'Cập nhật',exact:true}).count(),0)
    else { await expect(page.getByRole('button',{name:'Cập nhật',exact:true})).toHaveCount(2); for (const button of await page.getByRole('button',{name:'Cập nhật',exact:true}).all()) await expect(button).toBeDisabled() }
    await expect(page.locator('.b04-table tbody tr')).toHaveCount(2)
    for(const width of [1440,390]) { await page.setViewportSize({width,height:1100}); assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)); await page.locator('#nop-ho-so-truong').screenshot({path: `../audits/buoc02-code-tests/b04-${role}-${width}.png`}) }
    await page.getByRole('link',{name:'Xem lựa chọn tại Bước 02'}).click()
    await expect(page.locator('#buoc-02 .b02')).toBeVisible()
    for(const width of [1440,390]){await page.setViewportSize({width,height:1100});assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),role+' dossier must not overflow');await page.screenshot({path:`../audits/buoc02-code-tests/dossier-${role}-${width}.png`,fullPage:true})}
  }
  assert.deepEqual(h.requests.filter(r=>r.status>=500),[])
  assert.deepEqual(errors,[])
  for(const context of contexts)await context.close()
})
