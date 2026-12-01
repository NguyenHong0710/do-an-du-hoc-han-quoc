// Render real Admin UI; all requests are mocked, with no backend/database writes.
import assert from 'node:assert/strict'
import test from 'node:test'
import { mkdir } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { chromium, expect } from 'playwright/test'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'

const root = fileURLToPath(new URL('../', import.meta.url))
const output = fileURLToPath(new URL('../../work/dossier-editor-ui/', import.meta.url))
async function fixture(t) {
  const entry = 'virtual:dossier-editor.jsx'
  const server = await createServer({ root, configFile: false, cacheDir: root + '/node_modules/.vite-dossier-editor-test', plugins: [react(), {
    name: 'dossier-editor-ui', resolveId: id => id === entry ? '\0' + entry : null,
    load(id) {
      if (id !== '\0' + entry) return
      return `import React from 'react'; import {createRoot} from 'react-dom/client';
        import {MemoryRouter,Routes,Route} from 'react-router-dom';
        import 'bootstrap/dist/css/bootstrap.min.css'; import '/src/index.css';
        import {AuthContext} from '/src/components/AuthContext.js';
        import AdminLayout from '/src/layouts/AdminLayout.jsx';
        import Editor from '/src/pages/admin/HoSoChinhSua.jsx';
        import api from '/src/api/client.js'; api.defaults.baseURL='/api';
        const query=new URLSearchParams(location.search);
        const el=React.createElement; createRoot(document.getElementById('root')).render(el(AuthContext.Provider,{value:{user:{role:'ADMIN',email:'admin@hp.example'},status:'ready'}},el(MemoryRouter,{initialEntries:[query.get('create')?'/admin/ho-so/them':'/admin/ho-so/2/sua']},el(Routes,null,el(Route,{path:'/admin',element:el(AdminLayout)},el(Route,{path:'ho-so/them',element:el(Editor)}),el(Route,{path:'ho-so/:id/sua',element:el(Editor)}),el(Route,{path:'ho-so/:id',element:el('h1',null,'Chi tiết hồ sơ')}))))));`
    },
    configureServer(vite) { vite.middlewares.use('/__editor__', async (_req, res, next) => {
      try { res.setHeader('Content-Type','text/html'); res.end(await vite.transformIndexHtml('/__editor__',`<html lang="vi"><head><meta name="viewport" content="width=device-width, initial-scale=1"></head><body><div id="root"></div><script type="module" src="/@id/${entry}"></script></body></html>`)) } catch(error) { next(error) }
    }) },
  }], server: { host: '127.0.0.1', port: 0, hmr: false } })
  await server.listen(); t.after(() => server.close())
  const origin = 'http://127.0.0.1:' + server.httpServer.address().port
  const browser = await chromium.launch({ channel: 'msedge', headless: true }); t.after(() => browser.close())
  const page = await browser.newPage({ viewport: { width:1440,height:1000 } })
  const current = { id:1,ho_ten:'Nguyễn Minh Anh',ma_nhan_vien:'NV001',nguoi_dung:{email:'minhanh@hp.example'} }
  const other = { id:2,ho_ten:'Trần Hoàng Nam',ma_nhan_vien:'NV002',nguoi_dung:{email:'hoangnam@hp.example'} }
  const file = { id:2,ma_ho_so:'HP-2026-00128',hoc_sinh:{id:3,ho_ten:'Nguyễn Thảo Linh'},nhan_vien_id:1,nhan_vien:current,ghi_chu:'Học sinh dự kiến nhập học kỳ tháng 9. Ưu tiên các trường tại Seoul.',ma_cap_nhat:'version-1',trang_thai:'DANG_XU_LY' }
  const state = { studentMany:false, studentSearches:[], creates:[], many:false, failStaff:false, saveStatus:200, searches:[], saves:[], errors:[], unexpected:[] }
  page.on('pageerror', e => state.errors.push(e.message))
  await page.route('**/*', async route => {
    const request=route.request(), url=new URL(request.url())
    if(url.origin!==origin) return route.abort()
    if(!url.pathname.startsWith('/api/')) return route.continue()
    const send=(data,status=200)=>route.fulfill({json:{data},status})
    if(url.pathname==='/api/thong-bao') return send({items:[],chua_doc:0,pagination:{last_page:1}})
    if(url.pathname==='/api/hoc-sinh') {
      const query=Object.fromEntries(url.searchParams); state.studentSearches.push(query)
      const items=[{id:3,ho_ten:'Nguyễn Thảo Linh',email:'linh@hp.example'},{id:4,ho_ten:'Trần An',email:'an@hp.example'}]
      const pageNumber=Number(query.page), pool=state.studentMany?[items[pageNumber-1]]:items
      return send({items:pool.filter(item=>(item.ho_ten+' '+item.email).toLowerCase().includes((query.search||'').toLowerCase())),pagination:{total:state.studentMany?16:2,current_page:pageNumber,last_page:state.studentMany?2:1}})
    }
    if(url.pathname==='/api/ho-so-du-hoc' && request.method()==='POST') {
      state.creates.push(request.postDataJSON())
      if(state.saveStatus===422) return route.fulfill({status:422,json:{errors:{hoc_sinh_id:['Học sinh đã có hồ sơ đang xử lý.']}}})
      return send(file)
    }
    if(url.pathname==='/api/admin/nhan-vien') {
      const query=Object.fromEntries(url.searchParams); state.searches.push(query)
      assert.equal(query.trang_thai,'DANG_LAM'); assert.equal(query.trang_thai_tai_khoan,'HOAT_DONG'); assert.equal(query.per_page,'15')
      if(state.failStaff) return send({},503)
      const term=(query.search||'').toLowerCase(), pageNumber=Number(query.page)
      const pool=state.many?(pageNumber===1?[current]:[other]):[current,other]
      const items=pool.filter(item=>[item.ho_ten,item.ma_nhan_vien,item.nguoi_dung.email].some(value=>value.toLowerCase().includes(term)))
      return send({items,pagination:{total:state.many?16:items.length,current_page:pageNumber,last_page:state.many?2:1}})
    }
    if(url.pathname==='/api/ho-so-du-hoc/2') {
      if(request.method()==='PUT') {
        state.saves.push(request.postDataJSON())
        if(state.saveStatus!==200) return route.fulfill({status:state.saveStatus,json:state.saveStatus===422?{errors:{nhan_vien_id:['Nhân viên không còn đủ điều kiện.']}}:{message:'Hồ sơ đã được cập nhật. Hãy tải lại.'}})
      }
      return send(file)
    }
    state.unexpected.push(url.pathname); return route.abort()
  })
  await page.goto(origin+'/__editor__')
  const combo=page.getByRole('combobox',{name:'Nhân viên phụ trách *',exact:true})
  await expect(combo).toHaveValue('Nguyễn Minh Anh — NV001')
  return {page,combo,state,file,origin}
}

