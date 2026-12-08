import test from 'node:test'
import assert from 'node:assert/strict'
import { mkdir } from 'node:fs/promises'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium, expect } from 'playwright/test'

// Real routes and layouts with in-memory API fixtures; no database access.
test('profile layouts, role boundaries and existing actions', { timeout: 120000 }, async t => {
  const entry = 'virtual:profile-ui'
  const server = await createServer({ configFile: false, envDir: false, cacheDir: 'node_modules/.vite-profile-ui-test', plugins: [react(), {
    name: 'profile-ui', resolveId(id) { if (id === entry) return id },
    load(id) { if (id === entry) return `import React from 'react';import{createRoot}from'react-dom/client';import{BrowserRouter}from'react-router-dom';import{AuthContext}from'/src/components/AuthContext.js';import AppRoutes from'/src/routes/AppRoutes.jsx';import api from'/src/api/client.js';import'bootstrap/dist/css/bootstrap.min.css';import'/src/index.css';api.defaults.baseURL='/api';const role=new URLSearchParams(location.search).get('role')||'ADMIN';createRoot(document.getElementById('root')).render(React.createElement(BrowserRouter,null,React.createElement(AuthContext.Provider,{value:{user:{role,email:'fixture@example.test'},status:'authenticated'}},React.createElement(AppRoutes))));` },
    configureServer(vite) { vite.middlewares.use(async (req,res,next) => {
      if (!req.headers.accept?.includes('text/html')) return next()
      res.setHeader('Content-Type','text/html');res.end(await vite.transformIndexHtml(req.url,`<html lang="vi"><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><div id="root"></div><script type="module" src="/@id/${entry}"></script></body></html>`))
    }) },
  }], server: { host: '127.0.0.1', port: 0, hmr: false } })
  await server.listen();t.after(() => server.close())
  const origin = `http://127.0.0.1:${server.httpServer.address().port}`
  const browser = await chromium.launch({ channel:'msedge',headless:true });t.after(() => browser.close())
  await mkdir('../audits/student-profile-ui',{recursive:true})
  const errors=[], unexpected=[]
  for (const role of (process.env.HP_PROFILE_ROLE ? [process.env.HP_PROFILE_ROLE] : ['ADMIN','STUDENT','STAFF'])) {
    const context=await browser.newContext({viewport:{width:1440,height:1000}})
    let student={id:17,ho_ten:'Nguyễn Minh Anh',so_dien_thoai:'0901234567',ngay_sinh:'2004-07-12',gioi_tinh:'NU',cccd:'012345678901',dia_chi:'Thủy Nguyên, Hải Phòng',nguoi_lien_he:'Nguyễn Văn Minh',so_dien_thoai_nguoi_lien_he:'0912345678',truong_da_tot_nghiep:'THPT Bạch Đằng',nam_tot_nghiep:2022,diem_trung_binh:8.5,thang_diem_gpa:10,trinh_do_topik:0,khoang_trong_hoc_tap:0,thoi_diem_khai_bao:'2026-11-29',cho_phep_chinh_sua:false,phien_ban_ho_so:1,nguoi_dung:{email:'minhanh@example.test',trang_thai:'HOAT_DONG'}}
    let conflict=false
    const writes=[],reads=[]
    await context.route('**/*',async route=>{
      const req=route.request(),url=new URL(req.url()),method=req.method()
      if(url.origin!==origin)return route.abort()
      if(!url.pathname.startsWith('/api/'))return route.continue()
      const path=url.pathname.slice(4),respond=data=>route.fulfill({json:{success:true,data,message:'Đã cập nhật hồ sơ.'}})
      if(method==='GET')reads.push(path)
      if(path==='/thong-bao')return respond({items:[],chua_doc:0,pagination:{last_page:1}})
      if(path==='/ho-so-dang-ky')return respond({items:[],tong_quan:{ho_so:0,cho_duyet:0,giay_to:0,bo_sung:0},pagination:{total:0,current_page:1,last_page:1}})
      if(path.endsWith('/danh-muc'))return respond({systems:[],industries:[],regions:[]})
      if(['/he-du-hoc','/nganh-hoc','/khu-vuc','/hoc-sinh'].includes(path))return respond({items:[],pagination:{total:0,current_page:1,last_page:1}})
      if(path==='/hoc-sinh/thong-ke')return respond({tong_so:0,hoat_dong:0,bi_khoa:0})
      if(path==='/hoc-sinh/17'||path.startsWith('/hoc-sinh/17/')||path.startsWith('/student/ho-so-ca-nhan')){
        if(method!=='GET'){
          writes.push({path,method,payload:req.postDataJSON()})
          if(conflict)return route.fulfill({status:409,json:{message:'Hồ sơ đã thay đổi. Vui lòng tải lại.'}})
          student={...student,...req.postDataJSON(),phien_ban_ho_so:student.phien_ban_ho_so+1}
          if(path.endsWith('/hoan-tat'))student={...student,cho_phep_chinh_sua:false,hoan_tat_luc:'2026-11-29T09:30:00+07:00'}
        }
        return respond(student)
      }
      unexpected.push(path);return route.fulfill({status:500,json:{}})
    })
    const page=await context.newPage();page.on('pageerror',e=>errors.push(e.message));page.on('dialog',d=>d.accept())
    await page.goto(`${origin}${role==='ADMIN'?'/admin/hoc-sinh/17':role==='STUDENT'?'/hoc-sinh':'/staff'}?role=${role}`)
    if(role==='STAFF'){
      await expect(page.getByRole('heading',{name:'Tổng quan công việc',exact:true})).toBeVisible()
      await expect(page.locator('.sp-view')).toHaveCount(0)
      await page.goto(`${origin}/admin/hoc-sinh/17?role=STAFF`);await expect(page).toHaveURL(/\/staff$/)
      assert.equal(reads.includes('/hoc-sinh/17'),false);await context.close();continue
    }
    await expect(page.locator('.sp-avatar')).toHaveText('MA', {timeout:15000})
    if (process.env.HP_PROFILE_PERMISSIONS_ONLY !== '1') {
    // Compare computed typography against the actual dossier styles loaded by AppRoutes.
    const typography = role === 'STUDENT' ? [] : await page.evaluate(() => {
      const reference = document.createElement('section')
      reference.className = 'dossier-dashboard hp-dossier-detail'
      reference.hidden = true
      reference.innerHTML = '<div class="dossier-identity"><h2>Heading</h2></div><div class="hp-info-tab"><div class="hp-info-heading"><h2>Card</h2></div><dl class="hp-info-grid"><dt>Label</dt><dd>Value</dd></dl><span class="hp-info-status-badge">Status</span><button class="btn btn-primary">Action</button></div>'
      document.getElementById('root').append(reference)
      const pairs = [
        ['.sp-identity h2', '.dossier-identity h2'], ['.sp-card-title', '.hp-info-heading h2'],
        ['.sp-fields dt', '.hp-info-grid dt'], ['.sp-fields dd', '.hp-info-grid dd'],
        ['.sp-badge', '.hp-info-status-badge'], ['.sp-view .btn-primary', '.hp-info-tab .btn'],
      ]
      const mismatches = pairs.flatMap(([actual, expected]) => {
        const a = getComputedStyle(document.querySelector(actual)), b = getComputedStyle(reference.querySelector(expected))
        return ['fontFamily','fontSize','fontWeight','lineHeight'].filter(key => a[key] !== b[key]).map(key => ({actual, key, value:a[key], expected:b[key]}))
      })
      reference.remove()
      return mismatches
    })
    assert.deepEqual(typography, [])
    assert.equal(await page.locator('.sp-view .btn-primary').first().evaluate(el=>getComputedStyle(el).backgroundImage),'none')
    await expect(page.locator('.sp-fields dt')).toHaveCount(18)
    await expect(page.locator('.sp-fields dd').filter({hasText:/^0$/})).toHaveCount(2)
    assert.equal(reads.filter(p=>p===(role==='ADMIN'?'/hoc-sinh/17':'/student/ho-so-ca-nhan')).length,1)
    for(const width of [1440,1024,768,390,320]){
      await page.setViewportSize({width,height:1000})
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),`${role} overflow at ${width}`)
      if(role==='ADMIN') {
      const cols=await page.locator('.sp-column').evaluateAll(nodes=>nodes.map(n=>n.getBoundingClientRect().toJSON()))
      if(width>=1024){assert.equal(cols[0].y,cols[1].y);assert.ok(Math.abs(cols[0].width/cols[1].width-7/5)<0.02)}else assert.ok(cols[1].y>cols[0].y)
      if(width===1440){
        const states=await page.locator('.sp-permissions > div').evaluateAll(nodes=>nodes.map(n=>n.getBoundingClientRect().y));assert.equal(states[0],states[1])
        const cards=await page.locator('.sp-column > .sp-card').evaluateAll(nodes=>nodes.map(n=>n.getBoundingClientRect().toJSON()));assert.equal(cards[1].y,cards[3].y)
      }
      } else {
        const cards=await page.locator('.sp-column > .sp-card').evaluateAll(es=>es.map(e=>e.getBoundingClientRect().toJSON()));
        if(width>700){assert.equal(cards[0].y,cards[2].y);assert.ok(Math.abs(cards[0].width-cards[2].width)<1);assert.equal(cards[1].y,cards[3].y)}else{assert.ok(cards[2].y>cards[0].y);assert.ok(cards[1].y>cards[2].y)}
        await expect(page.locator('.sp-card-title').first()).toHaveCSS('font-size','19px');await expect(page.locator('.sp-card-title').first()).toHaveCSS('font-weight','700');
      }
      if([1440,390].includes(width))await page.screenshot({path:`../audits/student-profile-ui/${role}-${width}.png`,fullPage:true})
    }
    }
    await page.setViewportSize({width:1440,height:1000})
    if(role==='ADMIN'){
      await expect(page.getByRole('button',{name:/quyền chỉnh sửa/})).toHaveCount(0)
      await expect(page.locator('.sp-view input,.sp-view textarea,.sp-view select')).toHaveCount(0)
      await page.getByRole('link',{name:'Quản lý tài khoản',exact:true}).click()
      await expect(page).toHaveURL(/\/admin\/hoc-sinh\/17\/sua$/)
      await expect(page.getByRole('heading',{name:'Quản lý tài khoản học sinh',exact:true})).toBeVisible()
      await expect(page.locator('form input')).toHaveCount(1)
      await expect(page.locator('form textarea,form select,input[name="ho_ten"],input[name="password"]')).toHaveCount(0)
      await page.getByLabel('Email *',{exact:true}).fill('updated@example.test')
      await page.getByRole('button',{name:'Lưu thay đổi',exact:true}).click()
      await expect(page).toHaveURL(/\/admin\/hoc-sinh\/17$/)
      assert.deepEqual(writes[0],{path:'/hoc-sinh/17',method:'PUT',payload:{email:'updated@example.test',phien_ban_hien_tai:1}})
      assert.equal(writes.some(write=>write.path.endsWith('/quyen-chinh-sua')),false)
      await page.getByRole('link',{name:'Về danh sách',exact:true}).click();await expect(page).toHaveURL(/\/admin\/hoc-sinh$/)
    }else{
      const personal=page.getByRole('region',{name:'Thông tin cá nhân',exact:true})
      await personal.getByRole('button',{name:'Chỉnh sửa',exact:true}).click()
      await expect(personal.locator('fieldset')).toHaveCount(3)
      await personal.getByLabel('Họ và tên *',{exact:true}).fill('Nguyễn Minh Anh cập nhật')
      await page.screenshot({path:'../audits/student-profile-ui/STUDENT-edit-1440.png',fullPage:true})
      await page.setViewportSize({width:390,height:1000});assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1))
      await personal.getByRole('button',{name:'Lưu nháp',exact:true}).click()
      await expect(personal.getByRole('status')).toContainText('Đã cập nhật hồ sơ.')
      assert.deepEqual(writes[0].payload,{ho_ten:'Nguyễn Minh Anh cập nhật',phien_ban_hien_tai:1})
      await personal.getByRole('button',{name:'Hủy chỉnh sửa',exact:true}).click();await expect(personal.locator('form')).toHaveCount(0)
      await personal.getByRole('button',{name:'Chỉnh sửa',exact:true}).click()
      conflict=true;await personal.getByRole('button',{name:'Lưu nháp',exact:true}).click()
      await expect(personal.getByRole('button',{name:'Lưu nháp',exact:true})).toBeDisabled()
      await expect(personal.getByLabel('Họ và tên *',{exact:true})).toHaveValue('Nguyễn Minh Anh cập nhật')
      conflict=false;await personal.getByRole('button',{name:'Tải lại hồ sơ',exact:true}).click()
      await personal.getByRole('button',{name:'Chỉnh sửa',exact:true}).click()
      await personal.getByRole('button',{name:'Hoàn tất thông tin',exact:true}).click()
      await expect(personal.getByText('Đã hoàn tất',{exact:true})).toBeVisible()
      await expect(personal.getByRole('button',{name:'Chỉnh sửa',exact:true})).toBeVisible()
      await expect(personal.getByText('Được chủ động chỉnh sửa',{exact:true})).toBeVisible()
      assert.equal(writes.at(-1).path,'/student/ho-so-ca-nhan/hoan-tat')
      await personal.getByRole('button',{name:'Chỉnh sửa',exact:true}).click()
      await expect(personal.locator('input[name="email"],input[name="password"],select[name="role"],select[name="trang_thai"]')).toHaveCount(0)
      await personal.getByLabel('Địa chỉ *',{exact:true}).fill('Địa chỉ sau hoàn tất')
      await personal.getByRole('button',{name:'Lưu nháp',exact:true}).click()
      await expect(personal.getByRole('status')).toContainText('Đã cập nhật hồ sơ.')
      assert.deepEqual(writes.at(-1).payload,{dia_chi:'Địa chỉ sau hoàn tất',phien_ban_hien_tai:3})
    }
    await context.close()
  }
  assert.deepEqual(errors,[]);assert.deepEqual(unexpected,[])
})
