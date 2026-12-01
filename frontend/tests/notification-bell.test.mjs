import test from 'node:test'
import assert from 'node:assert/strict'
import { mkdir } from 'node:fs/promises'
import { chromium, expect } from 'playwright/test'
import { buoc02Harness } from './support/buoc02-harness.mjs'

test('notification pages: role routes, badge, filters, pagination, read, errors, empty, deep links and responsive layout', {timeout:180000}, async t=>{
  const h=await buoc02Harness({scenario:'supplement',appRoutes:true});t.after(()=>h.close())
  const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  await mkdir('../audits/notifications-page-20261028',{recursive:true})
  const errors=[]
  for(const role of ['STUDENT','STAFF','ADMIN']){
    const context=await browser.newContext({viewport:{width:1440,height:1000}})
    await context.route('**/*',route=>new URL(route.request().url()).origin===h.origin?route.continue():route.abort())
    await context.route('**/api/student/ho-so-ca-nhan**',route=>route.fulfill({json:{success:true,data:route.request().url().endsWith('/danh-muc')?{systems:[],industries:[],regions:[]}:{nguoi_dung:{email:'fixture@example.test'},ho_ten:'Học viên kiểm thử',cho_phep_chinh_sua:false,phien_ban_ho_so:1}}}))
    const base=role==='ADMIN'?'admin':role==='STUDENT'?'hoc-sinh':'staff'
    const start=role==='ADMIN'?'admin/ho-so/1':base
    const target=role==='ADMIN'?'/admin/ho-so/1?giayTo=1#giay-to-ho-so':'/'+base+'/ho-so/1/giay-to?giayTo=1#giay-to-ho-so'
    let count=0, failRead=false, failWrite=false, empty=false, secondRead=false, detail=false
    const writes=[],queries=[]
    await context.route('**/api/thong-bao**',async route=>{
      const request=route.request(), url=new URL(request.url())
      if(request.method()==='PATCH'){
        writes.push(url.pathname)
        if(failWrite)return route.fulfill({status:403,json:{message:'Fixture denied'}})
        secondRead=true;count=0
        return route.fulfill({json:{success:true}})
      }
      if(failRead)return route.fulfill({status:503,json:{message:'Fixture unavailable'}})
      const page=Number(url.searchParams.get('page')||1),unread=url.searchParams.get('chua_doc')==='1'
      queries.push({page,unread})
      const notices=[
        {id:1,tieu_de:'Hồ sơ đã được cập nhật',noi_dung:'Nhân viên đã kiểm tra thông tin hồ sơ của bạn.',da_doc:true,created_at:'2026-10-27T01:00:00Z',url:target},
        {id:2,tieu_de:'Yêu cầu bổ sung giấy tờ',noi_dung:'Vui lòng bổ sung bản scan đầy đủ, rõ nét. Kiểm tra nội dung và thời hạn trong hồ sơ trước khi gửi.',da_doc:secondRead,created_at:'2026-10-28T01:00:00Z',url:detail?'/'+base+'/ho-so/1'+(role==='ADMIN'?'':'/tien-do'):target},
      ].filter(n=>!unread||!n.da_doc)
      const items=empty?[]:notices.slice(page-1,page)
      await route.fulfill({json:{data:{chua_doc:count,items,pagination:{current_page:page,last_page:empty?1:Math.max(1,notices.length)}}}})
    })
    const page=await context.newPage();page.on('pageerror',e=>errors.push(e.message))
    await page.goto(h.origin+'/__b02__/'+start+'?role='+role)
    const bell=page.getByRole('link',{name:'Thông báo',exact:true})
    const panel=page.getByRole('region',{name:'Thông báo giấy tờ',exact:true})
    const badge=bell.locator('.notification-badge')
    await expect(bell).toHaveAttribute('href','/__b02__/'+base+'/thong-bao')
    for(const width of [1440,390]){
      await page.setViewportSize({width,height:1000})
      await expect(bell).toBeVisible()
      assert.ok((await bell.boundingBox()).width>=44)
      for(const unread of [0,1,125]){
        count=unread
        await page.evaluate(()=>window.dispatchEvent(new Event('focus')))
        await expect(bell).toHaveAccessibleDescription(unread+' thông báo chưa đọc')
        if(unread===0)await expect(badge).toHaveCount(0)
        else await expect(badge).toHaveText(unread>99?'99+':String(unread))
      }
    }
    await bell.focus();await bell.press('Enter')
    await expect(page).toHaveURL(h.origin+'/__b02__/'+base+'/thong-bao')
    await expect(page.getByRole('heading',{name:'Thông báo',exact:true})).toBeVisible()
    await expect(page.locator('details.document-notifications')).toHaveCount(0)
    await expect(panel).toContainText('Hồ sơ đã được cập nhật')
    await panel.getByRole('button',{name:'Tất cả',exact:true}).click()
    await expect(panel).toContainText('Hồ sơ đã được cập nhật')
    await expect(panel.getByRole('button',{name:'Tải lại',exact:true})).toBeEnabled()
    await expect(panel.locator('li:not(.is-unread) .notification-meta time')).toBeVisible()
    await expect(page.getByRole('link',{name:'← Quay lại',exact:true})).toHaveAttribute('href','/__b02__/'+start+'?role='+role)
    await page.getByRole('link',{name:'← Quay lại',exact:true}).click()
    await expect(page).toHaveURL(h.origin+'/__b02__/'+start+'?role='+role)
    // Direct navigation and reload must work without prior route state.
    await page.goto(h.origin+'/__b02__/'+base+'/thong-bao')
    await page.reload()
    await expect(panel).toContainText('Hồ sơ đã được cập nhật')
    await expect(page.getByRole('link',{name:'← Quay lại',exact:true})).toHaveAttribute('href','/__b02__/'+base)
    if(role!=='ADMIN')await expect(page.getByRole('navigation',{name:'Điều hướng hồ sơ'})).toBeHidden()
    if(role==='ADMIN')await expect(page.locator('.admin-topbar-title')).toContainText('Thông báo')
    await panel.getByRole('button',{name:'Sau',exact:true}).click()
    await expect(panel).toContainText('Yêu cầu bổ sung giấy tờ')
    await expect(panel).toContainText('Trang 2 / 2')
    await panel.getByRole('button',{name:'Trước',exact:true}).click()
    await expect(panel).toContainText('Hồ sơ đã được cập nhật')
    await panel.getByRole('button',{name:'Chưa đọc',exact:true}).click()
    await expect(panel).toContainText('Yêu cầu bổ sung giấy tờ')
    await expect(panel).not.toContainText('Hồ sơ đã được cập nhật')
    await panel.getByRole('button',{name:'Chưa đọc',exact:true}).click()
    await expect(panel).toContainText('Yêu cầu bổ sung giấy tờ')
    await expect(panel.getByRole('button',{name:'Tải lại',exact:true})).toBeEnabled()
    assert.ok(queries.some(q=>q.unread&&q.page===1))
    for(const width of [1440,390]){
      await page.setViewportSize({width,height:1000})
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1))
      assert.equal(await panel.evaluate(el=>getComputedStyle(el).maxHeight),'none')
      await page.screenshot({path:'../audits/notifications-page-20261028/'+role+'-'+width+'.png',fullPage:true})
    }
    failWrite=true
    await panel.getByRole('button',{name:'Đánh dấu đã đọc',exact:true}).click()
    await expect(panel.getByRole('alert')).toContainText('Không đánh dấu được thông báo')
    await expect(panel.getByRole('button',{name:'Đánh dấu đã đọc',exact:true})).toBeEnabled()
    failWrite=false
    await panel.getByRole('button',{name:'Đánh dấu đã đọc',exact:true}).click()
    await expect(panel).toContainText('Không có thông báo chưa đọc.')
    await expect(badge).toHaveCount(0)
    assert.deepEqual(writes,['/api/thong-bao/2/da-doc','/api/thong-bao/2/da-doc'])
    await panel.getByRole('button',{name:'Tất cả',exact:true}).click()
    await panel.getByRole('button',{name:'Sau',exact:true}).click()
    await expect(panel.locator('li:not(.is-unread) .notification-meta time')).toBeVisible()
    failRead=true
    await panel.getByRole('button',{name:'Tải lại',exact:true}).click()
    await expect(panel.getByRole('alert')).toContainText('Không tải được thông báo')
    failRead=false;empty=true
    await panel.getByRole('button',{name:'Tải lại',exact:true}).click()
    await expect(panel).toContainText('Chưa có thông báo.')
    empty=false;secondRead=false;count=1
    await panel.getByRole('button',{name:'Tải lại',exact:true}).click()
    await panel.getByRole('button',{name:'Sau',exact:true}).click()
    await expect(panel.getByRole('link',{name:'Xem giấy tờ',exact:true})).toHaveAttribute('href','/__b02__'+target)
    await panel.getByRole('link',{name:'Xem giấy tờ',exact:true}).click()
    await expect(page).toHaveURL(h.origin+'/__b02__'+target)
    await expect(page.getByRole('dialog')).toBeVisible()
    await expect.poll(()=>writes.length).toBe(3)
    detail=true
    await page.goto(h.origin+'/__b02__/'+base+'/thong-bao')
    await panel.getByRole('button',{name:'Sau',exact:true}).click()
    await panel.getByRole('link',{name:'Xem chi tiết',exact:true}).click()
    await expect(page).toHaveURL(h.origin+'/__b02__/'+base+'/ho-so/1'+(role==='ADMIN'?'':'/tien-do'))
    await page.goto(h.origin+'/__b02__/'+(role==='ADMIN'?'hoc-sinh':'admin')+'/thong-bao')
    await expect(page).toHaveURL(h.origin+'/__b02__/'+base)
    await context.close()
  }
  assert.deepEqual(errors,[])
  assert.deepEqual(h.requests.filter(row=>row.status>=500),[])
})