test('Dossier editor: responsive layout, search, pagination, keyboard, notes and unchanged save payload', {timeout:90000}, async t=>{
  const {page,combo,state,origin}=await fixture(t)
  await mkdir(output,{recursive:true})
  const note=page.getByLabel('Ghi chú tổng quát',{exact:true})
  const initialHeight=await note.evaluate(el=>el.clientHeight)
  assert(initialHeight<=110)
  await expect(page.locator('.hp-edit-help, .hp-edit-guidance, .hp-edit-conditions')).toHaveCount(0)
  for(const width of [1440,820,390,320]) {
    await page.setViewportSize({width,height:1000})
    assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth))
    assert((await page.locator('.hp-edit-card').boundingBox()).width<=900)
    await page.screenshot({path:output+`editor-${width}.png`,fullPage:true})
    await combo.click(); await expect(page.getByRole('option')).toHaveCount(2)
    await expect(page.getByRole('button',{name:'Sau',exact:true})).toHaveCount(0)
    await expect(page.getByRole('button',{name:'Tìm',exact:true})).toHaveCount(0)
    assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth))
    await page.screenshot({path:output+`dropdown-${width}.png`,fullPage:true})
    await combo.press('Escape'); await expect(combo).toHaveValue('Nguyễn Minh Anh — NV001')
  }
  await page.setViewportSize({width:1440,height:1000})
  for(const query of ['Trần Hoàng Nam','NV002','hoangnam@hp.example']) {
    await combo.fill(query); await expect(page.getByRole('option')).toHaveCount(1)
    await expect(page.getByRole('option')).toContainText('Trần Hoàng Nam')
  }
  await combo.fill('khong-co-ket-qua'); await expect(page.getByText('Không tìm thấy nhân viên phù hợp.')).toBeVisible()
  await combo.press('Escape'); await expect(combo).toHaveValue('Nguyễn Minh Anh — NV001')
  state.many=true
  await combo.click(); await expect(page.getByRole('button',{name:'Sau',exact:true})).toBeEnabled()
  await page.getByRole('button',{name:'Sau',exact:true}).click()
  await expect(page.getByText('16 kết quả · Trang 2/2')).toBeVisible()
  await expect(page.getByRole('button',{name:'Sau',exact:true})).toBeDisabled()
  await page.getByRole('option',{name:/Trần Hoàng Nam/}).click()
  await expect(combo).toHaveValue('Trần Hoàng Nam — NV002')
  assert(state.searches.some(q=>q.page==='2'))
  state.many=false; state.failStaff=true
  await combo.click(); await expect(page.getByRole('alert')).toContainText('Không tải được danh sách nhân viên.')
  state.failStaff=false; await page.getByRole('button',{name:'Thử lại',exact:true}).click()
  await expect(page.getByRole('option')).toHaveCount(2)
  await combo.fill('NV001'); await expect(page.getByRole('option')).toHaveCount(1)
  await combo.press('ArrowDown'); await combo.press('Enter')
  await expect(combo).toHaveValue('Nguyễn Minh Anh — NV001'); assert.equal(state.saves.length,0)
  await combo.fill('NV002'); await expect(page.getByRole('option')).toHaveCount(1)
  await combo.press('ArrowDown'); await combo.press('Enter')
  await note.fill(Array.from({length:10},(_,i)=>'Nội dung ghi chú dòng '+i).join('\n'))
  assert((await note.evaluate(el=>el.clientHeight))>initialHeight)
  await note.fill('  Ghi chú đã cập nhật  ')
  await page.getByRole('button',{name:'Lưu thay đổi',exact:true}).click()
  await expect(page.getByRole('heading',{name:'Chi tiết hồ sơ',exact:true})).toBeVisible()
  assert.deepEqual(state.saves,[{ma_cap_nhat:'version-1',nhan_vien_id:2,ghi_chu:'Ghi chú đã cập nhật'}])
  await page.goto(origin+'/__editor__?create=1')
  await expect(page.getByRole('heading',{name:'Tạo hồ sơ du học'})).toBeVisible()
  await expect(page.locator('.hp-dossier-create-form')).toHaveCount(1)
  await expect(page.getByRole('button',{name:'Tìm',exact:true})).toHaveCount(2)
  assert.deepEqual(state.errors,[]); assert.deepEqual(state.unexpected,[])
})

