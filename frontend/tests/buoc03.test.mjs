import test, { before, after } from 'node:test'
import assert from 'node:assert/strict'
import { expect } from 'playwright/test'
import { mkdir, writeFile } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { translationStatus } from '../src/pages/documents/translation.js'
import { buoc03UiHarness } from './support/buoc03-ui-harness.mjs'
import { filterDocuments, stampMismatch, yesNo, paperCount, hpStampDocument } from '../src/pages/documents/buoc03View.js'

const output = fileURLToPath(new URL(process.env.BUOC03_AUDIT_OUTPUT || '../../work/hp-stabilization-20261120/buoc03/', import.meta.url))
let harness
const layouts = []
before(async () => { await mkdir(output, { recursive: true }); harness = await buoc03UiHarness() })
after(async () => { await harness?.close(); await writeFile(output + 'layouts.json', JSON.stringify(layouts, null, 2)) })
const row = (page, id) => page.locator(`[data-document-id="${id}"]`)
async function capture(page, name, drawer = false) {
  const size = await page.evaluate(() => {
    const dialog = document.querySelector('dialog[open]')
    return { width: innerWidth, scrollWidth: document.documentElement.scrollWidth, dialogWidth: dialog?.getBoundingClientRect().width, dialogScroll: dialog?.scrollWidth, dialogClient: dialog?.clientWidth, compact: dialog?.classList.contains('document-drawer-compact') }
  })
  assert.ok(size.scrollWidth <= size.width + 1, name + ': page overflow')
  if (drawer) {
    assert.ok(size.dialogScroll <= size.dialogClient + 1, name + ': drawer overflow')
    assert.equal(Math.round(size.dialogWidth), size.compact ? Math.min(560,size.width-24) : size.width === 390 ? 390 : 760)
  }
  layouts.push({ name, ...size })
  await page.screenshot({ path: output + name + '.png', fullPage: !drawer })
}
const batch = page => page.getByRole('region', { name: 'Thao tác giấy tờ đã chọn' })
const receiptInput = page => page.getByLabel('Tổng đã nhận · CCCD · 1', { exact: true })
const saveBatch = page => page.getByRole('dialog').getByRole('button', { name: /^Lưu kết quả/ })
async function openPaper(page, id = 11) {
  await row(page,id).getByRole('checkbox').check()
  await batch(page).getByRole('button',{name:'Xác nhận nhận bản giấy',exact:true}).click()
  await page.getByRole('dialog').getByLabel(/Tổng đã nhận/).first().waitFor()
}
async function openUpload(page,role,id=13) {
  if(role==='STUDENT') {
    await row(page,id).getByRole('checkbox').check()
    await batch(page).getByRole('button',{name:'Tải file đã chọn',exact:true}).click()
  } else {
    await row(page,id).getByRole('button',{name:/^Mở /}).click()
    await page.getByRole('dialog').getByRole('button',{name:'Tải file lên',exact:true}).click()
  }
}
const submitUpload=(page,role)=>page.getByRole('dialog').getByRole('button',{name:role==='STUDENT'?'Gửi 1 loại giấy tờ':'Tải lên',exact:true})
async function uploadSaved(page,role) {
  if(role==='STUDENT') await expect(page.getByRole('dialog')).toHaveCount(0)
  else {await expect(page.getByRole('dialog').getByRole('status')).toContainText('Đã tải phiên bản mới');await page.getByRole('button',{name:'Đóng chi tiết',exact:true}).click()}
}
async function refresh(page) {
  await Promise.all([page.waitForResponse(r=>r.url().includes('/giay-to?page=2')),page.evaluate(()=>window.dispatchEvent(new Event('focus')))])
  await page.locator('#giay-to-ho-so[aria-busy=false]').waitFor()
}

async function closeDiscard(page) {
  page.once('dialog', dialog => dialog.accept())
  await page.getByRole('button', { name: 'Đóng chi tiết', exact: true }).click()
  await page.getByRole('dialog').waitFor({ state: 'hidden' })
}
function clean(h) { assert.deepEqual(h.errors, []); assert.deepEqual(h.unexpected, []) }