test('notification page displays initial loading and permits retry after initial failure', {timeout:60000}, async t=>{
  const h=await buoc02Harness({appRoutes:true});t.after(()=>h.close())
  const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  const context=await browser.newContext()
  await context.route('**/*',route=>new URL(route.request().url()).origin===h.origin?route.continue():route.abort())
  let release,fail=true
  const gate=new Promise(resolve=>{release=resolve})
  await context.route('**/api/thong-bao**',async route=>{
    await gate
    await route.fulfill(fail?{status:503,json:{message:'Fixture unavailable'}}:{json:{data:{chua_doc:0,items:[],pagination:{current_page:1,last_page:1}}}})
  })
  const page=await context.newPage()
  await page.goto(h.origin+'/__b02__/hoc-sinh/thong-bao?role=STUDENT',{waitUntil:'domcontentloaded'})
  const panel=page.getByRole('region',{name:'Thông báo giấy tờ',exact:true})
  await expect(panel.getByRole('status')).toHaveText('Đang tải thông báo…')
  release()
  await expect(panel.getByRole('alert')).toContainText('Không tải được thông báo')
  fail=false
  await panel.getByRole('button',{name:'Tải lại',exact:true}).click()
  await expect(panel).toContainText('Chưa có thông báo.')
  await expect(panel.getByRole('alert')).toHaveCount(0)
})