test('Dossier editor: validation, blocked save, reload, cancelled file and navigation', {timeout:60000}, async t=>{
  const {page,combo,state,file,origin}=await fixture(t)
  state.saveStatus=422
  await page.getByRole('button',{name:'Lưu thay đổi',exact:true}).click()
  await expect(combo).toHaveAttribute('aria-invalid','true'); await expect(combo).toBeEnabled()
  await expect(page.getByRole('button',{name:'Lưu thay đổi',exact:true})).toBeEnabled()
  state.saveStatus=409
  await page.getByRole('button',{name:'Lưu thay đổi',exact:true}).click()
  await expect(combo).toBeDisabled(); await expect(page.getByLabel('Ghi chú tổng quát')).toBeDisabled()
  await expect(page.getByRole('button',{name:'Lưu thay đổi',exact:true})).toBeDisabled()
  await page.getByRole('button',{name:'Tải lại hồ sơ',exact:true}).click()
  await expect(combo).toBeEnabled(); await expect(combo).toHaveValue('Nguyễn Minh Anh — NV001')
  for(const name of ['Hủy','Quay lại chi tiết hồ sơ']) {
    await page.getByRole('link',{name,exact:true}).click()
    await expect(page.getByRole('heading',{name:'Chi tiết hồ sơ',exact:true})).toBeVisible()
    await page.goto(origin+'/__editor__')
  }
  assert.equal(state.saves.length,2)
  file.trang_thai='DA_HUY'; await page.reload()
  await expect(page.getByText('Hồ sơ đã hủy chỉ được tra cứu.')).toBeVisible()
  await expect(combo).toHaveCount(0)
  assert.deepEqual(state.errors,[]); assert.deepEqual(state.unexpected,[])
})


