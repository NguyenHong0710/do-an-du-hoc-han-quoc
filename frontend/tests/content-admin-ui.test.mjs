// Real application routes in Edge; every API call is intercepted, no production writes.
import test from 'node:test'
import assert from 'node:assert/strict'
import { mkdir } from 'node:fs/promises'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium, expect } from 'playwright/test'

const output='../work/content-admin-ui/'
test('Content admin: all pages, create/edit forms, responsive layout and existing controls', {timeout:180000}, async t=>{
 const server=await createServer({configFile:false,plugins:[react()],define:{'import.meta.env.VITE_API_BASE_URL':JSON.stringify('/api')},server:{host:'127.0.0.1',port:0,hmr:false}})
 await server.listen();t.after(()=>server.close());const origin='http://127.0.0.1:'+server.httpServer.address().port
 const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
 const page=await browser.newPage({viewport:{width:1440,height:900}}),errors=[],writes=[],unexpected=[]
 page.on('pageerror',e=>errors.push(e.message));await page.addInitScript(()=>sessionStorage.setItem('hp_token','content-ui-fixture'))
 const picture='/assets/hp-quang-thanh.jpg'
 const about={id:1,ma_trang:'GIOI_THIEU',tieu_de:'Giới thiệu HP',tom_tat:'Đồng hành cùng học sinh trên hành trình du học Hàn Quốc.',noi_dung:'Nội dung giới thiệu đang lưu.',trang_thai:'CONG_KHAI',cau_truc:{phien_ban:1,mo_dau:{anh:null},cac_khoi:[{id:'tam-nhin',loai:'van_ban',tieu_de:'Tầm nhìn và định hướng',noi_dung:'Hỗ trợ học sinh chuẩn bị hành trang.',hien:true,cac_the:[]}]}}
 const contact={id:2,ma_trang:'LIEN_HE',tieu_de:'Liên hệ HP',tom_tat:'Thông tin tư vấn',noi_dung:'Điện thoại: 0900000000\nEmail: info@example.test',trang_thai:'CONG_KHAI'}
 const service={id:3,ten_dich_vu:'Tư vấn du học Hàn Quốc',duong_dan:'tu-van-du-hoc',tom_tat:'Lựa chọn trường và chuẩn bị hồ sơ phù hợp.',noi_dung:'Nội dung dịch vụ đã lưu.',trang_thai:'CONG_KHAI',thu_tu:1,hinh_anh_url:null}
 const post={id:4,tieu_de:'Thông tin tuyển sinh kỳ tháng 9',tom_tat:'Các mốc thời gian và thông tin cần biết.',noi_dung:'Nội dung tin tức đã lưu.',trang_thai:'CONG_KHAI',anh_noi_dung_urls:{}}
 const banner={id:5,tieu_de:'Du học Hàn Quốc cùng HP',hinh_anh_url:picture,lien_ket:'https://example.test/',vi_tri:'TRANG_CHU',thu_tu:1,trang_thai:'HIEN',hien_thi_tu:null,hien_thi_den:null}
 let failSave=false
 await page.route('**/*',async route=>{
  const req=route.request(),url=new URL(req.url()),path=url.pathname
  if(url.origin!==origin)return route.abort()
  if(path===picture)return route.fulfill({contentType:'image/svg+xml',body:'<svg xmlns="http://www.w3.org/2000/svg" width="600" height="300"><rect width="600" height="300" fill="#e9f3fa"/><text x="40" y="160" font-size="32" fill="#294e68">HP · Du học Hàn Quốc</text></svg>'})
  if(!path.startsWith('/api/'))return route.continue()
  const send=(data,message='Đã lưu nội dung.')=>route.fulfill({json:{success:true,data,message}})
  if(path==='/api/me')return send({nguoi_dung:{id:1,role:'ADMIN',email:'admin@example.test',trang_thai:'HOAT_DONG'}})
  if(path==='/api/thong-bao')return send({items:[],chua_doc:0,pagination:{last_page:1}})
  if(req.method()!=='GET'){
   writes.push({path,method:req.method(),body:req.postData()})
   if(failSave)return route.fulfill({status:422,json:{message:'Nội dung chưa hợp lệ.',errors:{tieu_de:['Vui lòng kiểm tra tiêu đề.']}}})
   if(path==='/api/noi-dung/trang/2')return send({...contact,...req.postDataJSON()})
   if(path==='/api/noi-dung/trang/1')return send(about)
   return send({id:3})
  }
  if(path==='/api/noi-dung/trang/theo-ma/GIOI_THIEU')return send(about)
  if(path==='/api/noi-dung/trang/theo-ma/LIEN_HE')return send(contact)
  if(path==='/api/noi-dung/dich-vu')return send({items:[service],pagination:{total:1,current_page:1,last_page:1}})
  if(path==='/api/noi-dung/tin-tuc')return send({items:[post],pagination:{total:1,current_page:1,last_page:1}})
  if(path==='/api/banner')return send({items:[banner],pagination:{total:1,current_page:1,last_page:1}})
  if(path==='/api/banner/5')return send(banner)
  unexpected.push(path);return route.fulfill({status:503,json:{message:'Unexpected fixture request'}})
 })
 await mkdir(output,{recursive:true})
 async function capture(name){
  for(const width of [1440,820,390]){
   await page.setViewportSize({width,height:900});await page.evaluate(()=>scrollTo(0,0))
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),name+' overflow '+width)
   await expect(page.locator('.management-title-slot h1')).toHaveCount(1);await expect(page.locator('main h1')).toHaveCount(name==='about-preview'?1:0)
   const inputs=page.locator('.hp-content-admin input.form-control:not([type=file]), .hp-content-admin select.form-select')
   for(const el of await inputs.all())assert.equal(Math.round((await el.boundingBox()).height),42,name+' control height')
   await page.screenshot({path:output+name+'-'+width+'.png',fullPage:true})
  }
  await page.setViewportSize({width:1440,height:900})
 }
 async function open(path){await page.goto(origin+'/admin/noi-dung'+path);await expect(page.locator('.management-title-slot h1')).toBeVisible();await expect(page.getByText(/Đang tải/)).toHaveCount(0)}
 await open('');await expect(page.locator('a.content-card')).toHaveCount(5);await capture('hub')
 for(const [path,title] of [['gioi-thieu','Giới thiệu'],['dich-vu','Quản lý dịch vụ'],['tin-tuc','Quản lý tin tức'],['lien-he','Liên hệ'],['banner','Banner trang chủ']]){
  await open('');await page.locator(`.content-card[href='/admin/noi-dung/${path}']`).click();await expect(page.locator('.management-title-slot h1')).toHaveText(title);await expect(page.getByText(/Đang tải/)).toHaveCount(0);await capture(path)
 }
 // About: blocks, preview, unsaved confirmation and image validation.
 await open('/gioi-thieu');await page.getByRole('button',{name:'Xem trước',exact:true}).click();await expect(page.getByRole('region',{name:'Xem trước Giới thiệu'})).toBeVisible();await capture('about-preview')
 await page.getByRole('button',{name:'Đóng xem trước'}).click();await page.locator('#about-title').fill('Thay đổi chưa lưu')
 page.once('dialog',d=>d.accept());await page.getByRole('button',{name:'Hủy thay đổi'}).click();await expect(page.locator('#about-title')).toHaveValue(about.tieu_de)
 page.once('dialog',d=>d.dismiss());await page.getByRole('button',{name:'Xóa khối',exact:true}).click();await expect(page.locator('.about-block-editor')).toHaveCount(1)
 await page.locator('#image-mo_dau').setInputFiles({name:'bad.txt',mimeType:'text/plain',buffer:Buffer.from('bad')});await expect(page.getByRole('alert')).toContainText('Chọn ảnh JPG')
 // Contact: error state retains values, then save unchanged field semantics.
 await open('/lien-he');await page.locator('#page-title').fill('Liên hệ đã chỉnh');failSave=true;await page.getByRole('button',{name:'Lưu nội dung'}).click();await expect(page.getByRole('alert').first()).toBeVisible();await expect(page.locator('#page-title')).toHaveValue('Liên hệ đã chỉnh')
 failSave=false;await page.getByRole('button',{name:'Lưu nội dung'}).click();await expect(page.locator('.alert-success[role=status]')).toContainText('Đã lưu')
 // A valid image for browser upload previews.
 const png=await page.evaluate(()=>{const c=document.createElement('canvas');c.width=16;c.height=16;c.getContext('2d').fillRect(0,0,16,16);return c.toDataURL().split(',')[1]})
 const upload={name:'fixture.png',mimeType:'image/png',buffer:Buffer.from(png,'base64')}
 for(const [path,add,editLabel] of [['dich-vu','Thêm dịch vụ','Tên dịch vụ *'],['tin-tuc','Thêm bài viết','Tiêu đề *'],['banner','Thêm Banner','Tiêu đề (không bắt buộc)']]){
  await open('/'+path);await page.getByRole('button',{name:add,exact:true}).click();await capture(path+'-new');await page.getByRole('button',{name:'Hủy',exact:true}).click()
  await page.getByRole('button',{name:/^Sửa/}).click();await expect(page.getByLabel(editLabel,{exact:true})).not.toHaveValue('');await capture(path+'-edit')
  if(path==='dich-vu'){
   await page.locator('#service-image').setInputFiles(upload);await expect(page.locator('.service-editor-image')).toBeVisible();await page.getByRole('button',{name:'Xem trước nội dung'}).click();await expect(page.locator('#service-preview')).toBeVisible();await capture('service-preview')
   await page.getByRole('button',{name:'Đóng xem trước'}).click();await page.getByRole('button',{name:'Lưu dịch vụ'}).click()
   await expect(page.locator('.hp-service-editor')).toHaveCount(0);assert(writes.at(-1).body.includes('name="hinh_anh"'))
   page.once('dialog',d=>d.dismiss());await page.getByRole('button',{name:'Xóa',exact:true}).click();await expect(page.locator('.content-list-item')).toHaveCount(1)
  }else if(path==='tin-tuc'){
   await page.locator('#post-cover').setInputFiles(upload);await expect(page.locator('.hp-news-cover-editor img')).toBeVisible()
   await page.getByLabel('Chọn ảnh nội dung').setInputFiles(upload);await expect(page.locator('.hp-news-editable figure')).toHaveCount(1)
   await page.locator('.hp-news-editable figure img').click();await page.getByLabel('Mô tả ảnh (alt)').fill('Ảnh minh họa');await capture('news-image-controls')
   await page.getByRole('button',{name:'Lưu nháp',exact:true}).click();await expect(page.locator('.hp-news-admin')).toHaveCount(0);assert(writes.at(-1).body.includes('NHAP'))
   await page.getByRole('button',{name:'Ẩn bài',exact:true}).click();await expect(page.locator('.alert-success[role=status]')).toContainText('Đã lưu');assert.deepEqual(JSON.parse(writes.at(-1).body),{trang_thai:'AN'})
   await page.getByLabel('Lọc trạng thái').selectOption('AN');await expect(page.getByLabel('Lọc trạng thái')).toHaveValue('AN')
   page.once('dialog',d=>d.dismiss());await page.getByRole('button',{name:'Xóa',exact:true}).click()
  }else{
   await page.locator('#banner-hinh_anh').setInputFiles(upload);await expect(page.locator('.banner-form-preview')).toHaveAttribute('src',/^blob:/)
   await page.locator('#banner-hien_thi_tu').fill('2026-12-10T10:00');await page.locator('#banner-hien_thi_den').fill('2026-12-01T10:00')
   await page.getByRole('button',{name:'Lưu Banner'}).click();await expect(page.getByRole('alert')).toContainText('Thời gian kết thúc')
   await page.locator('#banner-hien_thi_den').fill('2026-12-20T10:00');await page.getByRole('button',{name:'Lưu Banner'}).click();await expect(page.locator('.banner-editor')).toHaveCount(0)
   assert(writes.at(-1).body.includes('name="_method"'));await page.getByRole('button',{name:/Ẩn Banner/}).click();await expect(page.locator('.alert-success[role=status]')).toContainText('Đã lưu');assert.deepEqual(JSON.parse(writes.at(-1).body),{trang_thai:'AN'})
  }
 }
 assert.deepEqual(errors,[]);assert.deepEqual(unexpected,[])
})