for (const role of ['ADMIN', 'STAFF', 'STUDENT']) for (const width of [1440, 390]) {
  test(role + ' ' + width + ': single list, role controls, lazy drawer, filters and focus', async () => {
    const h = await harness.fixture(role, width); const { page } = h; const student = role === 'STUDENT'
    try {
      assert.equal(await page.locator('.b03-document-table').count(), 1)
      assert.equal(await row(page,11).getByRole('button').count(), 1)
      assert.equal(await page.getByText(/Thông tin xin tem cần rà soát:/).count(), 0)
      assert.equal(await page.getByRole('button',{name:'Chọn giấy tờ cần nộp',exact:true}).count(),student ? 0 : 1)
      assert.equal(h.requests.some(r => /giay-to\/\d+(?:\/|$)/.test(r.path)), false)
      if(student) { assert.equal(await row(page,16).count(),0); assert.equal(await row(page,18).count(),0) }
      await page.getByLabel('Tìm giấy tờ',{exact:true}).fill('don giai trinh')
      assert.equal(await page.locator('[data-document-id]').count(),1)
      await page.getByRole('button',{name:'Xóa lọc',exact:true}).click()
      await page.getByLabel('Lọc danh sách').selectOption('WAITING')
      assert.equal(await page.locator('[data-document-id]').count(),2)
      await page.getByLabel('Tìm giấy tờ',{exact:true}).fill('does-not-exist')
      await page.getByText('Không có giấy tờ phù hợp.',{exact:true}).waitFor()
      await page.getByRole('button',{name:'Xóa lọc',exact:true}).click()
      await capture(page,role.toLowerCase()+'-'+width)
      const opener = row(page,14).getByRole('button', { name: 'Mở Bằng tốt nghiệp THPT', exact: true })
      await opener.click()
      const dialog=page.getByRole('dialog')
      await dialog.getByRole('heading',{name:'File hiện hành',exact:true}).waitFor()
      assert.equal(h.requests.some(r=>r.path.endsWith('/lich-su')),false)
      assert.equal(await dialog.getByRole('tab').count(),3)
      await capture(page,role.toLowerCase()+'-drawer-file-'+width,true)
      if(!student) {
        await dialog.getByRole('tab',{name:'Bản giấy',exact:true}).click()
        assert.equal(await dialog.locator('form').count(),0)
        await dialog.getByText(/0\/3 bản/).waitFor()
        await capture(page,role.toLowerCase()+'-drawer-paper-'+width,true)
      }
      await dialog.getByRole('tab',{name:'Lịch sử',exact:true}).click()
      await dialog.getByText('Chưa có thay đổi.',{exact:true}).waitFor()
      await dialog.getByRole('button').last().focus(); await page.keyboard.press('Tab')
      assert.equal(await page.evaluate(()=>!!document.activeElement.closest('dialog')),true)
      await page.keyboard.press('Escape'); await dialog.waitFor({state:'hidden'})
      assert.equal(await opener.evaluate(el=>el===document.activeElement),true)
      clean(h)
    } finally { await h.close() }
  })
}

for(const role of ['ADMIN','STAFF']) test(role+': batch receipt, translation and review preserve revisions and payloads',async()=>{
  const h=await harness.fixture(role,390),{page}=h
  try {
    await openPaper(page);await receiptInput(page).fill('3')
    await page.getByLabel('Bản giấy đã nhận hợp lệ · CCCD',{exact:true}).check()
    await capture(page,role.toLowerCase()+'-receipt-form-390',true)
    await saveBatch(page).click();await expect(page.getByRole('dialog')).toHaveCount(0)
    const receipt=h.requests.find(r=>r.path.endsWith('/nhan-ban-theo-lo'))
    assert.deepEqual(receipt.payload.items,[{id:11,phien_ban_cap_nhat:1,ban_giay_hop_le:true,ban_giay:[{id:1,loai_ban:'BAN_SAO_CONG_CHUNG',so_can_nop:3,so_da_nhan:3,ap_dung:true}]}])
    assert.equal(h.workflows[0].thuoc_bo_tem,false)
    const area=page.getByRole('region',{name:'Dịch thuật công chứng',exact:true})
    await area.getByLabel('CCCD',{exact:true}).check()
    await area.getByLabel('Trạng thái dịch thuật công chứng',{exact:true}).selectOption('COMPLETED')
    await area.getByRole('button',{name:'Cập nhật 1 giấy tờ',exact:true}).click()
    await expect(row(page,11).locator('[data-label="Tiến độ xử lý"]')).toHaveText('Hoàn thành')
    assert.equal(h.requests.find(r=>r.path.endsWith('/dich-thuat-cong-chung')).payload.items[0].phien_ban_cap_nhat,2)
    await row(page,14).getByRole('checkbox').check()
    await batch(page).getByRole('button',{name:'Duyệt file hợp lệ',exact:true}).click()
    await saveBatch(page).click();await expect(page.getByRole('dialog')).toHaveCount(0)
    const review=h.requests.find(r=>r.path.endsWith('/duyet-theo-lo'))
    assert.equal(review.payload.items[0].phien_ban_giay_to_id,103)
    assert.equal(h.docs[3].trang_thai,'COMPLETED');clean(h)
  }finally{await h.close()}
})

