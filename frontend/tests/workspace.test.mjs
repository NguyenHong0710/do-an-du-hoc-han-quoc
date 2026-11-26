import test from 'node:test'
import assert from 'node:assert/strict'
import { mkdir } from 'node:fs/promises'
import { chromium, expect } from 'playwright/test'
import { buoc02Harness } from './support/buoc02-harness.mjs'

test('workspace roles, scoped totals, profile editing, exact notification and responsive navigation', {timeout:120000}, async t=>{
  const h=await buoc02Harness({scenario:'supplement',appRoutes:true});t.after(()=>h.close())
  const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  const created=await h.api('STAFF','POST','/ho-so-du-hoc/1/giay-to-bo-sung',{
    dang_ky_truong_id:1,ma_yeu_cau:'BS-DASH',ten_yeu_cau:'Bổ sung hai mặt giấy xác nhận',mo_ta:'Nộp đầy đủ hai mặt, hình ảnh rõ nét.',
    ngay_yeu_cau_bo_sung:h.now,han_bo_sung:new Date(Date.parse(h.now)+86400000).toISOString().replace(/\.\d{3}Z$/,'+00:00'),nguon_tai_lieu:'RIENG',yeu_cau_ban_giay:false,
  });assert.equal(created.status,201,JSON.stringify(created.data))
  await mkdir('../audits/staff-navigation-20261028',{recursive:true})
  const errors=[]
  for(const role of ['STAFF','STUDENT']){
    const context=await browser.newContext({viewport:{width:1440,height:1100}})
    await context.route('**/*',route=>new URL(route.request().url()).origin===h.origin?route.continue():route.abort())
    let profile={nguoi_dung:{email:'student@fixture.test'},ho_ten:'Học viên kiểm thử',cho_phep_chinh_sua:true,phien_ban_ho_so:1}
    const writes=[]
    await context.route('**/api/student/ho-so-ca-nhan**',async route=>{
      const request=route.request(), url=new URL(request.url())
      if(url.pathname.endsWith('/danh-muc'))return route.fulfill({json:{success:true,data:{systems:[],industries:[],regions:[]}}})
      if(request.method()==='PATCH'){const payload=request.postDataJSON();writes.push(payload);profile={...profile,...payload,phien_ban_ho_so:2}}
      await route.fulfill({json:{success:true,data:profile,message:'Đã lưu thông tin cá nhân.'}})
    })
    const page=await context.newPage();page.on('pageerror',e=>errors.push(e.message));page.on('dialog',d=>d.accept())
    await page.goto(`${h.origin}/__b02__/${role==='STUDENT'?'hoc-sinh':'staff'}?role=${role}`)
    await expect(page.getByRole('heading',{name:role==='STAFF'?'Công việc của tôi':'Không gian của tôi',exact:true})).toBeVisible()
    await expect(page.getByRole('heading',{name:role==='STUDENT'?'Tiến độ hồ sơ':'Tiến độ · HS20260001'})).toBeVisible()
    await expect(page.locator('.hp-action-alert')).toHaveCount(0)
    assert.ok(!await page.getByText('HS20260002',{exact:true}).count())
    if(role==='STAFF'){
      const overview=page.getByRole('region',{name:'Tổng quan công việc',exact:true})
      for(const title of ['Việc cần xử lý trong hồ sơ','Thông báo của bạn'])await expect(overview.getByRole('heading',{name:title,exact:true})).toHaveCount(0)
      for(const title of ['02 · Lựa chọn trường','03 · Chuẩn bị giấy tờ','04 · Theo dõi nộp trường'])await expect(overview.getByRole('link',{name:title,exact:true})).toHaveCount(0)
      await expect(overview.locator('.document-notifications')).toHaveCount(0)
      await expect(overview.locator('.hp-workspace-metrics > button')).toHaveCount(4)
      await expect(overview.locator('.hp-workspace-section')).toHaveCount(1)
      const timeline=(await h.api('STAFF','GET','/ho-so-du-hoc/1/tien-do')).data.data
      await expect(overview.getByRole('progressbar',{name:'Tiến độ hồ sơ',exact:true})).toHaveAttribute('value',String(timeline.tong_hop.phan_tram))
      await expect(overview.getByRole('heading',{name:'Đang thực hiện',exact:true})).toBeVisible()
      await expect(page.locator('.hp-workspace-metrics')).toContainText('1Hồ sơ được giao')
      await page.getByRole('combobox',{name:/^Công việc/}).selectOption('bo_sung')
      await expect(page.locator('.hp-dossier-list article')).toHaveCount(1)
      await page.getByLabel('Tìm hồ sơ',{exact:true}).fill('KHONG-CO')
      await page.getByRole('button',{name:'Tìm kiếm',exact:true}).click()
      await expect(page.getByText('Không có hồ sơ phù hợp với bộ lọc.')).toBeVisible()
      await expect(page.locator('.hp-workspace-metrics')).toContainText('1Hồ sơ được giao')
      await page.getByLabel('Tìm hồ sơ',{exact:true}).fill('')
      await page.getByRole('button',{name:'Tìm kiếm',exact:true}).click()
    }else{
      const personal=page.getByRole('region',{name:'Thông tin cá nhân',exact:true})
      await personal.getByRole('button',{name:'Chỉnh sửa',exact:true}).click()
      await personal.getByLabel('Họ và tên *',{exact:true}).fill('Học viên đã cập nhật')
      await personal.getByRole('button',{name:'Lưu nháp',exact:true}).click()
      await expect(personal.getByRole('status')).toContainText('Đã lưu thông tin cá nhân.')
      assert.deepEqual(writes,[{ho_ten:'Học viên đã cập nhật',phien_ban_hien_tai:1}])
      await personal.getByRole('button',{name:'Hủy chỉnh sửa',exact:true}).click()
    }
    await expect(page.getByRole('heading',{name:role==='STUDENT'?'Tiến độ hồ sơ':'Tiến độ · HS20260001'})).toBeVisible()
    for(const width of [1440,390]){
      await page.setViewportSize({width,height:1100})
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1))
      await page.screenshot({path:`../audits/staff-navigation-20261028/${role}-${width}.png`,fullPage:true})
    }
    if(role==='STUDENT'){
      await page.getByLabel('Thông báo',{exact:true}).click()
      await expect(page.getByRole('heading',{name:'Thông báo',exact:true})).toBeVisible()
      await page.getByRole('region',{name:'Thông báo giấy tờ'}).getByRole('link',{name:'Xem giấy tờ',exact:true}).first().click()
      await expect(page.getByRole('dialog')).toContainText('Bổ sung hai mặt giấy xác nhận')
      await expect(page.getByRole('dialog').getByRole('button',{name:'Xác nhận đã gửi bổ sung'})).toHaveCount(0)
      await expect(page.getByRole('dialog').locator('input[type=file]')).toHaveAttribute('multiple','')
      await expect(page.getByRole('navigation',{name:'Điều hướng hồ sơ'})).toBeVisible()
      await expect(page.getByRole('navigation',{name:'Điều hướng hồ sơ'}).getByRole('link')).toHaveText(['Tổng quan','Tiến độ','Giấy tờ'])
      await expect(page.getByRole('navigation',{name:'Điều hướng hồ sơ'}).getByRole('link',{name:'Giấy tờ',exact:true})).toHaveAttribute('aria-current','page')
      await expect(page.locator('.hp-supplements')).toContainText('Hạn bổ sung')
    }
    await context.close()
  }
  assert.deepEqual(errors,[])
  assert.deepEqual(h.requests.filter(row=>row.status>=500),[])
})

