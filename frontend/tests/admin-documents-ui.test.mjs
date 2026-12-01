import test, { before, after } from 'node:test'
import assert from 'node:assert/strict'
import { expect } from 'playwright/test'
import { mkdir } from 'node:fs/promises'
import { buoc03UiHarness } from './support/buoc03-ui-harness.mjs'
let harness
const output = new URL('../../work/dossier-documents-ui-20261124/screenshots/', import.meta.url)
before(async () => { harness = await buoc03UiHarness({ adminPresentation: true }); await mkdir(output, { recursive: true }) })
after(async () => harness?.close())
const row = (page,id) => page.locator(`[data-document-id="${id}"]`)
async function layout(page, name, modal = false) {
  assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), name + ' page overflow')
  if (modal) assert(await page.getByRole('dialog').evaluate(e => e.scrollWidth <= e.clientWidth + 1), name + ' modal overflow')
  await page.screenshot({ path: new URL(name + '.png', output).pathname.replace(/^\/(\w:)/,'$1'), fullPage: !modal })
}
test('Admin: all pages, truthful metrics, filters, responsive list and scoped detail/history', {timeout:90000}, async t => {
  const f = await harness.fixture(); t.after(f.close); const {page} = f
  await expect(page.locator('.hp-admin-documents')).toHaveCount(1)
  assert(f.requests.some(r => r.search.includes('page=2')))
  await expect(page.locator('[data-document-id]')).toHaveCount(f.docs.length)
  const required = f.docs.filter(d => d.yeu_cau_nop === true)
  await expect(page.locator('.hp-doc-metric dd').nth(0)).toHaveText(`${required.length}/${f.docs.length}`)
  await expect(page.locator('.hp-doc-metric dd').nth(1)).toHaveText(`${required.filter(d => d.tiep_nhan.scan_da_duyet).length}/${required.length}`)
  await expect(page.locator('.hp-doc-metric dd').nth(3)).toHaveText(`0/${required.length}`)
  await expect(page.getByRole('progressbar',{name:'Hoàn thiện giấy tờ'})).toHaveAttribute('value','0')
  await page.getByLabel('Tìm giấy tờ',{exact:true}).fill('Hộ chiếu'); await expect(page.locator('[data-document-id]')).toHaveCount(1)
  await page.getByRole('button',{name:'Xóa lọc',exact:true}).click()
  await page.getByRole('combobox',{name:'Lọc danh sách',exact:true}).selectOption('NEEDS_SUPPLEMENT'); await expect(page.locator('[data-document-id]')).toHaveCount(1)
  await page.getByRole('button',{name:'Xóa lọc',exact:true}).click()
  const translation = page.locator('details.b03-translation')
  await expect(translation).not.toHaveAttribute('open','')
  for (const width of [1440,820,390]) {
    await page.setViewportSize({width,height:1000}); await layout(page,`fixture-list-${width}`)
    await translation.locator('summary').click(); await layout(page,`fixture-expanded-${width}`); await translation.locator('summary').click()
    await row(page,11).getByRole('button',{name:'Mở CCCD',exact:true}).click()
    const modal = page.getByRole('dialog'); await expect(modal).toHaveClass(/hp-document-dialog/)
    await expect(modal.getByText('Trạng thái duyệt',{exact:true})).toBeVisible()
    await layout(page,`fixture-detail-${width}`,true)
    await modal.getByRole('tab',{name:'Bản giấy',exact:true}).click(); await expect(modal).toContainText('2 / 3 bản'); await layout(page,`fixture-paper-${width}`,true)
    await modal.getByRole('tab',{name:'Lịch sử',exact:true}).click(); await expect(modal).toContainText('Bộ scan 1'); await layout(page,`fixture-history-${width}`,true)
    await modal.getByRole('button',{name:'Đóng chi tiết',exact:true}).click()
  }
  assert.deepEqual(f.errors,[]); assert.deepEqual(f.unexpected,[]); assert.equal(f.requests.filter(r => r.method !== 'GET').length,0)
})
test('Admin: translation collapse preserves draft, selection, and permissions; checklist cancel', {timeout:60000},async t => {
  const f=await harness.fixture(); t.after(f.close); const {page}=f
  Object.assign(f.workflows[0],{du_ban:true,ban_giay_hop_le:true,so_ban_da_nhan:3})
  await page.getByRole('button',{name:'Tải lại giấy tờ',exact:true}).click(); await expect(page.locator('#giay-to-ho-so')).toHaveAttribute('aria-busy','false')
  const block=page.locator('details.b03-translation'), toggle=block.locator('summary')
  await toggle.click(); await block.getByLabel('Chọn các giấy tờ đủ điều kiện',{exact:true}).check()
  await expect(block.getByLabel('Chọn dịch thuật CCCD',{exact:true})).toBeChecked()
  await expect(block.getByLabel('Chọn dịch thuật Học bạ THPT',{exact:true})).toBeDisabled()
  await block.getByRole('textbox',{name:'Ghi chú nội bộ (nếu có)',exact:true}).fill('Bản nhập chưa lưu')
  await toggle.click(); await toggle.click()
  await expect(block.getByRole('textbox',{name:'Ghi chú nội bộ (nếu có)',exact:true})).toHaveValue('Bản nhập chưa lưu')
  await expect(block.getByLabel('Chọn dịch thuật CCCD',{exact:true})).toBeChecked()
  await block.getByRole('button',{name:'Cập nhật 1 giấy tờ',exact:true}).click()
  await expect(page.getByRole('status').first()).toContainText('Đã')
  await page.getByRole('button',{name:'Chọn giấy tờ cần nộp',exact:true}).click()
  await page.getByLabel('Chọn Hộ chiếu',{exact:true}).uncheck()
  page.once('dialog',dialog=>dialog.accept()); await page.getByRole('button',{name:'Hủy thay đổi',exact:true}).click()
  assert.equal(f.docs[1].yeu_cau_nop,true)
  await expect(page.getByRole('button',{name:'Cập nhật tem tím',exact:true})).toBeDisabled()
  await expect(page.getByText('Chờ hoàn thành tem vàng',{exact:true})).toBeVisible()
  assert.deepEqual(f.errors,[]); assert.deepEqual(f.unexpected,[])
})
test('Admin: upload draft survives file/paper/history tabs and canceled close; batch form validates', {timeout:60000}, async t => {
  const f=await harness.fixture(); t.after(f.close); const {page}=f
  await row(page,13).getByRole('button',{name:'Mở Học bạ THPT',exact:true}).click()
  const modal=page.getByRole('dialog')
  await modal.getByRole('button',{name:'Tải file lên',exact:true}).click()
  await modal.locator('input[type=file]').setInputFiles({name:'ban-nhap.pdf',mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4 fixture')})
  for(const name of ['Bản giấy','Lịch sử','File']) await modal.getByRole('tab',{name,exact:true}).click()
  await expect(modal).toContainText('ban-nhap.pdf')
  page.once('dialog',dialog=>dialog.dismiss()); await modal.getByRole('button',{name:'Đóng chi tiết',exact:true}).click(); await expect(modal).toBeVisible()
  page.once('dialog',dialog=>dialog.accept()); await modal.getByRole('button',{name:'Đóng chi tiết',exact:true}).click()
  await row(page,14).getByRole('checkbox').check()
  await page.getByRole('button',{name:'Yêu cầu bổ sung file',exact:true}).click()
  await modal.getByRole('button',{name:/^Lưu kết quả/}).click(); await expect(page.getByRole('alert')).toContainText('Nhập lý do')
  for(const width of [1440,390]) { await page.setViewportSize({width,height:1000}); await layout(page,`fixture-review-${width}`,true) }
  assert.equal(f.requests.filter(r=>r.method!=='GET').length,0)
  assert.deepEqual(f.errors,[])
})
test('Staff/student share Admin presentation while preserving role and closed-dossier controls', {timeout:60000},async t=>{
  const reference=await harness.fixture('ADMIN'); t.after(reference.close)
  const presentation=page=>page.evaluate(()=>['.hp-doc-metric dt','.b03-section-heading h3','.b03-document-table th','[data-document-id="11"] .b03-badge','.b03-document-table .btn','.hp-stamp-pair h4'].map(selector=>{
    const style=getComputedStyle(document.querySelector(selector))
    return Object.fromEntries(['fontFamily','fontSize','fontWeight','lineHeight','color','backgroundColor','borderRadius','padding'].map(key=>[key,style[key]]))
  }))
  const adminStyles=await presentation(reference.page)
  for(const role of ['STAFF','STUDENT']) {
    const f=await harness.fixture(role); t.after(f.close)
    await expect(f.page.locator('.hp-admin-documents')).toHaveCount(1)
    await expect(f.page.locator('details.b03-translation')).toHaveCount(1)
    assert.deepEqual(await presentation(f.page),adminStyles,role+' document styles match Admin')
    for (const width of [1440,768,390]) { await f.page.setViewportSize({width,height:1000}); await layout(f.page,`${role}-documents-${width}`) }
    if (role === 'STUDENT') {
      await expect(f.page.getByRole('button',{name:'Chọn giấy tờ cần nộp',exact:true})).toHaveCount(0)
      await expect(f.page.getByRole('button',{name:/Cập nhật tem/})).toHaveCount(0)
    }
    await row(f.page,11).getByRole('button',{name:'Mở CCCD',exact:true}).click()
    await expect(f.page.getByRole('dialog')).toHaveClass(/hp-document-dialog/)
    await layout(f.page,`${role}-document-dialog-390`,true)
    if (role === 'STUDENT') await expect(f.page.getByRole('dialog').getByRole('button',{name:'Tải file lên',exact:true})).toHaveCount(0)
    assert.deepEqual(f.unexpected,[]); assert.equal(f.requests.filter(r=>r.method!=='GET').length,0)
    assert.deepEqual(f.errors,[])
  }
  const f=await harness.fixture('ADMIN',390,{closed:true}); t.after(f.close)
  await expect(f.page.getByText('Hồ sơ hiện chỉ được xem và tải file đã có.',{exact:true})).toBeVisible()
  await expect(f.page.getByRole('button',{name:'Chọn giấy tờ cần nộp',exact:true})).toHaveCount(0)
  await expect(f.page.getByRole('button',{name:'Cập nhật tem vàng',exact:true})).toBeDisabled()
  await layout(f.page,'fixture-closed-390')
})
