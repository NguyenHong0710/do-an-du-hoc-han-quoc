import test from 'node:test'
import assert from 'node:assert/strict'
import { mkdir, writeFile } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { chromium, expect } from 'playwright/test'
import { buoc02Harness } from './support/buoc02-harness.mjs'

test('B03 real API: existing academic slots, university instructions, batch and yellow before purple without stamp picker', {timeout:120000}, async t => {
  const h=await buoc02Harness({scenario:'academic'});t.after(()=>h.close())
  const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  const output=fileURLToPath(new URL('../../audits/buoc03-audit-20261028/academic/',import.meta.url))
  await mkdir(output,{recursive:true})
  const errors=[],layouts=[]
  const guides=['Yêu cầu nộp bảng điểm đại học thay cho học bạ THPT.','Yêu cầu nộp bằng tốt nghiệp đại học thay cho bằng tốt nghiệp THPT.']
  const base='/ho-so-du-hoc/1/giay-to'
  let docs=(await h.api('STAFF','GET',base)).data.data.items
  assert.equal(docs.length,2)
  assert.equal((await h.api('STAFF','PATCH',base+'/checklist',{items:docs.map(doc=>({id:doc.id,phien_ban_cap_nhat:doc.phien_ban_cap_nhat,yeu_cau_nop:true}))})).status,200)
  docs=(await h.api('STAFF','GET',base)).data.data.items
  for(const [i,doc] of docs.entries())assert.equal((await h.api('STAFF','PATCH',`${base}/${doc.id}/thao-tac`,{thao_tac:'YEU_CAU_BO_SUNG',phien_ban_cap_nhat:doc.phien_ban_cap_nhat,noi_dung:guides[i]})).status,200)
  async function pageFor(role) {
    const context=await browser.newContext({viewport:{width:1440,height:1000},timezoneId:'UTC'})
    await context.route('**/*',route=>new URL(route.request().url()).origin===h.origin?route.continue():route.abort())
    const page=await context.newPage();page.on('pageerror',e=>errors.push(e.message))
    await page.goto(`${h.origin}/__b02__/documents?role=${role}`)
    await expect(page.getByRole('region',{name:'Tổng quan Bước 03'})).toBeVisible()
    return page
  }
  const student=await pageFor('STUDENT'),staff=await pageFor('STAFF'),admin=await pageFor('ADMIN')
  const row=(page,id)=>page.locator(`[data-document-id="${id}"]`)
  const png=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=','base64')
  for(const [i,doc] of docs.entries()) {
    await expect(row(student,doc.id)).toContainText(guides[i])
    await row(student,doc.id).getByRole('button',{name:/^Mở /}).click()
    let dialog=student.getByRole('dialog')
    await dialog.locator('input[type=file]').setInputFiles(['trang-1.png','trang-2.png'].map(name=>({name,mimeType:'image/png',buffer:png})))
    await dialog.getByRole('button',{name:'Tải lên',exact:true}).click();await expect(dialog).toHaveCount(0)
    await staff.reload()
    await row(staff,doc.id).getByRole('button',{name:'Duyệt / Bổ sung',exact:true}).click()
    dialog=staff.getByRole('dialog')
    await dialog.getByRole('button',{name:'Duyệt đạt',exact:true}).click()
    await dialog.getByRole('button',{name:'Lưu xử lý',exact:true}).click();await expect(dialog).toHaveCount(0)
    await expect(staff.getByRole('region',{name:'Dịch thuật công chứng',exact:true}).getByLabel(doc.loai_giay_to.ten_loai,{exact:true})).toBeDisabled()
    await row(staff,doc.id).getByRole('button',{name:'Yêu cầu nộp bản giấy',exact:true}).click()
    dialog=staff.getByRole('dialog')
    await dialog.getByLabel('Số lượng bản giấy cần nộp',{exact:true}).fill('2')
    await dialog.getByLabel('Ghi chú hướng dẫn',{exact:true}).fill(guides[i]+' Hai bản sao công chứng.')
    await dialog.getByRole('button',{name:'Lưu và gửi yêu cầu',exact:true}).click();await expect(dialog).toHaveCount(0)
    await row(staff,doc.id).getByRole('button',{name:'Xác nhận tiếp nhận',exact:true}).click()
    dialog=staff.getByRole('dialog')
    await dialog.getByLabel('Tổng số bản đã nhận',{exact:true}).fill('2')
    await dialog.getByLabel(/Đã kiểm tra bản giấy hợp lệ/).check()
    await dialog.getByLabel('Nội dung xác nhận / lý do thay đổi *',{exact:true}).fill('Đã đối chiếu đủ hai bản sao công chứng hợp lệ')
    await dialog.getByRole('button',{name:'Lưu xử lý',exact:true}).click();await expect(dialog).toHaveCount(0)
  }
  await staff.getByText('Xin tem & hoàn thiện hồ sơ',{exact:true}).click()
  await expect(staff.getByRole('button',{name:'Cập nhật tem vàng',exact:true})).toBeDisabled()
  await expect(staff.getByRole('button',{name:'Cập nhật tem tím',exact:true})).toBeDisabled()
  await admin.reload()
  const batch=admin.getByRole('region',{name:'Dịch thuật công chứng',exact:true})
  await batch.getByLabel('Chọn các giấy tờ đủ điều kiện',{exact:true}).check()
  await batch.getByLabel('Trạng thái dịch thuật công chứng',{exact:true}).selectOption('COMPLETED')
  await batch.getByRole('button',{name:'Cập nhật 2 giấy tờ',exact:true}).click()
  await expect(batch.getByRole('button',{name:'Cập nhật 0 giấy tờ',exact:true})).toBeVisible()
  await staff.reload()
  await staff.getByText('Xin tem & hoàn thiện hồ sơ',{exact:true}).click()
  await expect(staff.getByRole('button',{name:'Cập nhật tem vàng',exact:true})).toBeEnabled()
  await expect(staff.getByRole('button',{name:'Cập nhật tem tím',exact:true})).toBeDisabled()
  async function completeStage(page,label) {
    await page.getByRole('button',{name:label,exact:true}).click()
    const dialog=page.getByRole('dialog')
    await dialog.getByLabel('Trạng thái',{exact:true}).selectOption('COMPLETED')
    const date=new Date(h.now).toISOString().slice(0,19)
    await dialog.getByLabel('Ngày bắt đầu thực tế *',{exact:true}).fill(date)
    await dialog.getByLabel('Ngày hoàn thành thực tế *',{exact:true}).fill(date)
    await dialog.getByLabel('Nội dung học sinh được xem',{exact:true}).fill('HP đã hoàn thành công đoạn và đối chiếu giấy tờ.')
    await dialog.getByRole('button',{name:'Lưu tiến độ',exact:true}).click()
    await expect(dialog).toHaveCount(0)
  }
  await completeStage(staff,'Cập nhật tem vàng')
  await admin.reload();await admin.getByText('Xin tem & hoàn thiện hồ sơ',{exact:true}).click()
  await completeStage(admin,'Cập nhật tem tím')
  await staff.reload();await completeStage(staff,'Cập nhật hoàn thiện hồ sơ')
  for(const [role,page] of [['STAFF',staff],['ADMIN',admin],['STUDENT',student]]) {
    await page.reload()
    await expect(page.getByRole('region',{name:'Tổng quan Bước 03'})).toContainText('Đã hoàn thành')
    for(const doc of docs) {
      await expect(row(page,doc.id)).toContainText('Đã hoàn thành')
      await row(page,doc.id).getByText('Hướng dẫn',{exact:true}).click()
      await expect(row(page,doc.id)).toContainText('Hai bản sao công chứng.')
    }
    if(role==='STUDENT')assert.equal(await page.getByRole('button',{name:/Cập nhật tem/}).count(),0)
    for(const width of [1440,390]) {
      await page.setViewportSize({width,height:1000})
      const size=await page.evaluate(()=>({width:innerWidth,scrollWidth:document.documentElement.scrollWidth}))
      assert.ok(size.scrollWidth<=width+1);layouts.push({role,...size})
      await page.screenshot({path:output+role.toLowerCase()+'-'+width+'.png',fullPage:true})
    }
    const workflow=await h.api(role,'GET',base+'/quy-trinh-buoc-03')
    assert.equal(workflow.status,200);assert.equal(workflow.data.data.hoan_thanh,true)
  }
  assert.equal(h.requests.filter(request=>request.url.endsWith('/bo-tem')).length,0)
  assert.equal(h.requests.filter(request=>request.method==='PATCH'&&request.url.endsWith('/dich-thuat-cong-chung')).length,1)
  assert.deepEqual(errors,[])
  await writeFile(output+'results.json',JSON.stringify({layouts,requests:h.requests,errors},null,2))
})
