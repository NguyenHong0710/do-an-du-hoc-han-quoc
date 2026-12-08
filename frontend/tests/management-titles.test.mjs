import test from 'node:test'
import assert from 'node:assert/strict'
import { mkdir } from 'node:fs/promises'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium, expect } from 'playwright/test'
const admin=[['hoc-sinh','Quản lý học sinh','Thêm học sinh'],['hoc-sinh/them','Thêm học sinh'],['hoc-sinh/17','Chi tiết học sinh'],['hoc-sinh/17/sua','Quản lý tài khoản học sinh'],['nhan-vien','Quản lý nhân viên','Thêm nhân viên'],['nhan-vien/them','Thêm nhân viên'],['nhan-vien/1/sua','Sửa nhân viên'],['ho-so','Quản lý hồ sơ du học','Tạo hồ sơ'],['ho-so/them','Tạo hồ sơ du học'],['ho-so/1','Chi tiết hồ sơ du học'],['ho-so/1/sua','Chỉnh sửa hồ sơ'],['cong-no','Công nợ & giao dịch'],['truong-chuong-trinh','Trường & chương trình','Thêm trường'],['truong-chuong-trinh/them','Thêm trường'],['truong-chuong-trinh/1/sua','Chỉnh sửa thông tin trường'],['truong-chuong-trinh/nganh-hoc','Quản lý ngành học'],['truong-chuong-trinh/khu-vuc','Quản lý khu vực'],['truong-chuong-trinh/1/chuong-trinh','Chương trình tuyển sinh'],['truong-chuong-trinh/1/chuong-trinh/them','Thêm chương trình tuyển sinh'],['truong-chuong-trinh/1/chuong-trinh/1/sua','Sửa chương trình tuyển sinh'],['noi-dung','Nội dung website'],['noi-dung/banner','Banner trang chủ'],['noi-dung/gioi-thieu','Giới thiệu'],['noi-dung/lien-he','Liên hệ'],['noi-dung/dich-vu','Quản lý dịch vụ'],['noi-dung/tin-tuc','Quản lý tin tức'],['yeu-cau-tu-van','Yêu cầu tư vấn'],['hoi-thoai','Hội thoại tư vấn'],['thong-bao','Thông báo']]
const shared=[['tien-do','Tiến độ hồ sơ'],['ho-so/1/tien-do','Tiến độ hồ sơ'],['giay-to','Giấy tờ hồ sơ'],['ho-so/1/giay-to','Giấy tờ hồ sơ'],['thong-bao','Thông báo']]
test('41 management routes: one header title, readable typography and compact introductions',{timeout:180000},async t=>{
 const server=await createServer({configFile:false,plugins:[react()],define:{'import.meta.env.VITE_API_BASE_URL':JSON.stringify('/api')},server:{host:'127.0.0.1',port:0,hmr:false}})
 await server.listen();t.after(()=>server.close());const origin='http://127.0.0.1:'+server.httpServer.address().port
 const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
 await mkdir('../audits/management-titles-20261129',{recursive:true});const errors=[],writes=[];let checked=0
 for(const role of ['ADMIN','STAFF','STUDENT']){
  const page=await browser.newPage({viewport:{width:1440,height:1000}});page.on('pageerror',e=>errors.push(e.message));await page.addInitScript(()=>sessionStorage.setItem('hp_token','isolated-title-test'))
  await page.route('**/*',route=>{
   const req=route.request(),url=new URL(req.url()),path=url.pathname
   if(url.origin!==origin)return route.abort();if(!path.startsWith('/api/'))return route.continue();if(req.method()!=='GET')writes.push(path)
   const send=data=>route.fulfill({json:{success:true,data}})
   if(path==='/api/me')return send({nguoi_dung:{id:1,role,email:'fixture@example.test',trang_thai:'HOAT_DONG'}})
   if(path==='/api/thong-bao')return send({items:[],chua_doc:0,pagination:{current_page:1,last_page:1}})
   if(['/api/hoc-sinh','/api/admin/nhan-vien','/api/ho-so-dang-ky'].includes(path))return send({items:[],pagination:{current_page:1,last_page:1,total:0}})
   // Error fixtures also verify that titles/actions survive unavailable data. No real API is used.
   return route.fulfill({status:503,json:{message:'Dữ liệu kiểm thử đang tạm thời không khả dụng.'}})
  })
  const base=role==='ADMIN'?'/admin/':role==='STAFF'?'/staff/':'/hoc-sinh/'
  const routes=role==='ADMIN'?admin:role==='STAFF'?[...shared,...admin.filter(([p])=>['yeu-cau-tu-van','hoi-thoai'].includes(p))]:shared
  for(const [path,title,action]of routes){
   await page.goto(origin+base+path);await expect(page.locator('.management-title-slot > h1')).toHaveText(title);await expect(page.getByRole('heading',{level:1})).toHaveCount(1);await expect(page.getByRole('heading',{name:title,exact:true})).toHaveCount(1)
   await expect(page.locator('main h1')).toHaveCount(0);await expect(page.locator('main p[class*=eyebrow]')).toHaveCount(0)
   if(action)await expect(page.getByRole('link',{name:action,exact:true})).toBeVisible()
   for(const width of [1440,390]){
    await page.setViewportSize({width,height:1000});assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),base+path+' overflow '+width)
    const style=await page.locator('.management-title-slot > h1').evaluate(el=>{const s=getComputedStyle(el);return [s.fontFamily,s.fontSize,s.fontWeight,s.lineHeight]})
    assert.ok(style[0].includes('Segoe UI') && parseFloat(style[1])>=28 && parseFloat(style[1])<=32 && style[2]==='700',base+path+' type scale')
    if(['hoc-sinh','nhan-vien','ho-so/them','truong-chuong-trinh/1/chuong-trinh/them','thong-bao','tien-do'].includes(path))await page.screenshot({path:`../audits/management-titles-20261129/${role}-${path.replaceAll('/','-')}-${width}.png`,fullPage:true})
   }checked++
  }
  if(role==='ADMIN'){
   await page.setViewportSize({width:1440,height:1000});await page.goto(origin+'/admin/hoc-sinh');await page.getByRole('link',{name:'Thêm học sinh',exact:true}).click();await expect(page.locator('.management-title-slot > h1')).toHaveText('Thêm học sinh')
   await page.locator('.admin-nav').getByRole('link',{name:'Quản lý nhân viên',exact:true}).click();await expect(page.locator('.management-title-slot > h1')).toHaveText('Quản lý nhân viên');await expect(page.getByRole('heading',{level:1})).toHaveCount(1)
   await page.locator('.admin-nav').getByRole('link',{name:'Tổng quan',exact:true}).click();await expect(page.getByRole('heading',{level:1})).toHaveText('Tổng quan');await expect(page.locator('.management-layout,.management-title-slot')).toHaveCount(0)
  }await page.close()
 }assert.equal(checked,41);assert.deepEqual(errors,[]);assert.deepEqual(writes,[])
})
