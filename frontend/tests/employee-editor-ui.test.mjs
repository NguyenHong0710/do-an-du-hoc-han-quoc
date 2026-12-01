// Browser UI regression. All APIs are intercepted; no application database writes.
import test from 'node:test'
import assert from 'node:assert/strict'
import { mkdir } from 'node:fs/promises'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium, expect } from 'playwright/test'
test('Employee add/edit/list: compact responsive UI and existing validation/payload', {timeout:90000},async t=>{
 const server=await createServer({configFile:false,plugins:[react()],define:{'import.meta.env.VITE_API_BASE_URL':JSON.stringify('/api')},server:{host:'127.0.0.1',port:0,hmr:false}})
 await server.listen();t.after(()=>server.close());const origin='http://127.0.0.1:'+server.httpServer.address().port
 const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
 const page=await browser.newPage({viewport:{width:1440,height:900}}),errors=[],writes=[],unexpected=[]
 page.on('pageerror',e=>errors.push(e.message));await page.addInitScript(()=>sessionStorage.setItem('hp_token','employee-ui-fixture'))
 const employee={id:7,ho_ten:'Nguyễn Minh Anh',ma_nhan_vien:'NV007',so_dien_thoai:'0901234567',ngay_vao_lam:'2025-03-10',trang_thai:'DANG_LAM',ghi_chu:'Nhân viên tư vấn',nguoi_dung:{email:'anh@example.test',trang_thai:'HOAT_DONG'}}
 let failSave=false
 await page.route(url=>url.pathname.startsWith('/api/'),async route=>{
  const req=route.request(),url=new URL(req.url()),path=url.pathname
  const send=data=>route.fulfill({json:{success:true,data,message:'Đã lưu nhân viên.'}})
  if(path==='/api/me')return send({nguoi_dung:{id:1,role:'ADMIN',email:'admin@example.test',trang_thai:'HOAT_DONG'}})
  if(path==='/api/thong-bao')return send({items:[],chua_doc:0,pagination:{last_page:1}})
  if(path.startsWith('/api/admin/nhan-vien')&&req.method()!=='GET'){
   writes.push({path,method:req.method(),data:req.postDataJSON()})
   if(failSave)return route.fulfill({status:422,json:{message:'Không hợp lệ',errors:{email:['Email đã được sử dụng.']}}})
   return send(employee)
  }
  if(path==='/api/admin/nhan-vien/7')return send(employee)
  if(path==='/api/admin/nhan-vien')return send({items:[employee],pagination:{total:url.searchParams.get('trang_thai')==='NGHI_LAM'?0:1,current_page:1,last_page:1}})
  unexpected.push(path);return route.fulfill({status:503,json:{message:'Outside test scope'}})
 })
 const output='../work/employee-ui/';await mkdir(output,{recursive:true})
 async function capture(name){for(const width of [1440,820,390]){
  await page.setViewportSize({width,height:900});await page.evaluate(()=>scrollTo(0,0));assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),name+' overflow '+width)
  await expect(page.locator('.management-title-slot h1')).toHaveCount(1);await expect(page.locator('main h1')).toHaveCount(0)
  for(const el of await page.locator('.employee-editor input,.employee-editor select').all()){assert.equal(Math.round((await el.boundingBox()).height),42);await expect(el).toHaveCSS('font-size','15px')}
  if(name!=='list'){
   const boxes=await page.locator('.employee-editor-grid>fieldset').evaluateAll(els=>els.map(el=>({x:el.getBoundingClientRect().x,y:el.getBoundingClientRect().y})))
   assert(boxes[0].y<boxes[1].y)
   const pairs=[['#employee-ma_nhan_vien','#employee-ho_ten'],['#employee-so_dien_thoai','#employee-ngay_vao_lam'],['#employee-trang_thai','#employee-ghi_chu'],name==='new'?['#employee-password','#employee-password_confirmation']:['#employee-email','.employee-account-state']]
   for(const [left,right] of pairs){const a=await page.locator(left).boundingBox(),b=await page.locator(right).boundingBox();assert(width>=768?Math.abs(a.y-b.y)<1:a.y<b.y,JSON.stringify({name,width,left,right,a,b}))}
   await expect(page.locator('textarea')).toHaveAttribute('rows','2')
  }
  await page.screenshot({path:output+name+'-'+width+'.png',fullPage:true})
 }await page.setViewportSize({width:1440,height:900})}
 await page.goto(origin+'/admin/nhan-vien/them');await expect(page.locator('#employee-email')).toBeVisible();await capture('new')
 const save=page.getByRole('button',{name:'Lưu nhân viên',exact:true})
 await save.click();assert.equal(writes.length,0)
 for(const [name,value] of Object.entries({email:'new@example.test',password:'valid12345',password_confirmation:'other12345',ma_nhan_vien:' NV008 ',ho_ten:' Nhân viên mới '}))await page.locator('#employee-'+name).fill(value)
 await save.click();await expect(page.locator('#employee-password_confirmation-error')).toHaveText('Xác nhận mật khẩu không khớp.');assert.equal(writes.length,0)
 await expect(page.locator('#employee-password-help')).toBeVisible();await page.locator('#employee-password_confirmation').fill('valid12345')
 failSave=true;await save.click();await expect(page.locator('#employee-email-error')).toHaveText('Email đã được sử dụng.');await expect(page.locator('#employee-email')).toHaveValue('new@example.test')
 failSave=false;await save.click();await expect(page).toHaveURL(origin+'/admin/nhan-vien');assert.equal(writes.at(-1).method,'POST');assert.equal(writes.at(-1).data.ho_ten,'Nhân viên mới');assert.equal(writes.at(-1).data.ma_nhan_vien,'NV008')
 await expect(page.locator('[data-employee-metric=total]')).toHaveText('1');await capture('list')
 await page.getByRole('link',{name:'Sửa Nguyễn Minh Anh',exact:true}).filter({visible:true}).click();await expect(page.locator('#employee-email')).toHaveValue(employee.nguoi_dung.email)
 await expect(page.locator('input[type=password]')).toHaveCount(0);await expect(page.locator('.employee-account-state')).toContainText('Hoạt động');await capture('edit')
 await page.locator('#employee-ghi_chu').fill(' Ghi chú đã sửa ');await save.click();await expect(page).toHaveURL(origin+'/admin/nhan-vien');assert.equal(writes.at(-1).method,'PUT');assert.equal(writes.at(-1).data.ghi_chu,'Ghi chú đã sửa');assert.equal('password' in writes.at(-1).data,false)
 await page.goto(origin+'/admin/nhan-vien/7/sua');await page.getByRole('button',{name:'Hủy',exact:true}).click();await expect(page).toHaveURL(origin+'/admin/nhan-vien');assert.equal(writes.length,3)
 assert.deepEqual(errors,[]);assert.deepEqual(unexpected,[])
})