test('Batch drawer preserves cancelled Escape/close drafts, blocks stale edits and returns focus',async()=>{
  const h=await harness.fixture('STAFF'),{page}=h
  try {
    await openPaper(page);await page.getByRole('button',{name:'Đóng chi tiết',exact:true}).click()
    await expect(batch(page).getByRole('button',{name:'Xác nhận nhận bản giấy',exact:true})).toBeFocused()
    await openPaper(page);const input=receiptInput(page);await input.fill('4')
    page.once('dialog',d=>d.dismiss());await page.keyboard.press('Escape');await expect(input).toHaveValue('4')
    page.once('dialog',d=>d.dismiss());await page.getByRole('button',{name:'Đóng chi tiết',exact:true}).click();await expect(input).toHaveValue('4')
    h.docs[0].phien_ban_cap_nhat++;h.workflows[0].phien_ban_cap_nhat++
    await refresh(page);await expect(input).toBeDisabled();await expect(input).toHaveValue('4');await expect(saveBatch(page)).toBeDisabled()
    await closeDiscard(page)
    await expect(batch(page).getByRole('button',{name:'Xác nhận nhận bản giấy',exact:true})).toBeDisabled()
    assert.equal(h.requests.some(r=>r.method!=='GET'),false);clean(h)
  }finally{await h.close()}
})

for(const failure of [422,409,503,'network']) test('Batch receipt error '+failure+': preserve draft and enforce safe retry',async()=>{
  const h=await harness.fixture('STAFF',390),{page}=h
  try {
    h.state.failWrite=failure;await openPaper(page);await receiptInput(page).fill('4')
    await saveBatch(page).click();await expect(batch(page).getByRole('alert').last()).toBeAttached()
    await expect(receiptInput(page)).toHaveValue('4');assert.equal(await saveBatch(page).isDisabled(),failure!==422)
    assert.equal(h.workflows[0].so_ban_da_nhan,2);await capture(page,'error-'+failure+'-390',true)
    if(failure===422){h.state.failWrite=null;await saveBatch(page).click();await expect(page.getByRole('dialog')).toHaveCount(0);assert.equal(h.workflows[0].so_ban_da_nhan,4)}
    else {await closeDiscard(page);await expect(batch(page).getByRole('button',{name:'Xác nhận nhận bản giấy',exact:true})).toBeDisabled();assert.equal(h.requests.filter(r=>r.method!=='GET').length,1)}
    clean(h)
  }finally{await h.close()}
})

