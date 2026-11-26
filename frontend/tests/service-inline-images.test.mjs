import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readFile, mkdir, writeFile } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { chromium, expect as baseExpect } from 'playwright/test'
import { contentHarness, password } from './support/content-harness.mjs'
import { serviceImageReferences } from '../src/pages/public/serviceImages.js'
const expect=baseExpect.configure({timeout:15000})
test('Admin inserts real uploaded files at caret, previews groups, replaces/deletes and keeps public layout responsive', {timeout:150000}, async t=>{
  const h=await contentHarness();t.after(()=>h.close())
  const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  const page=await browser.newPage({viewport:{width:1440,height:1000}}),errors=[]
  page.on('pageerror',e=>errors.push(e.message))
  await page.route('**/*',r=>new URL(r.request().url()).origin===h.origin?r.continue():r.abort())
  const auth=await h.api('POST','/login',{email:'admin@content.test',password}), token=auth.data.data.token
  const api=(method,path,body)=>h.api(method,path,body,token)
  const original='## Trước ảnh\nĐoạn giới thiệu.\n\n## Sau ảnh\n- Nội dung giữ nguyên.\n\n<img src=x onerror="window.serviceImageXss=1">'
  for(let n=1;n<=4;n++) assert.equal((await api('POST','/noi-dung/dich-vu',{ten_dich_vu:'Dịch vụ '+n,duong_dan:'dich-vu-'+n,noi_dung:original,thu_tu:n,trang_thai:'CONG_KHAI'})).status,201)
  const before=(await api('GET','/noi-dung/dich-vu')).data.data.items
  await page.goto(h.origin+'/dang-nhap')
  await page.getByLabel('Email',{exact:true}).fill('admin@content.test');await page.getByLabel('Mật khẩu',{exact:true}).fill(password)
  await page.getByRole('button',{name:'Đăng nhập',exact:true}).click();await page.waitForURL(h.origin+'/admin')
  const png=await readFile(new URL('../public/hp-logo.png',import.meta.url)) // Existing HP asset; no generated or remote images.
  const upload=name=>({name,mimeType:'image/png',buffer:png})
  const body=page.getByLabel('Nội dung *',{exact:true})
  async function edit(){await page.goto(h.origin+'/admin/noi-dung/dich-vu');await page.locator('.content-list-item').filter({has:page.getByRole('heading',{name:'Dịch vụ 1',exact:true})}).getByRole('button',{name:'Sửa',exact:true}).click()}
  async function save(){await page.getByRole('button',{name:'Lưu dịch vụ',exact:true}).click();await expect(page.locator('form')).toHaveCount(0)}
  async function choose(button, files){const picker=page.waitForEvent('filechooser');await page.getByRole('button',{name:button,exact:true}).click();await (await picker).setFiles(files);await expect(page.getByRole('button',{name:'Lưu dịch vụ',exact:true})).toBeEnabled()}
  await edit()
  await body.focus();await body.evaluate((e)=>e.setSelectionRange(e.value.indexOf('## Sau'),e.value.indexOf('## Sau')))
  await choose('Chèn ảnh',[upload('hp-1.png'),upload('hp-2.png')])
  await expect(page.locator('.service-inline-image-card')).toHaveCount(2)
  await page.getByLabel('Mô tả ảnh 1',{exact:true}).fill('Ảnh HP thứ nhất')
  await page.getByLabel('Mô tả ảnh 2',{exact:true}).fill('Ảnh HP thứ hai')
  await page.getByRole('button',{name:'Xem trước nội dung',exact:true}).click()
  await expect(page.locator('#service-preview .hp-service-gallery')).toHaveCount(1)
  await expect(page.locator('#service-preview .hp-service-gallery img')).toHaveCount(2)
  assert.ok((await body.inputValue()).indexOf('![')<(await body.inputValue()).indexOf('## Sau'))
  // Nothing is uploaded/published until Save.
  assert.equal((await api('GET','/noi-dung/dich-vu/1')).data.data.noi_dung,original)
  await page.getByLabel('Gộp các ảnh được chọn thành một nhóm').uncheck()
  await body.focus();await body.evaluate(e=>e.setSelectionRange(e.value.length,e.value.length))
  await choose('Chèn ảnh',[upload('hp-3.png'),upload('hp-4.png')])
  await expect(page.locator('#service-preview .hp-service-gallery')).toHaveCount(3)
  await expect(page.locator('#service-preview .hp-service-gallery img')).toHaveCount(4)
  await page.getByLabel('Ảnh đại diện',{exact:true}).setInputFiles(upload('hp-cover.png'))
  await save()
  const saved=(await api('GET','/noi-dung/dich-vu/1')).data.data
  assert.equal(serviceImageReferences(saved.noi_dung).length,4)
  assert.ok(!saved.noi_dung.includes('tam-'))
  assert.equal(Object.keys(saved.anh_noi_dung).length,4)
  const out=new URL('../../work/services-inline-images/',import.meta.url);await mkdir(out,{recursive:true})
  const layouts=[]
  for(const width of [1440,768,390,320]){
    await page.setViewportSize({width,height:1000});await page.goto(h.origin+'/dich-vu')
    await expect(page.locator('.hp-service-section')).toHaveCount(4)
    await expect(page.locator('.hp-service-gallery')).toHaveCount(3)
    for(const img of await page.locator('.hp-service-gallery img').all()) await img.scrollIntoViewIfNeeded()
    await expect.poll(()=>page.locator('.hp-service-gallery img').evaluateAll(xs=>xs.every(i=>i.complete&&i.naturalWidth>0))).toBe(true)
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false)
    assert.equal(await page.evaluate(()=>window.serviceImageXss),undefined)
    await expect(page.locator('.hp-service-content img[src="x"]')).toHaveCount(0)
    const positions=await page.locator('.hp-service-gallery').first().locator('figure').evaluateAll(xs=>xs.map(x=>x.getBoundingClientRect().toJSON()))
    if(width>=768) assert.equal(positions[0].y,positions[1].y)
    else assert.ok(positions[0].bottom<=positions[1].top)
    layouts.push({width,overflow:false,images:4,groups:3})
    if([1440,390].includes(width)) await page.locator('.hp-service-section').first().screenshot({path:fileURLToPath(new URL('uploaded-'+width+'.png',out))})
  }
  await page.setViewportSize({width:390,height:1000});await edit()
  await expect(page.locator('.service-inline-image-card')).toHaveCount(4)
  // Rejection keeps the old image and content intact.
  await choose('Thay ảnh 1',{name:'invalid.svg',mimeType:'image/svg+xml',buffer:Buffer.from('<svg/>')})
  await expect(page.getByRole('alert').filter({hasText:'Chọn ảnh JPG'})).toBeVisible()
  await expect(page.locator('.service-inline-image-card')).toHaveCount(4)
  await choose('Thay ảnh 1',upload('hp-replacement.png'))
  await page.getByRole('button',{name:'Xóa ảnh 2',exact:true}).click()
  await page.getByRole('button',{name:'Xem trước nội dung',exact:true}).click()
  await expect(page.locator('#service-preview .hp-service-gallery img')).toHaveCount(3)
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false)
  await page.locator('.hp-service-editor').screenshot({path:fileURLToPath(new URL('admin-mobile.png',out))})
  await save()
  const changed=(await api('GET','/noi-dung/dich-vu/1')).data.data
  assert.notEqual(serviceImageReferences(changed.noi_dung)[0].path,serviceImageReferences(saved.noi_dung)[0].path)
  assert.equal(changed.hinh_anh,saved.hinh_anh)
  await page.goto(h.origin+'/dich-vu');await expect(page.locator('.hp-service-gallery img')).toHaveCount(3)
  await edit();await choose('Thay ảnh 1',upload('cancelled.png'));await page.getByRole('button',{name:'Hủy',exact:true}).click()
  assert.equal((await api('GET','/noi-dung/dich-vu/1')).data.data.noi_dung,changed.noi_dung)
  await edit()
  while(await page.locator('.service-inline-image-card').count()) await page.getByRole('button',{name:'Xóa ảnh 1',exact:true}).click()
  await page.getByRole('button',{name:'Gỡ ảnh đại diện',exact:true}).click();await save()
  await page.goto(h.origin+'/dich-vu');await expect(page.locator('.hp-service-section')).toHaveCount(4)
  await expect(page.locator('.hp-service-gallery')).toHaveCount(0);await expect(page.locator('.hp-service-photo')).toHaveCount(0)
  await page.goto(h.origin+'/dich-vu/dich-vu-1');await expect(page).toHaveURL(h.origin+'/dich-vu')
  const after=(await api('GET','/noi-dung/dich-vu')).data.data.items
  assert.deepEqual(after.slice(1),before.slice(1))
  for(const key of ['id','ten_dich_vu','duong_dan','thu_tu','trang_thai','created_at'])assert.equal(after[0][key],before[0][key])
  assert.deepEqual(errors,[])
  await writeFile(new URL('test-verification.json',out),JSON.stringify({isolatedDatabase:true,layouts,insertReplaceRemoveCancel:true,noImageGaps:true,pageErrors:errors},null,2))
})