// Real UI -> real Laravel -> disposable SQLite :memory: and temporary image storage.
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readFile, mkdir } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { chromium, expect as baseExpect } from 'playwright/test'
import { contentHarness, password } from './support/content-harness.mjs'
const expect = baseExpect.configure({ timeout: 15000 })

test('Services: image lifecycle, editing, preview, ordering, publishing and responsive one-page reading', { timeout: 150000 }, async t => {
  const h = await contentHarness(); t.after(()=>h.close())
  const browser = await chromium.launch({channel:'msedge',headless:true}); t.after(()=>browser.close())
  const context = await browser.newContext({viewport:{width:1440,height:1050}})
  await context.route('**/*',r=>new URL(r.request().url()).origin===h.origin?r.continue():r.abort())
  const page = await context.newPage(), errors=[]
  page.on('pageerror',e=>errors.push(e.message))
  const auth = await h.api('POST','/login',{email:'admin@content.test',password})
  const token=auth.data.data.token
  const api=(method,path,body)=>h.api(method,path,body,token)
  await page.goto(h.origin+'/dang-nhap')
  await page.getByLabel('Email',{exact:true}).fill('admin@content.test')
  await page.getByLabel('Mật khẩu',{exact:true}).fill(password)
  await page.getByRole('button',{name:'Đăng nhập',exact:true}).click()
  await page.waitForURL(h.origin+'/admin')
  const imagePath=fileURLToPath(new URL('../public/hp-logo.png',import.meta.url))
  const png=await readFile(imagePath)
  const body='## Nội dung hỗ trợ\n- Mục thứ nhất\n- Mục thứ hai\n\n### Quy trình\n1. Trao đổi\n2. Chuẩn bị\n\nĐoạn văn đầy đủ.\nGiữ xuống dòng.\n\n<script>window.serviceXss=1</script>'
  async function openEdit(name) {
    await page.goto(h.origin+'/admin/noi-dung/dich-vu')
    await page.locator('.content-list-item').filter({has:page.getByRole('heading',{name,exact:true})}).getByRole('button',{name:'Sửa',exact:true}).click()
  }
  async function save() {
    await page.getByRole('button',{name:'Lưu dịch vụ',exact:true}).click()
    await expect(page.locator('form')).toHaveCount(0)
  }
  for(let n=1;n<=2;n++){
    await page.goto(h.origin+'/admin/noi-dung/dich-vu')
    await page.getByRole('button',{name:'Thêm dịch vụ',exact:true}).click()
    await page.getByLabel('Tên dịch vụ *',{exact:true}).fill('Dịch vụ kiểm thử '+n)
    await page.getByLabel('Đường dẫn *',{exact:true}).fill('dich-vu-kiem-thu-'+n)
    await page.getByLabel('Tóm tắt',{exact:true}).fill('Nội dung kiểm thử trong dữ liệu tạm.')
    await page.getByLabel('Nội dung *',{exact:true}).fill(body)
    await page.getByLabel('Thứ tự',{exact:true}).fill(String(n))
    await page.getByLabel('Trạng thái',{exact:true}).selectOption('CONG_KHAI')
    await page.getByLabel('Ảnh đại diện',{exact:true}).setInputFiles(imagePath)
    await page.getByRole('button',{name:'Xem trước nội dung',exact:true}).click()
    await expect(page.locator('#service-preview h3')).toHaveText('Nội dung hỗ trợ')
    await expect(page.locator('#service-preview ul li')).toHaveCount(2)
    await expect(page.locator('#service-preview script')).toHaveCount(0)
    await save()
  }
  let items=(await api('GET','/noi-dung/dich-vu')).data.data.items
  const firstId=items[0].id, secondId=items[1].id, original=items[0].hinh_anh
  assert.ok(original.startsWith('dich-vu/'))
  // UI text-only save retains the original image; toolbar and preview share rendering.
  await openEdit('Dịch vụ kiểm thử 1')
  const textarea=page.getByLabel('Nội dung *',{exact:true})
  await textarea.fill('Tiêu đề từ thanh công cụ')
  await textarea.selectText()
  await page.getByRole('button',{name:'Tiêu đề phụ',exact:true}).click()
  await expect(textarea).toHaveValue('## Tiêu đề từ thanh công cụ')
  await textarea.fill(body)
  await save()
  assert.equal((await api('GET','/noi-dung/dich-vu/'+firstId)).data.data.hinh_anh,original)
  const screenshots=new URL('../../work/services-one-page/',import.meta.url); await mkdir(screenshots,{recursive:true})
  await page.goto(h.origin+'/dich-vu')
  await expect(page.locator('.hp-service-section')).toHaveCount(2)
  await expect(page.getByRole('link',{name:/Xem chi tiết/})).toHaveCount(0)
  await expect(page.locator('.hp-service-content h3')).toHaveCount(2)
  assert.equal(await page.evaluate(()=>window.serviceXss),undefined)
  const sections=page.locator('.hp-service-section')
  for(const width of [1440,1024,768,390,320]){
    await page.setViewportSize({width,height:1050})
    for(const img of await page.locator('.hp-service-photo img').all()) await img.scrollIntoViewIfNeeded()
    await expect.poll(()=>page.locator('.hp-service-photo img').evaluateAll(xs=>xs.every(i=>i.complete&&i.naturalWidth>0))).toBe(true)
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false)
    const boxes=await sections.evaluateAll(xs=>xs.map(s=>({image:s.querySelector('img').getBoundingClientRect().toJSON(),text:s.querySelector('.hp-service-copy').getBoundingClientRect().toJSON()})))
    if(width>=768){assert.ok(boxes[0].image.x<boxes[0].text.x);assert.ok(boxes[1].image.x>boxes[1].text.x)}
    else {assert.ok(boxes[0].image.bottom<=boxes[0].text.top+1);assert.ok(boxes[1].image.bottom<=boxes[1].text.top+1)}
    if([1440,768,390].includes(width))await page.screenshot({path:fileURLToPath(new URL('test-images-'+width+'.png',screenshots)),fullPage:true})
  }
  await page.goto(h.origin+'/dich-vu/dich-vu-kiem-thu-1')
  await expect(page).toHaveURL(h.origin+'/dich-vu')
  // Invalid upload rejected by backend without replacing the old image.
  const bad=new FormData();bad.append('_method','PUT');bad.append('hinh_anh',new Blob(['<svg onload="alert(1)"/>'],{type:'image/svg+xml'}),'bad.svg')
  const rejected=await fetch(h.origin+'/api/noi-dung/dich-vu/'+firstId,{method:'POST',headers:{Authorization:'Bearer '+token},body:bad})
  assert.equal(rejected.status,422)
  assert.equal((await api('GET','/noi-dung/dich-vu/'+firstId)).data.data.hinh_anh,original)
  await openEdit('Dịch vụ kiểm thử 1')
  await page.getByLabel('Ảnh đại diện',{exact:true}).setInputFiles({name:'too-large.png',mimeType:'image/png',buffer:Buffer.alloc(4*1024*1024+1)})
  await expect(page.getByRole('button',{name:'Lưu dịch vụ',exact:true})).toBeDisabled()
  await page.getByRole('button',{name:'Hoàn tác thay đổi ảnh',exact:true}).click()
  await page.getByLabel('Ảnh đại diện',{exact:true}).setInputFiles({name:'replacement.png',mimeType:'image/png',buffer:png})
  await save()
  const replaced=(await api('GET','/noi-dung/dich-vu/'+firstId)).data.data.hinh_anh
  assert.notEqual(replaced,original)
  await openEdit('Dịch vụ kiểm thử 1')
  await page.getByRole('button',{name:'Gỡ ảnh đại diện',exact:true}).click()
  await page.getByRole('button',{name:'Xem trước nội dung',exact:true}).click()
  await expect(page.locator('#service-preview .hp-service-photo')).toHaveCount(0)
  await save()
  assert.equal((await api('GET','/noi-dung/dich-vu/'+firstId)).data.data.hinh_anh,null)
  await page.goto(h.origin+'/dich-vu')
  await expect(sections.first()).not.toHaveClass(/has-image/)
  await expect(sections.first().locator('.hp-service-photo')).toHaveCount(0)
  // Reorder and hide/show through Admin; public response follows immediately on navigation.
  await openEdit('Dịch vụ kiểm thử 2')
  await page.getByLabel('Thứ tự',{exact:true}).fill('0');await save()
  await page.goto(h.origin+'/dich-vu');await expect(sections.first().locator('h2')).toHaveText('Dịch vụ kiểm thử 2')
  await openEdit('Dịch vụ kiểm thử 2')
  await page.getByLabel('Trạng thái',{exact:true}).selectOption('AN');await save()
  await page.goto(h.origin+'/dich-vu');await expect(sections).toHaveCount(1)
  await openEdit('Dịch vụ kiểm thử 2')
  await page.getByLabel('Trạng thái',{exact:true}).selectOption('CONG_KHAI')
  await page.getByRole('button',{name:'Xem trước nội dung',exact:true}).click()
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false)
  await page.screenshot({path:fileURLToPath(new URL('admin-mobile.png',screenshots)),fullPage:true})
  await save()
  await page.goto(h.origin+'/dich-vu');await expect(sections).toHaveCount(2)
  // The existing delete action still works only on this disposable test database.
  await page.goto(h.origin+'/admin/noi-dung/dich-vu')
  page.once('dialog',d=>d.accept())
  await page.locator('.content-list-item').filter({has:page.getByRole('heading',{name:'Dịch vụ kiểm thử 2',exact:true})}).getByRole('button',{name:'Xóa',exact:true}).click()
  await expect(page.locator('.content-list-item')).toHaveCount(1)
  assert.equal((await api('GET','/noi-dung/dich-vu/'+secondId)).status,404)
  assert.deepEqual(errors,[])
})