test('read all: one mutation, honest failure, currency and synchronized bells for every role', {timeout:90000}, async t=>{
 const h=await buoc02Harness({appRoutes:true});t.after(()=>h.close());
 const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close());
 for(const role of ['ADMIN','STAFF','STUDENT']) {
  const context=await browser.newContext({viewport:{width:390,height:844}});let read=false,fail=true;const writes=[];
  await context.route('**/api/thong-bao**',async route=>{
   if(route.request().method()==='PATCH') {
    writes.push(new URL(route.request().url()).pathname);
    if(fail)return route.fulfill({status:503,json:{message:'Test failure'}});
    read=true;return route.fulfill({json:{success:true,data:{updated:24}}});
   }
   return route.fulfill({json:{data:{chua_doc:read?0:24,items:[{id:1,tieu_de:'Thanh toán học phí',noi_dung:'Đã nhận 5000000 VNĐ cho hồ sơ 123456.',da_doc:read,created_at:'2026-11-29T10:00:00Z',url:null}],pagination:{current_page:1,last_page:2}}}});
  });
  const page=await context.newPage();const base=role==='ADMIN'?'admin':role==='STAFF'?'staff':'hoc-sinh';
  await page.goto(h.origin+'/__b02__/'+base+'/thong-bao?role='+role);
  const panel=page.locator('.notifications-full-page');
  await expect(panel).toContainText('5.000.000 VNĐ cho hồ sơ 123456.');
  await expect(panel.locator('.notification-type-payment')).toHaveCount(1);
  await expect(page.locator('.notification-badge')).toHaveText('24');
  await panel.getByRole('button',{name:'Đánh dấu tất cả đã đọc',exact:true}).click();
  await expect(panel.getByRole('alert')).toBeVisible();await expect(panel.locator('li.is-unread')).toHaveCount(1);
  fail=false;await panel.getByRole('button',{name:'Đánh dấu tất cả đã đọc',exact:true}).click();
  await expect(panel.locator('li.is-unread')).toHaveCount(0);await expect(page.locator('.notification-badge')).toHaveCount(0);
  await expect(panel.locator('.notification-unread-total')).toHaveText('0 chưa đọc');
  assert.deepEqual(writes,['/api/thong-bao/da-doc-tat-ca','/api/thong-bao/da-doc-tat-ca']);
  for(const width of [1440,390,320]) {
   await page.setViewportSize({width,height:900});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false);
   await page.screenshot({path:'../work/typography/notification-final-'+role+'-'+width+'.png',fullPage:true});
  }
  await context.close();
 }
});