test('Student batch upload validates files, stays public and preserves lazy read-only version history',async()=>{
  const h=await harness.fixture('STUDENT',390),{page}=h
  try {
    await openUpload(page,'STUDENT');await submitUpload(page,'STUDENT').click()
    assert.equal(h.requests.some(r=>r.method==='POST'),false)
    await expect(batch(page).getByRole('alert')).toContainText('Chọn file cho từng giấy tờ')
    await page.locator('input[type=file]').setInputFiles({name:'bad.exe',mimeType:'application/octet-stream',buffer:Buffer.from('bad')})
    await submitUpload(page,'STUDENT').click()
    await expect(batch(page).getByRole('alert')).toContainText('Chọn JPG/JPEG')
    assert.equal(h.docs[2].trang_thai,'NEEDS_SUPPLEMENT')
    await expect(submitUpload(page,'STUDENT')).toBeEnabled()
    await page.getByRole('button',{name:'Bỏ trang 1',exact:true}).click()
    await page.locator('input[type=file]').setInputFiles({name:'hoc-ba.pdf',mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4\nFixture only')})
    assert.equal(await page.getByLabel(/Ghi chú nội bộ/).count(),0)
    await submitUpload(page,'STUDENT').click();await uploadSaved(page,'STUDENT')
    assert.equal(h.docs[2].trang_thai,'SUBMITTED');assert.deepEqual(h.requests.filter(r=>r.method==='POST').map(r=>r.status),[422,201])
    await row(page,13).getByRole('button').click();await expect(page.getByRole('dialog').getByRole('heading',{name:'File hiện hành',exact:true})).toBeVisible()
    assert.equal(h.requests.some(r=>r.path.endsWith('/lich-su')),false)
    await page.getByRole('tab',{name:'Lịch sử',exact:true}).click();await expect(page.getByRole('dialog')).toContainText('Bộ scan 2')
    await expect(page.getByRole('dialog')).toContainText('Bộ scan 1');await expect(page.getByRole('dialog').locator('form')).toHaveCount(0);clean(h)
  }finally{await h.close()}
})

test('Read failure, history failure, closed dossier, denied staff and unavailable workflow are explicit', async () => {
  for (const options of [{ failRead: '/quy-trinh-buoc-03' }, { denied: true }, { closed: true }, { ready: false }, {}]) {
    const h = await harness.fixture(options.denied ? 'STAFF' : 'ADMIN', 390, options)
    const { page } = h
    try {
      if (options.denied || options.failRead) {
        await page.getByRole('alert').waitFor()
        assert.equal(await page.locator('[data-document-id]').count(), 0)
      } else if (options.closed) {
        assert.equal(await page.getByRole('button', { name: 'Tiếp nhận bản giấy', exact: true }).count(), 0)
        await row(page, 11).getByRole('button', { name: 'Mở CCCD', exact: true }).click()
        await page.getByRole('heading', { name: 'File hiện hành', exact: true }).waitFor()
        assert.equal(await page.getByRole('dialog').locator('form').count(), 0)
        assert.equal(await page.getByRole('button', { name: 'Tải file lên', exact: true }).count(), 0)
      } else if (options.ready === false) {
        await page.getByText(/Chưa xác định yêu cầu Bước 03 mới/).waitFor()
        assert.equal(await page.locator('[data-document-id]').count(), 10)
      } else {
        h.state.failRead = '/lich-su'
        await row(page, 11).getByRole('button', { name: 'Mở CCCD', exact: true }).click()
        await page.getByRole('tab', { name: 'Lịch sử', exact: true }).click()
        await page.getByRole('dialog').getByRole('alert').waitFor()
      }
      clean(h)
    } finally { await h.close() }
  }
})

test('View helpers preserve unknowns and use catalog codes for stamp warnings', () => {
  assert.equal(paperCount({ so_can_nop: 3, so_da_nhan: null }), '0/3 bản')
  assert.equal(paperCount({ so_can_nop: 3, so_da_nhan: 1 }), '1/3 bản')
  assert.equal(paperCount({ so_can_nop: 3, so_da_nhan: 3 }), '3/3 bản')
  assert.equal(paperCount({ so_can_nop: null, so_da_nhan: 0 }), 'Chưa thiết lập số lượng')
  assert.equal(hpStampDocument({ loai_giay_to: { ma_loai: 'BANG_DIEM_DAI_HOC' } }), true)
  assert.equal(hpStampDocument({ loai_giay_to: { ma_loai: 'BANG_TOT_NGHIEP_DAI_HOC' } }), true)
  assert.equal(yesNo(null), 'Chưa xác định')
  assert.equal(yesNo(false), 'Không')
  assert.equal(stampMismatch({ loai_giay_to: { ma_loai: 'CCCD' }, workflow: { thuoc_bo_tem: true } }), true)
  assert.equal(stampMismatch({ loai_giay_to: { ma_loai: 'HOC_BA' }, workflow: { thuoc_bo_tem: null } }), false)
  assert.equal(filterDocuments([{ id: 1, loai_giay_to: { ten_loai: 'Đơn giải trình' }, trang_thai: 'NOT_SUBMITTED' }], 'don', 'ALL', true).length, 1)
})

for (const role of ['ADMIN', 'STAFF']) test(role + ': checklist selection uses the same list and preserves stored file/configuration', async () => {
  const h = await harness.fixture(role, 390); const { page } = h
  try {
    await page.getByRole('button', { name: 'Chọn giấy tờ cần nộp', exact: true }).click()
    assert.equal(await page.locator('.b03-selection-list').count(), 1)
    assert.equal(await page.locator('.b03-selection-list input[type=number], .b03-selection-list textarea').count(),0)
    await page.getByLabel('Chọn CCCD', { exact: true }).uncheck()
    await page.getByLabel('Chọn Nghề nghiệp bố mẹ', { exact: true }).check()
    await capture(page, role.toLowerCase() + '-checklist-390')
    await page.getByRole('button', { name: 'Lưu danh sách', exact: true }).click()
    await page.getByRole('button', { name: 'Chọn giấy tờ cần nộp', exact: true }).waitFor()
    await page.locator('#giay-to-ho-so[aria-busy=false]').waitFor()
    assert.equal(h.docs[0].yeu_cau_nop, false)
    assert.equal(h.docs[7].yeu_cau_nop, true)
    assert.equal(h.workflows[0].thuoc_bo_tem, false)
    assert.ok(h.docs[0].phien_ban_hien_tai)
    assert.equal(h.requests.find(r => r.path.endsWith('/checklist')).payload.items.length, 10)
    await row(page, 11).getByRole('button', { name: /^Mở / }).click()
    await page.getByRole('heading', { name: 'File hiện hành', exact: true }).waitFor()
    assert.equal(await page.getByRole('button', { name: 'Tải file lên', exact: true }).count(), 0)
    clean(h)
  } finally { await h.close() }
})

test('Checklist failure preserves choices and requires reload after uncertain response', async () => {
  const h = await harness.fixture('STAFF', 390); const { page } = h
  try {
    await page.getByRole('button', { name: 'Chọn giấy tờ cần nộp', exact: true }).click()
    const choice = page.getByLabel('Chọn CCCD', { exact: true })
    await choice.uncheck(); h.state.failWrite = 503
    await page.getByRole('button', { name: 'Lưu danh sách', exact: true }).click()
    await page.getByText(/Bản nháp được giữ/).waitFor()
    assert.equal(await choice.isChecked(), false)
    assert.equal(await page.getByRole('button', { name: 'Lưu danh sách', exact: true }).isDisabled(), true)
    assert.equal(h.docs[0].yeu_cau_nop, true)
    clean(h)
  } finally { await h.close() }
})

for (const role of ['ADMIN', 'STAFF', 'STUDENT']) test(role + ': notification opens the exact document and becomes read', async () => {
  const h = await harness.fixture(role, 390); const { page } = h
  try {
    await page.getByRole('link', { name: 'Thông báo', exact: true }).click()
    await page.getByRole('region', { name: 'Thông báo giấy tờ' }).getByText('Học bạ: trang cuối bị mờ', { exact: true }).waitFor()
    await capture(page, role.toLowerCase() + '-notifications-390')
    await page.getByRole('link', { name: 'Xem giấy tờ', exact: true }).click()
    await page.getByRole('dialog').getByRole('heading', { name: 'Học bạ THPT', exact: true }).waitFor()
    assert.equal(h.state.notices[0].da_doc, true)
    assert.equal(h.requests.filter(r => r.path === '/api/thong-bao/1/da-doc').length, 1)
    clean(h)
  } finally { await h.close() }
})

test('Returning from file picker keeps the draft; a changed revision on focus blocks writes', async () => {
  const h = await harness.fixture('STUDENT', 390)
  const { page } = h
  try {
    await openUpload(page,'STUDENT')
    await page.locator('input[type=file]').setInputFiles({ name: 'hoc-ba.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\nFixture only') })
    async function returnToWindow() {
      await Promise.all([page.waitForResponse(response => response.url().includes('/giay-to?page=2')), page.evaluate(() => window.dispatchEvent(new Event('focus')))])
      await page.locator('#giay-to-ho-so[aria-busy=false]').waitFor()
    }
    await returnToWindow()
    assert.equal(await submitUpload(page,'STUDENT').isEnabled(), true)
    assert.equal(await page.locator('.scan-files li > span').last().textContent(), 'Trang 1 · hoc-ba.pdf')
    h.docs[2].phien_ban_cap_nhat++; h.workflows[2].phien_ban_cap_nhat++
    await returnToWindow()
    assert.equal(await submitUpload(page,'STUDENT').isDisabled(), true)
    assert.equal(await page.locator('.scan-files li > span').last().textContent(), 'Trang 1 · hoc-ba.pdf')
    await closeDiscard(page)
    assert.equal(h.requests.some(request => request.method !== 'GET'), false)
    clean(h)
  } finally { await h.close() }
})

test('Staff drafts survive focus refresh; loss of access or dossier closure blocks saving', async () => {
  for (const change of ['denied', 'closed']) {
    const h = await harness.fixture('STAFF', 390)
    const { page } = h
    try {
      await openPaper(page)
      const input = receiptInput(page)
      await input.fill('4')
      async function refreshOnFocus() {
        await Promise.all([page.waitForResponse(response => response.url().includes('/quy-trinh-buoc-03')), page.evaluate(() => window.dispatchEvent(new Event('focus')))])
        await page.locator('#giay-to-ho-so[aria-busy=false]').waitFor()
      }
      await refreshOnFocus()
      assert.equal(await input.inputValue(), '4')
      assert.equal(await input.isEnabled(), true)
      h.state[change] = true
      await refreshOnFocus()
      assert.equal(await input.inputValue(), '4')
      assert.equal(await input.isDisabled(), true)
      assert.equal(await saveBatch(page).isDisabled(), true)
      assert.equal(h.requests.some(request => request.method !== 'GET'), false)
      await closeDiscard(page)
      clean(h)
    } finally { await h.close() }
  }
})




test('Checklist drafts never send requests; batch selection follows eligibility across filters',async()=>{
  const h=await harness.fixture('STAFF',1440),{page}=h
  try {
    await page.getByRole('button',{name:'Chọn giấy tờ cần nộp',exact:true}).click()
    const all=page.getByLabel('Chọn tất cả / Bỏ chọn tất cả',{exact:true})
    assert.equal(await all.evaluate(el=>el.indeterminate),true)
    await all.uncheck();assert.equal(h.requests.some(r=>r.method!=='GET'),false)
    await all.check();await page.getByRole('button',{name:'Lưu danh sách',exact:true}).click()
    await expect(page.getByRole('button',{name:'Chọn giấy tờ cần nộp',exact:true})).toBeVisible()
    const save=h.requests.find(r=>r.path.endsWith('/checklist'))
    assert.equal(save.payload.items.length,10);assert.ok(save.payload.items.every(r=>r.yeu_cau_nop))
    assert.deepEqual(Object.keys(save.payload.items[0]).sort(),['id','phien_ban_cap_nhat','yeu_cau_nop'])
    const select=page.getByLabel('Chọn tất cả giấy tờ có thể thao tác đang hiển thị',{exact:true})
    await page.getByLabel('Tìm giấy tờ',{exact:true}).fill('CCCD');await select.check()
    await page.getByRole('button',{name:'Xóa lọc',exact:true}).click()
    await expect(row(page,11).getByRole('checkbox')).toBeChecked();await expect(row(page,14).getByRole('checkbox')).not.toBeChecked()
    await select.check();await expect(batch(page)).toContainText('Đã chọn 3 giấy tờ')
    await expect(row(page,12).getByRole('checkbox')).toBeDisabled()
    assert.equal(h.requests.filter(r=>r.method!=='GET').length,1);clean(h)
  }finally{await h.close()}
})

test('One stamp area lists the academic pair and blocks yellow/purple before requirements pass', async () => {
  const h=await harness.fixture('ADMIN');const {page}=h
  try {
    const area=page.getByRole('region',{name:'Tiến độ tem và hoàn thiện',exact:true})
    assert.equal(await area.count(),1)
    assert.equal(await area.getByRole('combobox').count(),0)
    assert.equal(await area.getByRole('button',{name:'Lưu bộ tem',exact:true}).count(),0)
    assert.equal(await area.getByText(/Bộ tem:|Chưa có bộ giấy tờ|Hướng dẫn tem được ghi/).count(),0)
    assert.equal(await area.getByText('CCCD',{exact:true}).count(),0)
    assert.equal(await area.getByRole('button',{name:'Cập nhật tem vàng',exact:true}).isDisabled(),true)
    assert.equal(await area.getByRole('button',{name:'Cập nhật tem tím',exact:true}).isDisabled(),true)
    clean(h)
  } finally { await h.close() }
})

for(const role of ['ADMIN','STAFF']) test(role+': review batch configures paper requirements before receipt',async()=>{
  const h=await harness.fixture(role,390),{page}=h
  try {
    Object.assign(h.workflows[3],{so_ban_can_nop:null,ban_giay:[],da_yeu_cau_ban_giay:false,dich_thuat:'NOT_STARTED',cong_chung:'NOT_STARTED'})
    await refresh(page);await row(page,14).getByRole('checkbox').check()
    await batch(page).getByRole('button',{name:'Duyệt file hợp lệ',exact:true}).click()
    await page.getByLabel('Số bản giấy cần nộp · Bằng tốt nghiệp THPT',{exact:true}).fill('3')
    await page.getByRole('textbox',{name:/^Hướng dẫn nộp · Bằng tốt nghiệp THPT/}).fill('Bản gốc')
    assert.equal(h.requests.some(r=>r.method!=='GET'),false)
    await saveBatch(page).click();await expect(page.getByRole('dialog')).toHaveCount(0)
    const write=h.requests.find(r=>r.path.endsWith('/duyet-theo-lo'))
    assert.deepEqual(write.payload.items,[{id:14,phien_ban_cap_nhat:1,phien_ban_giay_to_id:103,thao_tac:'DUYET',noi_dung:'File scan hợp lệ.',so_ban_can_nop:3,huong_dan_nop:'Bản gốc'}])
    await openPaper(page,14)
    await page.getByLabel('Loại bản · Bằng tốt nghiệp THPT · 1',{exact:true}).selectOption('BAN_GOC')
    await page.getByLabel('Tổng đã nhận · Bằng tốt nghiệp THPT · 1',{exact:true}).fill('3')
    await page.getByLabel('Bản giấy đã nhận hợp lệ · Bằng tốt nghiệp THPT',{exact:true}).check()
    await saveBatch(page).click();await expect(page.getByRole('dialog')).toHaveCount(0)
    await expect(row(page,14)).toContainText('Đã nhận đủ bản giấy')
    await expect(row(page,14).locator('[data-label="Tiến độ xử lý"]')).toHaveText('Chờ xử lý')
    await expect(row(page,14).getByRole('checkbox')).toBeDisabled();clean(h)
  }finally{await h.close()}
})

test('History hides checklist toggles and identical transitions while retaining meaningful events', async () => {
  const h=await harness.fixture('ADMIN');const {page}=h;
  try {
    h.history.set(11,[{id:1,su_kien:'CHON_YEU_CAU',trang_thai_truoc:'COMPLETED',trang_thai_sau:'COMPLETED'}, {id:2,su_kien:'YEU_CAU_BAN_GIAY',trang_thai_truoc:'COMPLETED',trang_thai_sau:'COMPLETED',noi_dung_cong_khai:'Vui lòng nộp 3 bản giấy.'}]);
    await row(page,11).getByRole('button',{name:'Mở CCCD',exact:true}).click();
    await page.getByRole('tab',{name:'Lịch sử',exact:true}).click();
    await page.getByRole('dialog').getByText('Ghi chú',{exact:true}).click();
    await page.getByText('Vui lòng nộp 3 bản giấy.',{exact:true}).waitFor();
    assert.equal(await page.getByText('Điều chỉnh danh sách',{exact:true}).count(),0);
    assert.equal(await page.getByText('Đã duyệt → Đã duyệt',{exact:true}).count(),0);
    assert.equal(h.history.get(11).length,2);
    clean(h);
  } finally { await h.close() }
});

for (const role of ['ADMIN','STAFF','STUDENT']) test(role + ': ordered scan set can add, remove and reorder files before one upload', async () => {
  const h=await harness.fixture(role,390);const {page}=h;
  try {
    await openUpload(page,role);
    const input=page.locator('input[type=file]');
    const png=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jSxkAAAAASUVORK5CYII=','base64');
    await input.setInputFiles([{name:'front.png',mimeType:'image/png',buffer:png},{name:'back.pdf',mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4\nBack')}]);
    await input.setInputFiles({name:'extra.pdf',mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4\nExtra')});
    assert.equal(await page.locator('.scan-files li').count(),3);
    await page.getByRole('button',{name:'Bỏ trang 3',exact:true}).click();
    await page.getByRole('button',{name:'Đưa trang 2 lên',exact:true}).click();
    assert.deepEqual(await page.locator('.scan-files li > span:last-of-type').allTextContents(),['Trang 1 · back.pdf','Trang 2 · front.png']);
    await submitUpload(page,role).click();await uploadSaved(page,role);
    const writes=h.requests.filter(r=>r.method==='POST');assert.equal(writes.length,1);assert.ok(writes[0].multipart.indexOf('back.pdf')<writes[0].multipart.indexOf('front.png'));
    assert.match(writes[0].multipart,role==='STUDENT'?/name="items\[0\]\[files\]\[\]"/:/name="files\[\]"/);clean(h);
  }finally{await h.close()}
});
for (const role of ['ADMIN','STAFF']) test(role + ': translation batch only selects eligible documents and updates both steps once',async()=>{
  const h=await harness.fixture(role);const {page}=h;
  try{
    for(const i of [0,2]){h.docs[i].trang_thai='COMPLETED';Object.assign(h.workflows[i],{so_ban_da_nhan:3,du_ban:true,ban_giay_hop_le:true});}
    await page.getByRole('button',{name:'Tải lại giấy tờ',exact:true}).click();await page.locator('#giay-to-ho-so[aria-busy=false]').waitFor();
    const area=page.getByRole('region',{name:'Dịch thuật công chứng',exact:true});
    assert.equal(await area.getByLabel('Bằng tốt nghiệp THPT',{exact:true}).isDisabled(),true);
    await area.getByLabel('Chọn các giấy tờ đủ điều kiện',{exact:true}).check();
    h.docs[3].phien_ban_cap_nhat++; h.workflows[3].phien_ban_cap_nhat++;
    await Promise.all([page.waitForResponse(r=>r.url().includes('/giay-to?page=2')),page.evaluate(()=>window.dispatchEvent(new Event('focus')))]);
    await page.locator('#giay-to-ho-so[aria-busy=false]').waitFor();
    assert.equal(await area.getByRole('alert').count(),0,'An unselected document must not invalidate the chosen batch');
    await area.getByLabel('Trạng thái dịch thuật công chứng',{exact:true}).selectOption('COMPLETED');
    await area.getByRole('button',{name:'Cập nhật 2 giấy tờ',exact:true}).click();
    await page.getByText('Đã cập nhật dịch thuật công chứng.',{exact:true}).waitFor();
    const write=h.requests.find(r=>r.path.endsWith('/dich-thuat-cong-chung'));assert.deepEqual(write.payload.items.map(r=>r.id),[11,13]);
    assert.equal(h.workflows[0].dich_thuat,'COMPLETED');assert.equal(h.workflows[0].cong_chung,'COMPLETED');clean(h);
  }finally{await h.close()}
});

for (const role of ['ADMIN','STAFF','STUDENT']) test(role + ': document tabs retain loaded data and unrelated updates do not invalidate the drawer', async () => {
  const h=await harness.fixture(role); const {page}=h;
  try {
    await row(page,11).getByRole('button',{name:'Mở CCCD',exact:true}).click();
    await page.getByRole('heading',{name:'File hiện hành',exact:true}).waitFor();
    await page.getByRole('tab',{name:'Lịch sử',exact:true}).click();
    await page.getByRole('heading',{name:'Lịch sử file',exact:true}).waitFor();
    await page.getByText('Bộ scan 1 · Chấp nhận',{exact:false}).count();
    await page.locator('.document-drawer .dk-history').first().waitFor();
    const reads=()=>h.requests.filter(r=>r.method==='GET' && /giay-to\/11(?:$|\/phien-ban|\/lich-su)/.test(r.path)).length;
    const before=reads();
    for (let i=0;i<2;i++) {
      await page.getByRole('tab',{name:'File',exact:true}).click();
      await page.getByRole('heading',{name:'File hiện hành',exact:true}).waitFor();
      assert.equal(await page.getByText('Đang tải chi tiết…',{exact:true}).count(),0);
      await page.getByRole('tab',{name:role==='STUDENT'?'Bản giấy':'Bản giấy',exact:true}).click();
      await page.getByRole('tab',{name:'Lịch sử',exact:true}).click();
    }
    assert.equal(reads(),before,'Switching tabs must not remount/refetch document panels');
    h.docs[2].phien_ban_cap_nhat++; h.workflows[2].phien_ban_cap_nhat++;
    await Promise.all([page.waitForResponse(r=>r.url().includes('/giay-to?page=2')),page.evaluate(()=>window.dispatchEvent(new CustomEvent('ho-so:nguon-thay-doi',{detail:'2'})))]);
    await page.locator('#giay-to-ho-so[aria-busy=false]').waitFor();
    assert.equal(await page.getByRole('dialog').getByText(/Dữ liệu hoặc quyền truy cập có thể đã thay đổi/).count(),0);
    assert.equal(reads(),before); clean(h);
  } finally { await h.close() }
});

test('Translation labels require applicable rules and approved scan with valid paper',()=>{
  const ready={scan_da_duyet:true,du_ban:true,ban_giay_hop_le:true,can_dich_thuat:true,can_cong_chung:true};
  for(const [state,label] of [['NOT_STARTED','Chờ xử lý'],['PROCESSING','Đang xử lý'],['COMPLETED','Hoàn thành']]) {
    assert.equal(translationStatus({...ready,dich_thuat_cong_chung:state}),label);
    for(const field of ['scan_da_duyet','du_ban','ban_giay_hop_le']) assert.equal(translationStatus({...ready,[field]:false,dich_thuat_cong_chung:state}),null);
    assert.equal(translationStatus({...ready,can_dich_thuat:false,can_cong_chung:false,dich_thuat_cong_chung:state}),null);
  }
  assert.equal(translationStatus({...ready,co_the_dich_cong_chung:false,dich_thuat_cong_chung:'NOT_STARTED'}),null);
});
for(const role of ['ADMIN','STAFF','STUDENT']) for(const width of [1440,390]) test(role+' '+width+': translation labels preserve overall completion and hide stamp membership',async()=>{
  const h=await harness.fixture(role,width);const {page}=h;
  try {
    for(const [i,state] of [[0,'NOT_STARTED'],[2,'PROCESSING'],[3,'COMPLETED']]) {
      h.docs[i].trang_thai='COMPLETED';Object.assign(h.workflows[i],{so_ban_da_nhan:3,du_ban:true,ban_giay_hop_le:true,dich_thuat:state,cong_chung:state});
    }
    await page.getByRole('button',{name:'Tải lại giấy tờ',exact:true}).click();await page.locator('#giay-to-ho-so[aria-busy=false]').waitFor();
    for(const [id,label] of [[11,'Chờ xử lý'],[13,'Đang xử lý'],[14,'Chờ công đoạn tem']]) {
      await expect(row(page,id).locator('[data-label="Tiến độ xử lý"]')).toHaveText(label)
    }
    await expect(page.getByRole('region',{name:'Tổng quan Bước 03'})).toContainText('Chưa hoàn tất')
    await expect(row(page,12).locator('[data-label="Tiến độ xử lý"]')).toHaveText('Chờ đủ điều kiện')
    if(role!=='STUDENT') await expect(page.getByRole('button',{name:'Cập nhật tem tím',exact:true})).toBeDisabled()
    await capture(page,role.toLowerCase()+'-translation-status-'+width)
    await row(page,11).getByRole('button',{name:'Mở CCCD',exact:true}).click()
    await page.getByRole('tab',{name:'Bản giấy',exact:true}).click()
    await expect(page.getByRole('dialog').getByRole('heading',{name:'Đã nhận đủ bản giấy',exact:true})).toBeVisible()
    await expect(page.getByRole('dialog').locator('form')).toHaveCount(0)
    await expect(page.getByRole('dialog').getByRole('button',{name:'Dịch thuật công chứng',exact:true})).toHaveCount(0)
    clean(h);
  } finally {await h.close()}
});
