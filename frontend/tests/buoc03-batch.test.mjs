import test from 'node:test'
import assert from 'node:assert/strict'
import {mkdir,writeFile} from 'node:fs/promises'
import {fileURLToPath} from 'node:url'
import {chromium,expect} from 'playwright/test'
import {batchHarness} from './support/buoc03-batch-harness.mjs'
const output=fileURLToPath(new URL('../../work/buoc03-refinement-qa/',import.meta.url))
const row=(page,id)=>page.locator('[data-document-id="'+id+'"]')
const batch=page=>page.getByRole('region',{name:'Thao tác giấy tờ đã chọn'})
const dialog=page=>page.getByRole('dialog')
const translation=page=>page.getByRole('region',{name:'Dịch thuật công chứng',exact:true})
const select=async(page,ids)=>{for(const id of ids)await row(page,id).getByRole('checkbox').check()}
async function setup(t,scenario=''){
 const h=await batchHarness({scenario});t.after(()=>h.close());const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close());await mkdir(output,{recursive:true});const errors=[]
 async function pageFor(role){const context=await browser.newContext({viewport:{width:1440,height:1000},timezoneId:'Asia/Ho_Chi_Minh'});await context.route('**/*',route=>new URL(route.request().url()).origin===h.origin?route.continue():route.abort());const page=await context.newPage();page.on('pageerror',e=>errors.push(e.message));await page.goto(h.origin+'/__batch__?role='+role);await expect(page.getByRole('region',{name:'Tổng quan Bước 03'})).toBeVisible();return page}
 return {h,errors,pageFor}
}
async function detailIsReadOnly(page,id){
 await row(page,id).getByRole('button').click();await expect(dialog(page).getByRole('heading',{name:'File hiện hành',exact:true})).toBeVisible();await expect(dialog(page).locator('form')).toHaveCount(0)
 await dialog(page).getByRole('tab',{name:'Bản giấy',exact:true}).click();await expect(dialog(page).locator('form')).toHaveCount(0);await expect(dialog(page).getByRole('button',{name:/Tiếp nhận|Duyệt|Yêu cầu|Dịch thuật|Tải file/})).toHaveCount(0)
}
async function layout(page,name){
 for(const width of [1440,390]){await page.setViewportSize({width,height:1000});assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));if(width===1440){const widths=await page.locator('.b03-unified-table thead th').evaluateAll(cells=>cells.map(cell=>cell.getBoundingClientRect().width));assert.ok(widths.slice(1).every(n=>n>95));assert.ok(await page.getByRole('region',{name:'Tổng quan Bước 03'}).evaluate(el=>el.getBoundingClientRect().height<110))}await page.screenshot({path:output+name+'-'+width+'.png',fullPage:true})}
}
test('B03 compact checklist: partial multiple-file uploads, one modal receipt flow, original translation form and three roles',{timeout:120000},async t=>{
 const {h,errors,pageFor}=await setup(t);const student=await pageFor('STUDENT'),staff=await pageFor('STAFF'),admin=await pageFor('ADMIN')
 async function upload(ids){await select(student,ids);await expect(dialog(student)).toHaveCount(0);await expect(batch(student).locator('form')).toHaveCount(0);await batch(student).getByRole('button',{name:'Tải file đã chọn',exact:true}).click();for(const id of ids)await student.locator('#batch-files-'+id).setInputFiles((id===2?['trang-1.pdf','trang-2.pdf']:['scan.pdf']).map(name=>({name,mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4\nFixture only')})));await dialog(student).getByRole('button',{name:'Gửi '+ids.length+' loại giấy tờ',exact:true}).click();await expect(dialog(student)).toHaveCount(0);await expect(row(student,ids[0])).toContainText('Chờ HP kiểm tra')}
 await upload([1,2,3]);await expect(row(student,4)).toContainText('Chưa tải file')
 await detailIsReadOnly(student,2);await dialog(student).getByRole('tab',{name:'File',exact:true}).click();await expect(dialog(student)).toContainText('2 file');await dialog(student).getByRole('button',{name:'Đóng chi tiết',exact:true}).click()
 await staff.reload();await select(staff,[1,2,3]);await expect(batch(staff).locator('form')).toHaveCount(0);await expect(dialog(staff)).toHaveCount(0)
 await batch(staff).getByRole('button',{name:'Duyệt file hợp lệ',exact:true}).click()
 await dialog(staff).getByLabel('Số bản giấy cần nộp · CCCD',{exact:true}).fill('4');await dialog(staff).getByLabel('Số bản giấy cần nộp · Học bạ',{exact:true}).fill('2');await dialog(staff).getByLabel('Hướng dẫn nộp · Học bạ',{exact:true}).fill('Mang 2 bản sao công chứng đến HP.')
 await dialog(staff).getByLabel('Kết quả · Giấy khai sinh',{exact:true}).selectOption('TU_CHOI');await dialog(staff).getByLabel('Lý do bổ sung chung',{exact:true}).fill('Ảnh mờ, vui lòng chụp lại.')
 await staff.setViewportSize({width:390,height:1000});await staff.screenshot({path:output+'review-mobile.png'});assert.ok(await dialog(staff).evaluate(el=>el.scrollWidth<=el.clientWidth+1));await staff.setViewportSize({width:1440,height:1000})
 await dialog(staff).getByRole('button',{name:'Lưu kết quả 3 giấy tờ',exact:true}).click();await expect(dialog(staff)).toHaveCount(0)
 await expect(row(staff,1)).toContainText('Chờ nộp bản giấy');await expect(row(staff,3)).toContainText('Cần bổ sung file');await expect(translation(staff).getByLabel('CCCD',{exact:true})).toBeDisabled()
 await select(staff,[1,2]);await batch(staff).getByRole('button',{name:'Xác nhận nhận bản giấy',exact:true}).click()
 for(const [name,type,count]of [['CCCD','BAN_GOC','4'],['Học bạ','BAN_SAO_CONG_CHUNG','1']]){await dialog(staff).getByLabel('Loại bản · '+name+' · 1',{exact:true}).selectOption(type);await dialog(staff).getByLabel('Tổng đã nhận · '+name+' · 1',{exact:true}).fill(count);await dialog(staff).getByLabel('Bản giấy đã nhận hợp lệ · '+name,{exact:true}).check()}
 await staff.setViewportSize({width:390,height:1000});await staff.screenshot({path:output+'receipt-mobile.png'});assert.ok(await dialog(staff).evaluate(el=>el.scrollWidth<=el.clientWidth+1));await staff.setViewportSize({width:1440,height:1000})
 await dialog(staff).getByRole('button',{name:'Lưu kết quả 2 giấy tờ',exact:true}).click();await expect(dialog(staff)).toHaveCount(0)
 await expect(row(staff,1)).toContainText('Đã nhận đủ bản giấy');await expect(row(staff,1)).toContainText('Chờ xử lý');await expect(row(staff,2)).toContainText('Chưa nhận đủ bản giấy');await expect(translation(staff).getByLabel('Học bạ',{exact:true})).toBeDisabled()
 await translation(staff).getByLabel('CCCD',{exact:true}).check();await translation(staff).getByLabel('Trạng thái dịch thuật công chứng',{exact:true}).selectOption('PROCESSING');await translation(staff).getByRole('button',{name:'Cập nhật 1 giấy tờ',exact:true}).click();await expect(row(staff,1)).toContainText('Đang xử lý')
 await select(staff,[2]);await batch(staff).getByRole('button',{name:'Xác nhận nhận bản giấy',exact:true}).click();await dialog(staff).getByLabel('Tổng đã nhận · Học bạ · 1',{exact:true}).fill('2');await dialog(staff).getByRole('button',{name:'Lưu kết quả 1 giấy tờ',exact:true}).click();await expect(dialog(staff)).toHaveCount(0);await expect(row(staff,2)).toContainText('Chờ xử lý')
 await student.reload();await expect(row(student,1).getByRole('checkbox')).toBeDisabled();await upload([3])
 for(const [role,page]of [['ADMIN',admin],['STAFF',staff],['STUDENT',student]]){
  await page.reload();await expect(row(page,1)).toContainText('Đã nhận đủ bản giấy');await expect(row(page,1)).toContainText('Đang xử lý');await expect(row(page,2)).toContainText('Chờ xử lý');await expect(page.getByRole('button',{name:'Tiếp nhận bản giấy',exact:true})).toHaveCount(0)
  await detailIsReadOnly(page,1);await expect(dialog(page)).toContainText('4/4 bản');await expect(dialog(page)).toContainText('Bản gốc');await dialog(page).getByRole('tab',{name:'Lịch sử',exact:true}).click();await expect(dialog(page).getByRole('heading',{name:'Lịch sử xử lý',exact:true})).toBeVisible();await expect(dialog(page)).toContainText('Bộ scan 1');await dialog(page).getByRole('button',{name:'Đóng chi tiết',exact:true}).click();await layout(page,role.toLowerCase())
 }
 await admin.getByRole('button',{name:'Chọn giấy tờ cần nộp',exact:true}).click();await admin.getByLabel('Chọn Hộ chiếu',{exact:true}).uncheck();await admin.getByRole('button',{name:'Lưu danh sách',exact:true}).click();await expect(admin.getByRole('button',{name:'Lưu danh sách',exact:true})).toHaveCount(0);await student.reload();await expect(row(student,5)).toHaveCount(0)
 assert.deepEqual(errors,[]);assert.ok(h.requests.every(r=>r.status<400),JSON.stringify(h.requests.filter(r=>r.status>=400)));await writeFile(output+'batch-results.json',JSON.stringify({errors,requests:h.requests},null,2))
})
test('B03 legacy 4/4 and original stamp form: waiting, explicit actual date, history and no automatic completion',{timeout:90000},async t=>{
 const {h,errors,pageFor}=await setup(t,'ready');const staff=await pageFor('STAFF'),student=await pageFor('STUDENT'),admin=await pageFor('ADMIN')
 for(const page of [staff,student,admin]){await expect(row(page,1)).toContainText('Đã nhận đủ bản giấy');await expect(row(page,1)).toContainText('Chờ xử lý');await detailIsReadOnly(page,1);await expect(dialog(page)).toContainText('4/4 bản');await dialog(page).getByRole('button',{name:'Đóng chi tiết',exact:true}).click()}
 const yellow=staff.getByRole('region',{name:'Tiến độ tem và hoàn thiện'}).locator('article').filter({hasText:'Xin tem vàng'});await expect(yellow).toContainText('Chưa bắt đầu');await expect(staff.getByRole('button',{name:'Cập nhật tem tím',exact:true})).toBeDisabled()
 await staff.getByRole('button',{name:'Cập nhật tem vàng',exact:true}).click();await dialog(staff).getByLabel('Trạng thái',{exact:true}).selectOption('PROCESSING');const dateInput=dialog(staff).getByLabel('Ngày xin tem *',{exact:true});await expect(dateInput).toHaveValue('');await expect(dateInput).toHaveAttribute('required','')
 const date='2026-10-01T09:15';await dateInput.fill(date);await dialog(staff).getByLabel('Nội dung học sinh được xem',{exact:true}).fill('HP đã bắt đầu xin tem vào ngày thực tế.');await staff.setViewportSize({width:390,height:1000});await staff.screenshot({path:output+'stamp-date-mobile.png'});await dialog(staff).getByRole('button',{name:'Lưu tiến độ',exact:true}).click();await expect(dialog(staff)).toHaveCount(0);await expect(yellow).toContainText('Đang xử lý');await expect(yellow).toContainText('1/10/2026')
 await staff.getByRole('button',{name:'Cập nhật tem vàng',exact:true}).click();await expect(dialog(staff).getByLabel('Ngày xin tem *',{exact:true})).toHaveValue(date);await dialog(staff).getByRole('button',{name:'Đóng chi tiết',exact:true}).click()
 await student.reload();await expect(student.getByRole('region',{name:'Tiến độ tem và hoàn thiện'})).toContainText('Đang xử lý');await expect(student.getByRole('button',{name:/Cập nhật tem/})).toHaveCount(0);await expect(student.getByRole('region',{name:'Tổng quan Bước 03'})).toContainText('Chưa hoàn tất')
 assert.equal(h.requests.filter(r=>r.method==='PATCH'&&r.url.endsWith('/tien-do/116')).length,1);assert.deepEqual(errors,[]);assert.ok(h.requests.every(r=>r.status<400),JSON.stringify(h.requests.filter(r=>r.status>=400)));await writeFile(output+'stamp-results.json',JSON.stringify({errors,requests:h.requests},null,2))
})

test('TOPIK is selectable and Student sees it only when required',{timeout:90000},async t=>{
 const {h,errors,pageFor}=await setup(t),staff=await pageFor('STAFF'),student=await pageFor('STUDENT')
 await staff.getByRole('button',{name:'Chọn giấy tờ cần nộp',exact:true}).click()
 const topik=staff.getByLabel('Chọn Chứng chỉ TOPIK',{exact:true})
 await expect(topik).toBeVisible();await topik.uncheck()
 await staff.getByRole('button',{name:'Lưu danh sách',exact:true}).click()
 await expect(staff.getByRole('button',{name:'Lưu danh sách',exact:true})).toHaveCount(0)
 await student.reload();await expect(row(student,6)).toHaveCount(0)
 await staff.getByRole('button',{name:'Chọn giấy tờ cần nộp',exact:true}).click();await topik.check()
 await staff.getByRole('button',{name:'Lưu danh sách',exact:true}).click()
 await expect(staff.getByRole('button',{name:'Lưu danh sách',exact:true})).toHaveCount(0)
 await student.reload();await expect(row(student,6)).toContainText('Chứng chỉ TOPIK')
 await expect(student.getByRole('button',{name:'Chọn giấy tờ cần nộp',exact:true})).toHaveCount(0)
 assert.deepEqual(errors,[]);assert.ok(h.requests.every(r=>r.status<400))
})