test('dashboard loading and error can retry without presenting incomplete totals', {timeout:60000}, async t=>{
  const h=await buoc02Harness({scenario:'supplement'});t.after(()=>h.close())
  const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  const context=await browser.newContext();const page=await context.newPage()
  await context.route('**/*',route=>new URL(route.request().url()).origin===h.origin?route.continue():route.abort())
  let release
  await page.route('**/api/ho-so-dang-ky?*',async route=>{await new Promise(resolve=>{release=resolve});await route.fulfill({status:503,json:{message:'fixture'}})},{times:1})
  await page.goto(`${h.origin}/__b02__/workspace?role=STAFF`,{waitUntil:'domcontentloaded'})
  await expect(page.getByText('Đang cập nhật tổng quan…')).toBeVisible()
  await expect(page.locator('.hp-workspace-metrics')).toHaveCount(0)
  await expect.poll(()=>Boolean(release)).toBe(true);release()
  await expect(page.getByRole('alert')).toContainText('Không tải được tổng quan')
  await page.getByRole('button',{name:'Tải lại tổng quan'}).click()
  await expect(page.locator('.hp-workspace-metrics')).toBeVisible()
  await expect(page.getByRole('alert')).toHaveCount(0)
})

test('production routes retain three student links, scoped steps and role layouts at 390px and 1440px', {timeout:120000}, async t=>{
  const h=await buoc02Harness({scenario:'supplement',appRoutes:true});t.after(()=>h.close())
  const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  const errors=[]
  await mkdir('../audits/staff-navigation-20261028',{recursive:true})
  for(const role of ['STUDENT','STAFF','ADMIN']){
    const context=await browser.newContext({viewport:{width:1440,height:1100}})
    await context.route('**/*',route=>new URL(route.request().url()).origin===h.origin?route.continue():route.abort())
    // The personal profile has its own API suite; dossier operations use the real isolated backend.
    await context.route('**/api/student/ho-so-ca-nhan**',route=>route.fulfill({json:{success:true,data:
      route.request().url().endsWith('/danh-muc')?{systems:[],industries:[],regions:[]}:
      {nguoi_dung:{email:'student@fixture.test'},ho_ten:'Học viên kiểm thử',cho_phep_chinh_sua:false,phien_ban_ho_so:1}}}))
    const page=await context.newPage();page.on('pageerror',e=>errors.push(e.message))
    const base=role==='STUDENT'?'hoc-sinh':'staff'
    const progress=role==='ADMIN'?'admin/ho-so/1':`${base}/ho-so/1/tien-do`
    const nav=page.getByRole('navigation',{name:'Điều hướng hồ sơ',exact:true})
    if(role!=='ADMIN'){
      await page.goto(`${h.origin}/__b02__/${base}?role=${role}`)
      await expect(page.getByRole('heading',{name:role==='STUDENT'?'Không gian của tôi':'Công việc của tôi',exact:true})).toBeVisible({timeout:15000})
      await expect(page.getByRole('heading',{name:role==='STUDENT'?'Tiến độ hồ sơ':'Tiến độ · HS20260001'})).toBeVisible()
      await expect(nav.getByRole('link')).toHaveText(role==='STUDENT'?['Tổng quan','Tiến độ','Giấy tờ']:['Tổng quan','Tiến độ','Giấy tờ','Yêu cầu tư vấn','Hội thoại tư vấn'])
      await expect(nav.getByRole('link',{name:'Tổng quan',exact:true})).toHaveAttribute('aria-current','page')
      if(role==='STUDENT'){
        await expect(page.locator('#main-content > .hp-student-workspace > section, #main-content > .student-profile')).toHaveCount(2)
        for(const title of ['Việc bạn cần làm','Thông báo của bạn'])await expect(page.getByRole('heading',{name:title,exact:true})).toHaveCount(0)
        await expect(page.locator('#main-content .hp-work-links')).toHaveCount(0)
        await expect(page.locator('#main-content progress')).toHaveCount(1)
        const timeline=(await h.api('STUDENT','GET','/ho-so-du-hoc/1/tien-do')).data.data
        await expect(page.getByRole('progressbar',{name:'Tiến độ hồ sơ',exact:true})).toHaveAttribute('value',String(timeline.tong_hop.phan_tram))
        const summary=page.locator('.hp-student-progress-summary')
        await expect(summary).toContainText(`${timeline.tong_hop.so_giai_doan_hoan_thanh}/${timeline.tong_hop.so_giai_doan_chinh} giai đoạn hoàn thành`)
        await expect(summary).toContainText('Giai đoạn hiện tại:')
        for(const node of timeline.items.filter(node=>['PROCESSING','NEEDS_SUPPLEMENT'].includes(node.trang_thai_hieu_luc)))await expect(summary).toContainText(node.ten_giai_doan)
        await expect(summary).toContainText('Trạng thái hồ sơ: Đang xử lý')
        await expect(page.locator('.hp-student-workspace .timeline-list, .hp-student-workspace details, .hp-student-workspace .timeline-detail')).toHaveCount(0)
        await expect(page.getByLabel('Thông báo',{exact:true})).toBeVisible()
        const summaryBox=await summary.boundingBox(),profileBox=await page.getByRole('region',{name:'Thông tin cá nhân',exact:true}).boundingBox()
        assert.ok(profileBox.y>=summaryBox.y+summaryBox.height)
        await page.getByRole('link',{name:'Xem chi tiết tiến độ',exact:true}).click()
        await expect(page).toHaveURL(/\/hoc-sinh\/ho-so\/1\/tien-do$/)
        const stages=page.locator('.timeline-list > .timeline-stage')
        assert.equal(timeline.items.length,13)
        await expect(stages).toHaveCount(13)
        for(const [index,node] of timeline.items.entries())await expect(stages.nth(index).locator(':scope > details > summary')).toContainText(node.ma_giai_doan==='TIEP_NHAN_HO_SO'&&node.trang_thai_hieu_luc==='COMPLETED'?'Đã tiếp nhận hồ sơ':({COMPLETED:'Hoàn thành',PROCESSING:'Đang thực hiện',NOT_STARTED:'Chưa bắt đầu',NEEDS_SUPPLEMENT:'Cần bổ sung',NOT_APPLICABLE:'Không áp dụng'})[node.trang_thai_hieu_luc])
        for(const step of ['02','04']){
          await page.locator(`#buoc-${step}>details>summary`).click()
          await expect(page.locator(step==='02'?'#buoc-02 .b02':'#buoc-04 .b04-table')).toBeVisible()
          await page.locator(`#buoc-${step}>details>summary`).click()
        }
        const generic=stages.nth(4).locator(':scope > details')
        await generic.locator(':scope > summary').click()
        await expect(generic.locator('.timeline-detail')).toBeVisible()
        await generic.locator(':scope > summary').click()
        await page.getByText('Chuẩn bị hồ sơ',{exact:true}).click()
        await page.getByRole('link',{name:'Mở giấy tờ để xử lý',exact:true}).click()
        await expect(page).toHaveURL(/\/hoc-sinh\/ho-so\/1\/giay-to$/)
        await nav.getByRole('link',{name:'Tổng quan',exact:true}).click()
        await expect(page.locator('.hp-student-progress-summary')).toBeVisible()
        await expect(page.locator('#main-content .timeline-list, .hp-student-workspace details')).toHaveCount(0)
      }
      for(const width of [1440,390]){
        await page.setViewportSize({width,height:1100})
        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),`${role} dashboard ${width}`)
        await page.screenshot({path:`../audits/staff-navigation-20261028/${role}-dashboard-${width}.png`,fullPage:true})
      }
      await nav.getByRole('link',{name:'Tiến độ',exact:true}).click()
      await expect(nav.getByRole('link',{name:'Tiến độ',exact:true})).toHaveAttribute('aria-current','page')
      await expect(nav.locator('[aria-current="page"]')).toHaveCount(1)
      if(role==='STAFF'){
        await expect(page).toHaveURL(/\/staff\/tien-do$/)
        for(const width of [1440,390]){
          await page.setViewportSize({width,height:1100})
          await expect(nav.getByRole('link')).toHaveText(role==='STUDENT'?['Tổng quan','Tiến độ','Giấy tờ']:['Tổng quan','Tiến độ','Giấy tờ','Yêu cầu tư vấn','Hội thoại tư vấn'])
          assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1))
          await page.screenshot({path:`../audits/staff-navigation-20261028/STAFF-progress-list-${width}.png`,fullPage:true})
        }
        await page.reload()
        await expect(nav.getByRole('link',{name:'Tiến độ',exact:true})).toHaveAttribute('aria-current','page')
      }
      await page.getByRole('link',{name:'Xem tiến độ',exact:true}).click()
      await page.getByText('Chuẩn bị hồ sơ',{exact:true}).click()
      await page.getByRole('link',{name:'Mở giấy tờ để xử lý',exact:true}).click()
      await expect(page).toHaveURL(new RegExp(`/${base}/ho-so/1/giay-to$`))
      await expect(page.getByRole('region',{name:'Tổng quan Bước 03',exact:true})).toBeVisible()
      await expect(nav.getByRole('link',{name:'Giấy tờ',exact:true})).toHaveAttribute('aria-current','page')
      await expect(nav.locator('[aria-current="page"]')).toHaveCount(1)
      if(role==='STUDENT'){
        await expect(page.getByRole('heading',{name:'Giấy tờ hồ sơ',level:1,exact:true})).toBeVisible()
        await expect(page.getByRole('heading',{name:'Danh sách giấy tờ',level:2,exact:true})).toBeVisible()
        await expect(page.getByRole('link',{name:'Danh sách hồ sơ',exact:true})).toBeVisible()
        await expect(page.getByRole('link',{name:'Lựa chọn trường · Bước 02',exact:true})).toHaveCount(0)
        for(const width of [1440,390]){
          await page.setViewportSize({width,height:1100})
          assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1))
          await page.screenshot({path:`../audits/staff-navigation-20261028/student-documents-${width}.png`,fullPage:true})
        }
      }
    }
    for(const step of ['02','04']){
      await page.goto(`${h.origin}/__b02__/${progress}?role=${role}#buoc-${step}`)
      await expect(page.locator(`#buoc-${step}>details`)).toHaveAttribute('open','')
      await expect(page.locator(step==='02'?'#buoc-02 .b02':'#buoc-04 .b04-table')).toBeVisible()
      if(role!=='ADMIN'){
        await expect(nav.getByRole('link')).toHaveText(role==='STUDENT'?['Tổng quan','Tiến độ','Giấy tờ']:['Tổng quan','Tiến độ','Giấy tờ','Yêu cầu tư vấn','Hội thoại tư vấn'])
        await expect(nav.getByRole('link',{name:'Tiến độ',exact:true})).toHaveAttribute('aria-current','page')
        await expect(nav.locator('[aria-current="page"]')).toHaveCount(1)
        await expect(nav.getByRole('link',{name:'Giấy tờ',exact:true})).toHaveAttribute('href',`/__b02__/${base}/ho-so/1/giay-to`)
      }
      if(role==='ADMIN')await expect(nav).toHaveCount(0)
      for(const width of [1440,390]){
        await page.setViewportSize({width,height:1100})
        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),`${role} B${step} ${width}`)
        await page.screenshot({path:`../audits/staff-navigation-20261028/${role}-step-${step}-${width}.png`,fullPage:true})
      }
    }
    if(role!=='ADMIN'){
      await nav.getByRole('link',{name:'Giấy tờ',exact:true}).click()
      await expect(page).toHaveURL(new RegExp(`/${base}/ho-so/1/giay-to$`))
      await expect(nav.getByRole('link',{name:'Giấy tờ',exact:true})).toHaveAttribute('aria-current','page')
      await page.goto(`${h.origin}/__b02__/${base}/ho-so/1/dang-ky-truong?role=${role}`)
      await expect(page.locator('#buoc-02 .b02')).toBeVisible()
      await expect(nav.getByRole('link',{name:'Tiến độ',exact:true})).toHaveAttribute('aria-current','page')
    }
    if(role!=='ADMIN'){
      await page.goto(`${h.origin}/__b02__/admin/ho-so/1?role=${role}`)
      await expect(page).toHaveURL(new RegExp(`/__b02__/${base}$`))
      await expect(page.getByRole('navigation',{name:'Điều hướng quản trị'})).toHaveCount(0)
    }
    await context.close()
  }
  assert.deepEqual(errors,[])
  assert.deepEqual(h.requests.filter(row=>row.status>=500),[])
})