test('Vietnam day groups, compact title row and navigation isolation across roles', {timeout:90000}, async t=>{
  const h=await buoc02Harness({appRoutes:true});t.after(()=>h.close());
  const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close());
  await mkdir('../work/notifications-refinement',{recursive:true});
  for(const role of ['ADMIN','STAFF','STUDENT']) {
    const context=await browser.newContext({viewport:{width:1440,height:900},timezoneId:'America/Los_Angeles'});
    await context.route('**/*',route=>new URL(route.request().url()).origin===h.origin?route.continue():route.abort());
    const base=role==='ADMIN'?'admin':role==='STAFF'?'staff':'hoc-sinh';
    const notices=[
      {id:2,tieu_de:'Hôm qua lúc 23:59',created_at:'2026-12-01T16:59:00Z'},
      {id:1,tieu_de:'Thông báo tháng trước',created_at:'2026-11-30T08:00:00Z'},
      {id:3,tieu_de:'Đầu ngày Việt Nam',created_at:'2026-12-01T17:01:00Z'},
      {id:4,tieu_de:'Thông báo mới nhất',created_at:'2026-12-01T17:30:00Z'},
    ].map(n=>({...n,noi_dung:'Nội dung thông báo kiểm thử múi giờ.',da_doc:n.id===1,url:null}));
    await context.route('**/api/thong-bao**',route=>route.fulfill({json:{data:{chua_doc:3,items:notices,pagination:{current_page:1,last_page:1}}}}));
    const page=await context.newPage();await page.clock.setFixedTime(new Date('2026-12-01T18:00:00Z'));
    await page.goto(h.origin+'/__b02__/'+base+'/thong-bao?role='+role);
    const panel=page.locator('.notifications-full-page');
    await expect(panel.locator('.notification-day-heading')).toHaveText(['Hôm nay','Hôm qua','30/11/2026']);
    await expect(panel.locator('li time')).toHaveText(['00:30','00:01','23:59','15:00']);
    await expect(panel.locator('li .notification-copy strong')).toHaveText(['Thông báo mới nhất','Đầu ngày Việt Nam','Hôm qua lúc 23:59','Thông báo tháng trước']);
    for(const width of [1440,768,390,320]) {
      await page.setViewportSize({width,height:900});
      const title=page.getByRole('heading',{name:'Thông báo',exact:true});const back=page.getByRole('link',{name:'← Quay lại',exact:true});
      await expect(title).toHaveCount(1);await expect(back).toBeVisible();
      const a=await title.boundingBox(),b=await back.boundingBox();
      assert.ok(Math.abs(a.y+a.height/2-b.y-b.height/2)<5,'Title and back must share a row');
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      if(role!=='ADMIN')await expect(page.getByRole('navigation',{name:'Điều hướng hồ sơ'})).toBeHidden();
      await page.screenshot({path:'../work/notifications-refinement/'+role+'-'+width+'.png',fullPage:true});
    }
    if(role!=='ADMIN') {
      await page.goto(h.origin+'/__b02__/'+base+'/ho-so/1/giay-to');
      await expect(page.getByRole('navigation',{name:'Điều hướng hồ sơ'})).toBeVisible();
    }
    await context.close();
  }
});