test('Dossier create: compact columns, responsive controls, selection, pagination and unchanged payload', {timeout:60000}, async t=>{
  const {page,state,origin}=await fixture(t)
  await page.goto(origin+'/__editor__?create=1')
  await expect(page.locator('#hoc_sinh-id option')).toHaveCount(3)
  await expect(page.locator('#nhan_vien-id option')).toHaveCount(3)
  assert.equal(state.studentSearches.length,1); assert.equal(state.searches.length,1)
  await expect(page.getByText(/Trang 1\/1/)).toHaveCount(0)
  await expect(page.locator('.hp-edit-guidance, .hp-edit-conditions')).toHaveCount(0)
  await expect(page.getByRole('button',{name:'Sau',exact:true})).toHaveCount(0)
  await expect(page.getByRole('button',{name:'Trước',exact:true})).toHaveCount(0)
  await expect(page.locator('.admin-content h1')).toHaveCount(0)
  await expect(page.locator('.management-title-slot h1',{hasText:'Tạo hồ sơ du học'})).toHaveCount(1)
  await mkdir(output,{recursive:true})
  for(const width of [1440,1366,820,390,320]) {
    await page.setViewportSize({width,height:width>=1024?768:1000})
    assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth))
    const boxes=await page.locator('.hp-edit-section').evaluateAll(els=>els.map(el=>{const r=el.getBoundingClientRect();return {top:r.top,width:r.width}}))
    assert(width>=768 ? boxes[0].top===boxes[1].top && Math.abs(boxes[0].width-boxes[1].width)<1 : boxes[0].top<boxes[1].top)
    for(const search of await page.locator('.ho-so-picker-search').all()) {
      const input=await search.locator('input').boundingBox(),button=await search.locator('button').boundingBox()
      assert.equal(input.y,button.y); assert.equal(input.height,42); assert.equal(button.height,42)
    }
    for(const select of await page.locator('select').all()) assert.equal((await select.boundingBox()).height,42)
    const form=await page.locator('form.hp-edit-card').boundingBox(),create=await page.getByRole('button',{name:'Tạo hồ sơ',exact:true}).boundingBox()
    assert(create.y+create.height<form.y+form.height)
    if(width>=1024) assert(form.y+form.height<=768)
    await page.screenshot({path:output+'create-'+width+'.png',fullPage:true})
  }
  await page.setViewportSize({width:1366,height:768})
  const student=page.locator('#hoc_sinh-id'), staff=page.locator('#nhan_vien-id')
  await student.selectOption('3'); await staff.selectOption('1')
  const studentPanel=page.getByRole('region',{name:'Thông tin học sinh'}),staffPanel=page.getByRole('region',{name:'Nhân viên phụ trách'})
  const before=state.studentSearches.length
  await page.locator('#hoc_sinh-search').fill('  Trần  ')
  assert.equal(state.studentSearches.length,before)
  await studentPanel.getByRole('button',{name:'Tìm',exact:true}).click()
  await expect(student.locator('option')).toHaveCount(3); await expect(student).toHaveValue('3')
  assert.equal(state.studentSearches.at(-1).search,'Trần')
  state.studentMany=true; state.many=true
  await page.locator('#hoc_sinh-search').fill('')
  await studentPanel.getByRole('button',{name:'Tìm',exact:true}).click()
  await staffPanel.getByRole('button',{name:'Tìm',exact:true}).click()
  for(const panel of [studentPanel,staffPanel]) {
    await expect(panel.getByRole('button',{name:'Sau',exact:true})).toBeEnabled()
    await panel.getByRole('button',{name:'Sau',exact:true}).click()
    await expect(panel.getByText('16 kết quả · Trang 2/2')).toBeVisible()
    await expect(panel.getByRole('button',{name:'Sau',exact:true})).toBeDisabled()
  }
  await expect(student).toHaveValue('3'); await expect(staff).toHaveValue('1')
  await student.selectOption('4'); await staff.selectOption('2')
  await page.getByLabel('Ghi chú tổng quát').fill('  Dự kiến kỳ tháng 9  ')
  state.saveStatus=422
  await page.getByRole('button',{name:'Tạo hồ sơ',exact:true}).click()
  await expect(student).toHaveAttribute('aria-invalid','true')
  await expect(page.getByRole('button',{name:'Tạo hồ sơ',exact:true})).toBeEnabled()
  await expect(page.locator('.hp-edit-actions a')).toHaveAttribute('href','/admin/ho-so')
  state.saveStatus=200
  await page.getByRole('button',{name:'Tạo hồ sơ',exact:true}).click()
  await expect(page.getByRole('heading',{name:'Chi tiết hồ sơ',exact:true})).toBeVisible()
  assert.deepEqual(state.creates,[{hoc_sinh_id:4,nhan_vien_id:2,ghi_chu:'Dự kiến kỳ tháng 9'},{hoc_sinh_id:4,nhan_vien_id:2,ghi_chu:'Dự kiến kỳ tháng 9'}])
  assert.deepEqual(state.errors,[]); assert.deepEqual(state.unexpected,[])
})
