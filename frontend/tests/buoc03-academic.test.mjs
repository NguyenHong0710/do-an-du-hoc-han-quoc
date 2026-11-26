import test from 'node:test'
import assert from 'node:assert/strict'
import { mkdir, writeFile } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { chromium, expect } from 'playwright/test'
import { batchHarness } from './support/buoc03-batch-harness.mjs'

test('B03 real API: existing academic slots, university instructions, batch and yellow before purple without stamp picker', {timeout:120000}, async t => {
  const bridge=await batchHarness();const h={...bridge,now:new Date().toISOString(),api:(role,method,path,body)=>bridge.api(role,method,path.replace('/ho-so-du-hoc/1/giay-to',''),body)};t.after(()=>h.close())
  const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  const output=fileURLToPath(new URL('../../audits/buoc03-audit-20261028/academic/',import.meta.url))
  await mkdir(output,{recursive:true})
  const errors=[],layouts=[]
  const guides=['Yêu cầu nộp bảng điểm đại học thay cho học bạ THPT.','Yêu cầu nộp bằng tốt nghiệp đại học thay cho bằng tốt nghiệp THPT.']
  const base='/ho-so-du-hoc/1/giay-to'
  let docs=(await h.api('STAFF','GET',base)).data.data.items
  const academic=doc=>['HOC_BA','BANG_TOT_NGHIEP'].includes(doc.loai_giay_to.ma_loai)
  assert.equal((await h.api('STAFF','PATCH',base+'/checklist',{items:docs.map(doc=>({id:doc.id,phien_ban_cap_nhat:doc.phien_ban_cap_nhat,yeu_cau_nop:academic(doc)}))})).status,200)
  docs=(await h.api('STAFF','GET',base)).data.data.items.filter(academic)
  assert.equal(docs.length,2)
  for(const [i,doc] of docs.entries())assert.equal((await h.api('STAFF','PATCH',`${base}/${doc.id}/thao-tac`,{thao_tac:'YEU_CAU_BO_SUNG',phien_ban_cap_nhat:doc.phien_ban_cap_nhat,noi_dung:guides[i]})).status,200)
  async function pageFor(role) {
    const context=await browser.newContext({viewport:{width:1440,height:1000},timezoneId:'UTC'})
    await context.route('**/*',route=>new URL(route.request().url()).origin===h.origin?route.continue():route.abort())
    const page=await context.newPage();page.on('pageerror',e=>errors.push(e.message))
    await page.goto(`${h.origin}/__batch__?role=${role}`)
    await expect(page.getByRole('region',{name:'Tổng quan Bước 03'})).toBeVisible()
    await expect(page.getByRole('button',{name:'Xác nhận trình độ và bộ tem',exact:true})).toHaveCount(0)
    await expect(page.getByLabel('Trình độ học vấn cao nhất',{exact:true})).toHaveCount(0)
    return page
  }
  const student=await pageFor('STUDENT'),staff=await pageFor('STAFF'),admin=await pageFor('ADMIN')
  const row=(page,id)=>page.locator(`[data-document-id="${id}"]`)
  const png=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=','base64')
  for(const [i,doc] of docs.entries()) {
    await row(student,doc.id).getByRole('button').click()
    await expect(student.getByRole('dialog')).toContainText(guides[i])
    await student.getByRole('button',{name:'Đóng chi tiết',exact:true}).click()
    await row(student,doc.id).getByRole('checkbox').check()
    await student.getByRole('button',{name:'Tải file đã chọn',exact:true}).click()
    let dialog=student.getByRole('dialog')
    await dialog.locator('input[type=file]').setInputFiles(['trang-1.png','trang-2.png'].map(name=>({name,mimeType:'image/png',buffer:png})))
    await dialog.getByRole('button',{name:'Gửi 1 loại giấy tờ',exact:true}).click();await expect(dialog).toHaveCount(0)
    await staff.reload();await row(staff,doc.id).getByRole('checkbox').check()
    await staff.getByRole('button',{name:'Duyệt file hợp lệ',exact:true}).click();dialog=staff.getByRole('dialog')
    await dialog.getByLabel('Số bản giấy cần nộp · '+doc.loai_giay_to.ten_loai,{exact:true}).fill('2')
    await dialog.getByLabel('Hướng dẫn nộp · '+doc.loai_giay_to.ten_loai,{exact:true}).fill(guides[i]+' Hai bản sao công chứng.')
    await dialog.getByRole('button',{name:'Lưu kết quả 1 giấy tờ',exact:true}).click();await expect(dialog).toHaveCount(0)
    await expect(staff.getByRole('region',{name:'Dịch thuật công chứng',exact:true}).getByLabel(doc.loai_giay_to.ten_loai,{exact:true})).toBeDisabled()
    await row(staff,doc.id).getByRole('checkbox').check()
    await staff.getByRole('button',{name:'Xác nhận nhận bản giấy',exact:true}).click();dialog=staff.getByRole('dialog')
    await dialog.getByLabel('Loại bản · '+doc.loai_giay_to.ten_loai+' · 1',{exact:true}).selectOption('BAN_SAO_CONG_CHUNG')
    await dialog.getByLabel('Tổng đã nhận · '+doc.loai_giay_to.ten_loai+' · 1',{exact:true}).fill('2')
    await dialog.getByLabel('Bản giấy đã nhận hợp lệ · '+doc.loai_giay_to.ten_loai,{exact:true}).check()
    await dialog.getByRole('button',{name:'Lưu kết quả 1 giấy tờ',exact:true}).click();await expect(dialog).toHaveCount(0)
  }
  await expect(staff.getByRole('button',{name:'Cập nhật tem vàng',exact:true})).toBeDisabled()
  await expect(staff.getByRole('button',{name:'Cập nhật tem tím',exact:true})).toBeDisabled()
  await admin.reload()
  const batch=admin.getByRole('region',{name:'Dịch thuật công chứng',exact:true})
  await batch.getByLabel('Chọn các giấy tờ đủ điều kiện',{exact:true}).check()
  await batch.getByLabel('Trạng thái dịch thuật công chứng',{exact:true}).selectOption('COMPLETED')
  await batch.getByRole('button',{name:'Cập nhật 2 giấy tờ',exact:true}).click()
  await expect(batch.getByRole('button',{name:'Cập nhật 0 giấy tờ',exact:true})).toBeVisible()
  await staff.reload()
  await expect(staff.getByRole('region',{name:'Tiến độ tem và hoàn thiện'})).toBeVisible()
  await expect(staff.getByRole('button',{name:'Cập nhật tem vàng',exact:true})).toBeEnabled()
  await expect(staff.getByRole('button',{name:'Cập nhật tem tím',exact:true})).toBeDisabled()
  async function completeStage(page,label) {
    await page.getByRole('button',{name:label,exact:true}).click()
    const dialog=page.getByRole('dialog')
    await dialog.getByLabel('Trạng thái',{exact:true}).selectOption('COMPLETED')
    const date=new Date(h.now).toISOString().slice(0,19)
    await dialog.getByLabel(label.includes('tem')?'Ngày xin tem *':'Ngày bắt đầu thực tế *',{exact:true}).fill(date)
    await dialog.getByLabel('Ngày hoàn thành thực tế *',{exact:true}).fill(date)
    await dialog.getByLabel('Nội dung học sinh được xem',{exact:true}).fill('HP đã hoàn thành công đoạn và đối chiếu giấy tờ.')
    await dialog.getByRole('button',{name:'Lưu tiến độ',exact:true}).click()
    await expect(dialog).toHaveCount(0)
  }
  await completeStage(staff,'Cập nhật tem vàng')
  await admin.reload();await expect(admin.getByRole('region',{name:'Tiến độ tem và hoàn thiện'})).toBeVisible()
  await completeStage(admin,'Cập nhật tem tím')
  await staff.reload();await completeStage(staff,'Cập nhật hoàn thiện hồ sơ')
  for(const [role,page] of [['STAFF',staff],['ADMIN',admin],['STUDENT',student]]) {
    await page.reload()
    await expect(page.getByRole('region',{name:'Tổng quan Bước 03'})).toContainText('Hoàn thành')
    for(const doc of docs) {
      await expect(row(page,doc.id)).toContainText('Hoàn thành')
      await row(page,doc.id).getByRole('button').click()
      await page.getByRole('tab',{name:'Bản giấy',exact:true}).click()
      await expect(page.getByRole('dialog')).toContainText('Hai bản sao công chứng.')
      await page.getByRole('button',{name:'Đóng chi tiết',exact:true}).click()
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
  // Editing an individual note after completion keeps quantities and reopens physical verification.
  await staff.setViewportSize({width:1440,height:1000})
  const current=(await h.api('STAFF','GET',base)).data.data.items.find(doc=>doc.id===docs[0].id)
  assert.equal((await h.api('STAFF','POST',base+'/'+current.id+'/yeu-cau-ban-giay',{
    phien_ban_cap_nhat:current.phien_ban_cap_nhat,so_ban_can_nop:2,huong_dan_nop:'Cần bảng điểm Đại học bản gốc để đối chiếu'
  })).status,200)
  await staff.reload();await row(staff,docs[0].id).getByRole('button').click()
  await staff.getByRole('tab',{name:'Bản giấy',exact:true}).click()
  await expect(staff.getByRole('dialog')).toContainText('2/2 bản')
  await staff.getByRole('button',{name:'Đóng chi tiết',exact:true}).click()
  const changed=(await h.api('STAFF','GET',base+'/quy-trinh-buoc-03')).data.data
  assert.equal(changed.hoan_thanh,false)
  assert.equal(changed.bo_tem.tai_lieu[0].ban_giay_hop_le,false)
  assert.equal(changed.bo_tem.tai_lieu[1].ban_giay_hop_le,true)
  assert.equal(changed.buoc.XIN_TEM_VANG.can_ra_soat_lai,true)
  assert.equal(changed.buoc.XIN_TEM_TIM.can_ra_soat_lai,true)
  await student.reload()
  await row(student,docs[0].id).getByRole('button').click()
  await student.getByRole('tab',{name:'Bản giấy',exact:true}).click()
  await expect(student.getByRole('dialog')).toContainText('Cần bảng điểm Đại học bản gốc để đối chiếu')
  assert.equal(await student.getByRole('button',{name:/Cập nhật tem/}).count(),0)
  await student.getByRole('dialog').getByRole('tab',{name:'Bản giấy',exact:true}).click()
  await expect(student.getByText('Sửa ghi chú / yêu cầu bản giấy',{exact:true})).toHaveCount(0)
  await student.getByRole('button',{name:'Đóng chi tiết',exact:true}).click()
  assert.equal(h.requests.filter(request=>request.url.endsWith('/bo-tem')).length,0)
  assert.equal(h.requests.filter(request=>request.method==='PATCH'&&request.url.endsWith('/dich-thuat-cong-chung')).length,1)
  assert.deepEqual(errors,[])
  await writeFile(output+'results.json',JSON.stringify({layouts,requests:h.requests,errors},null,2))
})
