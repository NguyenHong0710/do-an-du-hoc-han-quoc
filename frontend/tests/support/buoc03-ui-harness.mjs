// Frontend-only fixture. Every API request is intercepted; no PHP, migration or database.
import assert from 'node:assert/strict'
import { fileURLToPath } from 'node:url'
import { createServer } from 'vite'
import react from '@vitejs/plugin-react'
import { chromium } from 'playwright'

export async function buoc03UiHarness({ adminPresentation = false } = {}) {
  const root = fileURLToPath(new URL('../../', import.meta.url))
  const entry = 'virtual:buoc03-ui-test.jsx'
  const server = await createServer({ root, configFile: false, cacheDir: root + 'node_modules/.vite-buoc03-ui',
    plugins: [react(), { name: 'buoc03-ui-fixture',
      resolveId(id) { if (id === entry) return '\0' + entry },
      load(id) {
        if (id !== '\0' + entry) return
        return `import React from 'react'; import { createRoot } from 'react-dom/client';
          import { MemoryRouter, Routes, Route } from 'react-router-dom'; import { AuthContext } from '/src/components/AuthContext.js';
          import NotificationsPage from '/src/pages/Notifications.jsx';
          import Notifications from '/src/components/DocumentNotifications.jsx'; import api from '/src/api/client.js'; import Panel from '/src/pages/documents/GiayToHoSoPanel.jsx';
          import 'bootstrap/dist/css/bootstrap.min.css'; import '/src/index.css'; import '/src/pages/admin/ho-so-detail.css'; import '/src/layouts/public-shell.css'; import '/src/pages/timeline/role-dossier.css';
          api.defaults.baseURL='/api'; const role=new URLSearchParams(location.search).get('role');
          const h=React.createElement;
          createRoot(document.getElementById('root')).render(h(React.StrictMode,null,h(MemoryRouter,null,
            h(AuthContext.Provider,{value:{user:{role}}},h('div',{className:role==='ADMIN'?'':'hp-workspace-shell'},h('main',{style:{maxWidth:1200,margin:'auto',padding:16},className:role==='ADMIN'?'dossier-dashboard':'role-document-page'},
              h('h1',{style:{fontSize:26,margin:'16px 0'}},'Hồ sơ thử nghiệm · '+(role==='ADMIN'?'Admin':role==='STAFF'?'Nhân viên':'Học sinh')),
              h(Notifications), h(Routes,null,h(Route,{path:'/:role/thong-bao',element:h(NotificationsPage)}),h(Route,{path:'*',element:h(Panel,{hoSoId:2,embedded:role==='ADMIN',adminPresentation:${JSON.stringify(adminPresentation)}})}))))))));`
      },
      configureServer(vite) {
        vite.middlewares.use('/__b03_ui__', async (_req, res, next) => {
          try { res.setHeader('Content-Type', 'text/html'); res.end(await vite.transformIndexHtml('/__b03_ui__', `<html lang="vi"><head><meta name="viewport" content="width=device-width, initial-scale=1"></head><body><div id="root"></div><script type="module" src="/@id/${entry}"></script></body></html>`)) }
          catch (error) { next(error) }
        })
      },
    }], server: { host: '127.0.0.1', port: 0, hmr: false } })
  let browser
  try { await server.listen(); browser = await chromium.launch({ channel: 'msedge', headless: true }) }
  catch (error) { await server.close(); throw error }
  const origin = `http://127.0.0.1:${server.httpServer.address().port}`
  return {
    async fixture(role = 'ADMIN', width = 1440, options = {}) {
      const context = await browser.newContext({ viewport: { width, height: 1000 }, timezoneId: 'Asia/Ho_Chi_Minh' })
      const page = await context.newPage(); page.setDefaultTimeout(7000)
      const errors = [], unexpected = [], requests = []
      page.on('pageerror', error => errors.push(error.message))
      const names = [['CCCD', 'CCCD'], ['HO_CHIEU', 'Hộ chiếu'], ['HOC_BA', 'Học bạ THPT'], ['BANG_TOT_NGHIEP', 'Bằng tốt nghiệp THPT'], ['KHAI_SINH', 'Giấy khai sinh'], ['TOPIK', 'Chứng chỉ TOPIK'], ['TAI_CHINH', 'Chứng minh tài chính'], ['NGHE_NGHIEP', 'Nghề nghiệp bố mẹ'], ['LUU_TRU', 'Thông tin lưu trú'], ['GIAI_TRINH', 'Đơn giải trình']]
      const status = ['COMPLETED', 'NOT_SUBMITTED', 'NEEDS_SUPPLEMENT', 'SUBMITTED', 'PROCESSING', 'NOT_REQUIRED', 'NOT_SUBMITTED', 'NOT_SUBMITTED', 'COMPLETED', 'NOT_SUBMITTED']
      const docs = names.map(([code, name], i) => ({ id: 11 + i, ho_so_du_hoc_id: 2, checklist_san_sang: true, yeu_cau_nop: i === 5 ? false : i === 7 ? null : true, loai_giay_to: { id: i + 1, ma_loai: code, ten_loai: name, mo_ta: 'Giấy tờ của hồ sơ thử nghiệm.' }, trang_thai: status[i], phien_ban_cap_nhat: 1,
        can_tai_file: role !== 'STUDENT', trang_thai_ban_giay: 'CHUA_XAC_NHAN', can_ra_soat_file_cu: false, noi_dung_yeu_cau_bo_sung: i === 2 ? 'Vui lòng tải lại trang cuối rõ nét, đủ chữ ký.' : null,
        ly_do_khong_yeu_cau: i === 5 ? 'Chương trình không yêu cầu.' : null,
        phien_ban_hien_tai: ['NOT_SUBMITTED', 'NOT_REQUIRED'].includes(status[i]) ? null : { id: 100 + i, so_phien_ban: 1, ten_file_goc: 'ho-so-thu-nghiem.pdf', mime_type: 'application/pdf', kich_thuoc: 100, trang_thai_duyet: status[i] === 'COMPLETED' ? 'CHAP_NHAN' : 'CHO_DUYET' },
      }))
      const workflows = docs.map((doc, i) => ({ id: doc.id, ten_loai: doc.loai_giay_to.ten_loai, phien_ban_cap_nhat: 1, da_cau_hinh: [0, 2, 3].includes(i),
        can_dich_thuat: [0, 2, 3].includes(i) ? true : null, can_cong_chung: [0, 2, 3].includes(i) ? true : null,
        thuoc_bo_tem: [0, 2].includes(i) ? true : null, dich_thuat: [0, 2, 3].includes(i) ? 'PROCESSING' : null, cong_chung: [0, 2, 3].includes(i) ? 'NOT_STARTED' : null,
        ban_giay: [0, 2, 3].includes(i) ? [{ id: i * 2 + 1, loai_ban: 'BAN_SAO_CONG_CHUNG', so_can_nop: 3, so_da_nhan: 2, ap_dung: true }, { id: i * 2 + 2, loai_ban: 'Bản dịch thuật', so_can_nop: 3, so_da_nhan: null, ap_dung: true }] : [],
        trang_thai_nhan: i === 5 ? 'KHONG_AP_DUNG' : 'CHUA_XAC_DINH', thieu: ['Chưa xác định đầy đủ số bản hoặc yêu cầu xử lý.'],
      }))
      workflows.forEach((wf,i) => {
        Object.assign(wf, { so_ban_can_nop:3, so_ban_da_nhan:i===0?2:0, huong_dan_nop:'Nộp bản sao công chứng', ban_giay_hop_le:false, du_ban:false, ban_cu:[], can_ra_soat_ban_cu:false, canh_bao_tem_cu:i===0, nhom_tem:[2,3].includes(i)?'THPT':null, da_yeu_cau_nop:i!==1, da_yeu_cau_ban_giay:i===0, trang_thai_tiep_nhan:i===1?'TRONG_DANH_SACH':'DANG_TIEP_NHAN' });
        wf.thuoc_bo_tem=[2,3].includes(i); docs[i].tiep_nhan=wf;
      })
      const codes = ['CHUAN_BI_GIAY_TO', 'DICH_THUAT_HO_SO', 'XIN_TEM_VANG', 'XIN_TEM_TIM', 'HOAN_THIEN_HO_SO']
      const state = { failWrite: null, failRead: null, ready: true, closed: false, denied: false, completed: false, notices: [{ id: 1, tieu_de: 'Giấy tờ cần bổ sung', noi_dung: 'Học bạ: trang cuối bị mờ', da_doc: false, created_at: '2026-10-21T03:00:00Z', url: '/'+(role === 'ADMIN' ? 'admin' : role === 'STAFF' ? 'staff' : 'hoc-sinh')+'/ho-so/2'+(role === 'ADMIN' ? '' : '/giay-to')+'?giayTo=13#giay-to-ho-so' }], ...options }
      const stages = codes.map((code, i) => ({ id: 31 + i, ma_giai_doan: code, ten_giai_doan: code, trang_thai_hieu_luc: i < 2 ? null : 'NOT_STARTED', phien_ban: 1, quy_trinh_buoc03: true, can_cap_nhat: i >= 2 && role !== 'STUDENT', ngay_bat_dau: null, ngay_hoan_thanh: null }))
      function project() {
        workflows.forEach((wf,i) => {
          const doc=docs[i], selected=doc.yeu_cau_nop===true;
          wf.scan_da_duyet=doc.trang_thai==='COMPLETED';
          doc.can_tai_file=role!=='STUDENT'&&selected&&!state.closed;
          const paperDone=wf.du_ban&&wf.ban_giay_hop_le;
          wf.hoan_thanh=selected&&wf.scan_da_duyet&&paperDone&&(!wf.can_dich_thuat||wf.dich_thuat==='COMPLETED')&&(!wf.can_cong_chung||wf.cong_chung==='COMPLETED')&&!wf.nhom_tem;
          wf.hanh_dong_chinh=!selected||wf.hoan_thanh?null:wf.scan_da_duyet?(paperDone?'XU_LY':wf.da_yeu_cau_ban_giay?'NHAN_BAN':'YEU_CAU_BAN_GIAY'):['SUBMITTED','PROCESSING'].includes(doc.trang_thai)?'DUYET':wf.da_yeu_cau_nop?'CHO_FILE':'YEU_CAU_FILE';
        });
      }
      const workflow = () => ({ checklist_san_sang: true, san_sang: state.ready, hoan_thanh: state.completed, can_cap_nhat: role !== 'STUDENT' && !state.closed,
        thieu: ['File scan và bản giấy cần được kiểm tra.'], items: workflows.filter(wf => role !== 'STUDENT' || docs.find(d => d.id === wf.id).yeu_cau_nop === true), buoc: Object.fromEntries(stages.map(node => [node.ma_giai_doan, { id: node.id, trang_thai: node.trang_thai_hieu_luc, thieu: state.completed ? [] : ['Chưa hoàn tất điều kiện của công đoạn.'] }])) })
      const file = () => ({ id: 2, ma_ho_so: 'HP-TEST-002', ho_ten: 'Học sinh thử nghiệm', trang_thai: state.closed ? 'DA_DONG' : 'DANG_XU_LY' })
      const versions = new Map(docs.map(doc=>[doc.id,doc.phien_ban_hien_tai?[structuredClone(doc.phien_ban_hien_tai)]:[]]))
      const history = new Map(docs.map(doc => [doc.id, []]))
      await context.route('**/*', async route => {
        const request = route.request(), url = new URL(request.url()), path = url.pathname
        if (url.origin !== origin) { unexpected.push(url.origin); return route.abort() }
        if (!path.startsWith('/api/')) return route.continue()
        const record = { method: request.method(), path, search: url.search }; requests.push(record)
        const send = (data, status = 200) => { record.status = status; return route.fulfill({ status, json: data }) }
        if (path === '/api/thong-bao') return send({data:{san_sang:true, chua_doc:state.notices.filter(n=>!n.da_doc).length, items:state.notices.filter(n=>!url.searchParams.get('chua_doc')||url.searchParams.get('chua_doc')==='0'||!n.da_doc), pagination:{current_page:1,last_page:1}}})
        if (path === '/api/thong-bao/1/da-doc') { state.notices[0].da_doc = true; return send({success:true}) }
        if (state.denied) return send({ message: 'Không tìm thấy hồ sơ trong phạm vi được xem.' }, 404)
        if (request.method() === 'GET' && state.failRead && path.endsWith(state.failRead)) return send({ message: 'Không tải được dữ liệu thử nghiệm.' }, 503)
        if (request.method() === 'GET') {
          project();
          if (path === '/api/ho-so-du-hoc/2/giay-to-bo-sung') return send({data:{san_sang:true,can_tao:false,ho_so:file(),truong_da_nop:[],items:[],pagination:{current_page:1,last_page:1,total:0}}})
          if (path.endsWith('/quy-trinh-buoc-03')) return send({ data: workflow() })
          if (path.endsWith('/tien-do')) return send({ data: { items: [{ ma_giai_doan: 'CHUAN_BI_XU_LY_GIAY_TO', buoc_con: stages.map(node => ({ ...node, can_cap_nhat: node.can_cap_nhat && !state.closed })) }] } })
          if (path.endsWith('/giay-to')) {
            // Deliberately two pages to catch filtering of only the first page.
            const p = Number(url.searchParams.get('page') || 1)
            return send({ data: { ho_so: file(), items: docs.filter(d => role !== 'STUDENT' || d.yeu_cau_nop === true).slice((p - 1) * 5, p * 5), pagination: { current_page: p, last_page: 2, per_page: 5, total: docs.length } } })
          }
          const match = path.match(/\/giay-to\/(\d+)(?:\/(phien-ban|lich-su))?$/)
          if (match) {
            const doc = docs.find(row => row.id === Number(match[1])); if (!doc) return send({ message: 'Not found' }, 404)
            const pagination = { current_page: 1, last_page: 1, per_page: 15, total: 0 }
            if (match[2] === 'phien-ban') return send({ data: { items: versions.get(doc.id), pagination } })
            if (match[2] === 'lich-su') return send({ data: { items: history.get(doc.id), pagination } })
            return send({ data: { ...doc, ...(role !== 'STUDENT' ? { ghi_chu: 'Ghi chú nội bộ thử nghiệm.' } : {}) } })
          }
        } else {
          if (state.failWrite === 'network') { record.status = 'network'; return route.abort('failed') }
          if (state.failWrite) return send({ message: state.failWrite === 422 ? 'Số bản chưa hợp lệ, hãy kiểm tra lại.' : 'Không xác nhận được kết quả lưu. Hãy tải lại.' }, state.failWrite)
          if (state.closed || role === 'STUDENT' && request.method() !== 'POST') return send({ message: 'Không có quyền cập nhật.' }, 403)
          if(path.endsWith('/tai-scan-theo-lo') || /\/giay-to\/\d+\/phien-ban$/.test(path)) {
            record.multipart=request.postDataBuffer().toString()
            const form=await new Response(request.postDataBuffer(),{headers:{'Content-Type':request.headers()['content-type']}}).formData()
            const items=[]
            if(path.endsWith('/tai-scan-theo-lo')) {
              for(let i=0;form.has('items['+i+'][id]');i++)items.push({id:Number(form.get('items['+i+'][id]')),revision:Number(form.get('items['+i+'][phien_ban_cap_nhat]')),files:form.getAll('items['+i+'][files][]')})
            } else items.push({id:Number(path.split('/').at(-2)),revision:Number(form.get('phien_ban_cap_nhat')),files:form.getAll('files[]').length?form.getAll('files[]'):form.getAll('file')})
            for(const item of items) {
              const doc=docs.find(d=>d.id===item.id)
              if(!doc||doc.phien_ban_cap_nhat!==item.revision)return send({message:'Giấy tờ đã thay đổi.'},409)
              if(!item.files.length||item.files.some(f=>!f.size||! /\.(pdf|png|jpe?g)$/i.test(f.name)))return send({message:'Chọn JPG/JPEG, PNG hoặc PDF.'},422)
            }
            for(const item of items) {
              const doc=docs.find(d=>d.id===item.id),wf=workflows.find(w=>w.id===item.id),old=versions.get(item.id)
              const version={id:1000+item.id+old.length,so_phien_ban:old.length+1,ten_file_goc:item.files[0].name,mime_type:item.files[0].type,trang_thai_duyet:'CHO_DUYET',files:item.files.map((f,i)=>({index:i,id:i+1,ten_file_goc:f.name,mime_type:f.type,kich_thuoc:f.size}))}
              old.unshift(version);doc.phien_ban_hien_tai=version;doc.trang_thai='SUBMITTED';doc.phien_ban_cap_nhat++;wf.phien_ban_cap_nhat=doc.phien_ban_cap_nhat
            }
            return send({message:'Đã tải file thử nghiệm.',data:docs.find(d=>d.id===items[0].id)},201)
          }
          if(path.endsWith('/nhan-ban-theo-lo')||path.endsWith('/duyet-theo-lo')) {
            record.payload=request.postDataJSON()
            if(role==='STUDENT')return send({message:'Forbidden'},403)
            for(const item of record.payload.items) {
              const doc=docs.find(d=>d.id===item.id)
              if(!doc||doc.phien_ban_cap_nhat!==item.phien_ban_cap_nhat)return send({message:'Giấy tờ đã thay đổi.'},409)
              if(path.endsWith('/duyet-theo-lo')&&doc.phien_ban_hien_tai?.id!==item.phien_ban_giay_to_id)return send({message:'Phiên bản đã thay đổi.'},409)
            }
            for(const item of record.payload.items) {
              const doc=docs.find(d=>d.id===item.id),wf=workflows.find(w=>w.id===item.id)
              if(path.endsWith('/nhan-ban-theo-lo')) {
                wf.ban_giay=item.ban_giay;wf.so_ban_da_nhan=item.ban_giay.reduce((n,c)=>n+c.so_da_nhan,0)
                wf.ban_giay_hop_le=item.ban_giay_hop_le;wf.du_ban=wf.so_ban_da_nhan>=wf.so_ban_can_nop&&item.ban_giay.every(c=>c.so_can_nop==null||c.so_da_nhan>=c.so_can_nop)
              } else {
                doc.trang_thai=item.thao_tac==='DUYET'?'COMPLETED':'NEEDS_SUPPLEMENT'
                doc.phien_ban_hien_tai.trang_thai_duyet=item.thao_tac==='DUYET'?'CHAP_NHAN':'TU_CHOI'
                if(item.thao_tac==='DUYET'){wf.da_yeu_cau_ban_giay=true;if(item.so_ban_can_nop!=null){wf.so_ban_can_nop=item.so_ban_can_nop;wf.huong_dan_nop=item.huong_dan_nop}}
                else doc.noi_dung_yeu_cau_bo_sung=item.noi_dung
              }
              doc.phien_ban_cap_nhat++;wf.phien_ban_cap_nhat=doc.phien_ban_cap_nhat
            }
            return send({message:'Đã lưu xử lý thử nghiệm.'})
          }
          if (path.endsWith('/checklist')) {
            record.payload = request.postDataJSON()
            if (role === 'STUDENT') return send({message:'Forbidden'},403)
            for (const row of record.payload.items) { const doc = docs.find(d=>d.id===row.id); if (!doc || doc.phien_ban_cap_nhat !== row.phien_ban_cap_nhat) return send({message:'Stale'},409) }
            for (const row of record.payload.items) { const doc = docs.find(d=>d.id===row.id); if (doc.yeu_cau_nop !== row.yeu_cau_nop) { doc.yeu_cau_nop = row.yeu_cau_nop; doc.phien_ban_cap_nhat++; workflows.find(w=>w.id===doc.id).phien_ban_cap_nhat = doc.phien_ban_cap_nhat } }
            return send({message:'Đã lưu danh sách giấy tờ.'})
          }
          if(path.endsWith('/dich-thuat-cong-chung')) {
            record.payload=request.postDataJSON();
            for(const item of record.payload.items){const wf=workflows.find(w=>w.id===item.id),doc=docs.find(d=>d.id===item.id);wf.dich_thuat=record.payload.trang_thai;wf.cong_chung=record.payload.trang_thai;doc.phien_ban_cap_nhat++;wf.phien_ban_cap_nhat=doc.phien_ban_cap_nhat;}
            return send({message:'Đã cập nhật dịch thuật công chứng.'});
          }
          if(path.endsWith('/yeu-cau-ban-giay')) {
            record.payload=request.postDataJSON();const id=Number(path.split('/').at(-2)),doc=docs.find(d=>d.id===id);
            if(role==='STUDENT')return send({message:'Forbidden'},403);
            if(doc.trang_thai!=='COMPLETED')return send({message:'Duyệt scan trước'},422);
            Object.assign(doc.tiep_nhan,{da_yeu_cau_ban_giay:true,so_ban_can_nop:record.payload.so_ban_can_nop,huong_dan_nop:record.payload.huong_dan_nop});
            doc.phien_ban_cap_nhat++;doc.tiep_nhan.phien_ban_cap_nhat=doc.phien_ban_cap_nhat;
            return send({message:'Đã gửi yêu cầu bản giấy.'});
          }
          if(path.endsWith('/yeu-cau-nop')) {
            record.payload=request.postDataJSON();const id=Number(path.split('/').at(-2)), doc=docs.find(d=>d.id===id);
            doc.tiep_nhan.da_yeu_cau_nop=true;doc.tiep_nhan.trang_thai_tiep_nhan='DA_YEU_CAU_NOP';doc.phien_ban_cap_nhat++;doc.tiep_nhan.phien_ban_cap_nhat=doc.phien_ban_cap_nhat;
            return send({message:'Đã gửi yêu cầu nộp.'});
          }
          const stageMatch = path.match(/\/tien-do\/(\d+)$/)
          if (stageMatch) {
            const payload = request.postDataJSON(); record.payload = payload
            const node = stages.find(row => row.id === Number(stageMatch[1]))
            if (payload.phien_ban !== node.phien_ban) return send({ message: 'Tiến độ đã thay đổi.' }, 409)
            if (node.ma_giai_doan === 'XIN_TEM_TIM' && stages[2].trang_thai_hieu_luc !== 'COMPLETED') return send({ message: 'Phải hoàn thành tem vàng hợp lệ trước.' }, 422)
            node.trang_thai_hieu_luc = payload.trang_thai; node.ngay_bat_dau = payload.ngay_bat_dau; node.ngay_hoan_thanh = payload.ngay_hoan_thanh; node.phien_ban++
            if (node.ma_giai_doan === 'HOAN_THIEN_HO_SO') state.completed = payload.trang_thai === 'COMPLETED'
            return send({ message: 'Đã lưu tiến độ thử nghiệm.' })
          }
          const match = path.match(/\/giay-to\/(\d+)\/(buoc-03|thao-tac|phien-ban)$/)
          if (match) {
            const doc = docs.find(row => row.id === Number(match[1])), wf = workflows.find(row => row.id === doc.id)
            if (match[2] === 'phien-ban') {
              record.multipart = request.postDataBuffer().toString()
              assert.match(record.multipart, /name="phien_ban_cap_nhat"/)
              doc.trang_thai = 'SUBMITTED'; doc.phien_ban_cap_nhat++; wf.phien_ban_cap_nhat = doc.phien_ban_cap_nhat
              return send({ message: 'Đã tải file thử nghiệm.' }, 201)
            }
            const payload = request.postDataJSON(); record.payload = payload
            if (payload.phien_ban_cap_nhat !== doc.phien_ban_cap_nhat) return send({ message: 'Giấy tờ đã thay đổi.' }, 409)
            if (match[2] === 'buoc-03') {
              if (payload.thao_tac === 'NHAN_BAN') Object.assign(wf, { so_ban_da_nhan:payload.so_ban_da_nhan, ban_giay_hop_le:payload.ban_giay_hop_le, du_ban:payload.so_ban_da_nhan>=wf.so_ban_can_nop })
              if (payload.thao_tac === 'CAU_HINH') {
                Object.assign(wf, { can_dich_thuat: payload.can_dich_thuat, can_cong_chung: payload.can_cong_chung, thuoc_bo_tem: payload.thuoc_bo_tem, da_cau_hinh: true })
                wf.ban_giay = payload.ban_giay.map((row, i) => ({ id: i + 1, so_da_nhan: wf.ban_giay.find(copy => copy.loai_ban === row.loai_ban)?.so_da_nhan ?? null, ...row }))
              }
              if (payload.thao_tac === 'DICH_CONG_CHUNG') { wf.dich_thuat = payload.trang_thai; wf.cong_chung = payload.trang_thai }
              if (payload.thao_tac === 'DICH_THUAT') wf.dich_thuat = payload.trang_thai
              if (payload.thao_tac === 'CONG_CHUNG') wf.cong_chung = payload.trang_thai
            } else {
              if (payload.thao_tac === 'DUYET') { doc.trang_thai = 'COMPLETED'; doc.phien_ban_hien_tai.trang_thai_duyet = 'CHAP_NHAN' }
              if (payload.thao_tac === 'YEU_CAU_BO_SUNG') { doc.trang_thai = 'NEEDS_SUPPLEMENT'; doc.noi_dung_yeu_cau_bo_sung = payload.noi_dung }
            }
            doc.phien_ban_cap_nhat++; wf.phien_ban_cap_nhat = doc.phien_ban_cap_nhat
            history.get(doc.id).unshift({ id: doc.phien_ban_cap_nhat, su_kien: payload.thao_tac, noi_dung_cong_khai: payload.noi_dung, trang_thai_truoc: doc.trang_thai, trang_thai_sau: doc.trang_thai, created_at: '2026-10-21T03:00:00Z', ...(role !== 'STUDENT' ? { nguoi_thuc_hien_id: 1, ghi_chu_noi_bo: payload.ghi_chu_noi_bo } : {}) })
            return send({ message: 'Đã lưu xử lý thử nghiệm.' })
          }
        }
        unexpected.push(request.method() + ' ' + path); return route.abort()
      })
      await page.goto(`${origin}/__b03_ui__?role=${role}`)
      if (!state.denied && !state.failRead) await page.locator('.b03-result-count').waitFor()
      return { page, state, docs, workflows, stages, requests, errors, unexpected, history, close: () => context.close() }
    },
    async close() { await browser.close(); await server.close() },
  }
}
