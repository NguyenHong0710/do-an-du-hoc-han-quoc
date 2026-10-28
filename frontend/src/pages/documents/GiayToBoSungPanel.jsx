import { useEffect, useRef, useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import api from '../../api/client.js'
import { watchHoSoSources } from '../../api/hoSoEvents.js'
import { useAuth } from '../../components/AuthContext.js'
import SchoolDialog from '../registrations/SchoolDialog.jsx'
import { RegistrationPagination } from '../registrations/DangKyTruongPanel.jsx'
import { dangKyApi, loiDangKy, thoiDiem } from '../registrations/dangKyTruong.js'
import { RequirementDetail } from './GiayToTruongPanel.jsx'

const iso = value => new Date(value).toISOString().slice(0, 19) + '+00:00'

export default function GiayToBoSungPanel({ hoSoId, dangKyId, readOnly = false }) {
  const { user } = useAuth()
  const location=useLocation(), linked=new URLSearchParams(location.search).get('yeuCau')
  const [loading,setLoading]=useState(true), [detailRevision,setDetailRevision]=useState(0), [notice,setNotice]=useState('')
  const [saving,setSaving]=useState(false)
  const opened=useRef('')
  const [data, setData] = useState(null), [error, setError] = useState(''), [open, setOpen] = useState(null)
  const [query, setQuery] = useState({ page: 1, revision: 0 })
  const url = `/ho-so-du-hoc/${hoSoId}/giay-to-bo-sung`
  useEffect(() => watchHoSoSources(hoSoId, () => {setLoading(true);setQuery(old => ({ ...old, revision: old.revision + 1 }))}), [hoSoId])
  useEffect(() => {
    const controller = new AbortController()
    api.get(url, { params: { page: query.page, ...(dangKyId ? { dang_ky_id: dangKyId, bo_sung: 1 } : {}) }, signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) { setData(data.data); setError('') } })
      .catch(f => { if (!controller.signal.aborted) setError(loiDangKy(f)) })
      .finally(()=>{if(!controller.signal.aborted)setLoading(false)})
    return () => controller.abort()
  }, [url, query, dangKyId])
  useEffect(()=>{
    if(readOnly || !linked || opened.current===location.key+linked)return
    const controller=new AbortController()
    api.get(url,{params:{yeu_cau_id:linked},signal:controller.signal}).then(({data})=>{
      if(controller.signal.aborted)return
      const doc=data.data.items[0];if(doc){setOpen({type:'detail',doc});opened.current=location.key+linked}
    }).catch(()=>{if(!controller.signal.aborted)setError('Không tìm thấy yêu cầu trong phạm vi được xem. Hãy tải lại danh sách.')})
    return()=>controller.abort()
  },[url,linked,location.key,readOnly])
  function reload() { setOpen(null); setLoading(true); setError(''); setQuery(old => ({ ...old, revision: old.revision + 1 })) }
  function saved(message='Đã cập nhật yêu cầu bổ sung.') {setNotice(message);reload()}
  if (error) return <p role="alert">Chưa tải được giấy tờ bổ sung. {error} <button type="button" className="btn btn-link" onClick={reload}>Thử lại</button></p>
  if (!data?.items) return <p role="status">Đang tải yêu cầu bổ sung…</p>
  const canCreate=!readOnly && data.can_tao && data.truong_da_nop.length>0
  if(!data.items.length && !canCreate && !open) return !readOnly && location.hash==='#bo-sung'?<p role="status" id="bo-sung">Hiện không có yêu cầu bổ sung.</p>:null
  return <section id={!readOnly?'bo-sung':undefined} className={`dk-subpanel mt-3 ${user.role!=='ADMIN'?'hp-supplements':''}`} aria-busy={loading} aria-label={readOnly ? 'Giấy tờ bổ sung' : 'Yêu cầu bổ sung giấy tờ'}>
    {notice && <p role="status" className="alert alert-success">{notice}</p>}
    <div className="dk-actions dk-heading"><h3 className="h5">{readOnly ? 'Giấy tờ bổ sung' : 'Yêu cầu bổ sung giấy tờ'}</h3>
      {canCreate && <button className="btn btn-outline-primary btn-sm" type="button" onClick={() => setOpen({ type: 'create' })}>Tạo yêu cầu bổ sung</button>}</div>
    {!data.items.length && <p className="text-muted">Chưa có yêu cầu bổ sung. Chỉ tạo khi trường đã nộp yêu cầu thêm giấy tờ.</p>}
    {data.items.length > 0 && <ul className="list-unstyled mb-0">{data.items.map(doc => <li key={doc.id} className="border-top py-2">
      {!readOnly && <strong className="d-block">{doc.ten_truong}</strong>}<span>{doc.ten_yeu_cau} · <strong>{doc.tinh_trang_bo_sung}</strong></span>
      {doc.ngay_yeu_cau_bo_sung && <small className="d-block">Ngày yêu cầu: {thoiDiem(doc.ngay_yeu_cau_bo_sung)}{doc.han_bo_sung && ` · Hạn bổ sung: ${thoiDiem(doc.han_bo_sung)}`}</small>}
      {!readOnly && <><p className="dk-text mb-1">{doc.noi_dung_yeu_cau_bo_sung || doc.mo_ta}</p><small className="d-block">{doc.nguon_tai_lieu==='CHUNG'?'Sử dụng giấy tờ chung trong hồ sơ':'Tài liệu riêng theo trường'}</small>
        {!doc.gui_bo_sung_luc && doc.trang_thai!=='NOT_REQUIRED' && doc.han_bo_sung && new Date(doc.han_bo_sung)<new Date() && <strong className="text-danger d-block">Đã quá hạn bổ sung · Liên hệ HP để được hướng dẫn</strong>}</>}
      {doc.gui_bo_sung_luc && <small className="d-block">Ngày gửi: {thoiDiem(doc.gui_bo_sung_luc)} · {doc.nguoi_xac_nhan_gui}</small>}
      {!readOnly && <button type="button" className="btn btn-link px-0" onClick={() => setOpen({ type: 'detail', doc })}>{user.role==='STUDENT' && doc.nguon_tai_lieu==='RIENG' && !doc.gui_bo_sung_luc && ['NOT_SUBMITTED','NEEDS_SUPPLEMENT'].includes(doc.trang_thai)?'Nộp tài liệu · Xem yêu cầu':'Xem yêu cầu'}</button>}
    </li>)}</ul>}
    {loading && <p role="status">Đang cập nhật yêu cầu bổ sung…</p>}
    <RegistrationPagination pagination={data.pagination} disabled={loading} onPage={page => {setLoading(true);setQuery(old => ({ ...old, page }))}}/>
    {open && !readOnly && <SchoolDialog busy={saving} title={open.doc ? `${open.doc.ten_truong} · ${open.doc.ten_yeu_cau}` : 'Tạo yêu cầu bổ sung giấy tờ'} onClose={() => setOpen(null)}>
      {open.type === 'create' ? <CreateSupplement url={url} hoSoId={hoSoId} schools={data.truong_da_nop} onBusyChange={setSaving} onSaved={()=>saved()}/> : <>
        {user.role==='STUDENT' && open.doc.nguon_tai_lieu==='CHUNG' && <p>Yêu cầu này sử dụng lại giấy tờ chung. <Link to={`${location.pathname}?loaiGiayTo=${open.doc.loai_giay_to_id}#giay-to-ho-so`} onClick={()=>setOpen(null)}>Mở giấy tờ chung để xem và bổ sung</Link>; HP sẽ chọn phiên bản phù hợp cho trường.</p>}
        <RequirementDetail key={`${open.doc.id}-${detailRevision}`} onBusyChange={setSaving} expectedRevision={data.items.find(doc=>doc.id===open.doc.id)?.phien_ban_cap_nhat} base={`${dangKyApi(hoSoId)}/${open.doc.dang_ky_truong_id}/giay-to/${open.doc.id}`}
          listBase={`${dangKyApi(hoSoId)}/${open.doc.dang_ky_truong_id}/giay-to`} editable={data.ho_so.trang_thai === 'DANG_XU_LY'} manager={user.role !== 'STUDENT'} onSaved={() => {setDetailRevision(v=>v+1);setQuery(old => ({ ...old, revision: old.revision + 1 }))}} onClose={() => setOpen(null)} supplement/>
        {data.can_tao && <SendSupplement key={`send-${open.doc.id}-${detailRevision}`} url={url} doc={data.items.find(doc => doc.id === open.doc.id) || open.doc} onBusyChange={setSaving} onSaved={()=>saved()}/>}
      </>}
    </SchoolDialog>}
  </section>
}

function CreateSupplement({ url, hoSoId, schools, onSaved, onBusyChange }) {
  const [school, setSchool] = useState(''), [name, setName] = useState(''), [reason, setReason] = useState('')
  const [date, setDate] = useState(''), [deadline, setDeadline] = useState(''), [source, setSource] = useState('RIENG'), [type, setType] = useState('')
  const [types, setTypes] = useState([]), [error, setError] = useState(''), [busy, setBusy] = useState(false), [blocked, setBlocked] = useState(false)
  const code = useRef('BS-' + crypto.randomUUID().toUpperCase()), pending = useRef(false)
  useEffect(() => {
    if (!school || source !== 'CHUNG') return
    const controller = new AbortController()
    api.get(`${dangKyApi(hoSoId)}/${school}/giay-to/loai-giay-to`, { signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) setTypes(data.data) }).catch(f => { if (!controller.signal.aborted) setError(loiDangKy(f)) })
    return () => controller.abort()
  }, [school, source, hoSoId])
  async function save(event) {
    event.preventDefault()
    if (pending.current || blocked) return
    pending.current = true; setBusy(true); onBusyChange?.(true); setError('')
    try {
      await api.post(url, { dang_ky_truong_id: Number(school), ma_yeu_cau: code.current, ten_yeu_cau: name.trim(), mo_ta: reason.trim(),
        ngay_yeu_cau_bo_sung: iso(date), han_bo_sung: deadline ? iso(deadline) : null, nguon_tai_lieu: source,
        ...(source === 'CHUNG' ? { loai_giay_to_id: Number(type) } : {}), yeu_cau_ban_giay: false })
      onSaved()
    } catch (f) { setError(loiDangKy(f)); setBlocked(f.response?.status !== 422) }
    finally { pending.current = false; setBusy(false); onBusyChange?.(false) }
  }
  return <form onSubmit={save}>{error && <p role="alert">{error}</p>}{blocked && <p>Đóng và tải lại yêu cầu để kiểm tra kết quả trước khi thử lại.</p>}<fieldset disabled={busy || blocked}>
    <label className="form-label d-block">Trường yêu cầu *<select className="form-select" required value={school} onChange={e => { setSchool(e.target.value); setType(''); setTypes([]) }}><option value="">Chọn đăng ký đã nộp</option>{schools.map(row => <option key={row.id} value={row.id}>{row.ten_truong} · {row.chuong_trinh}</option>)}</select></label>
    <label className="form-label d-block">Giấy tờ cần bổ sung *<input className="form-control" required maxLength={255} value={name} onChange={e => setName(e.target.value)}/></label>
    <label className="form-label d-block">Nội dung trường yêu cầu *<textarea className="form-control" required maxLength={4000} rows={3} value={reason} onChange={e => setReason(e.target.value)}/></label>
    <label className="form-label d-block">Ngày yêu cầu * (múi giờ thiết bị)<input className="form-control" required type="datetime-local" value={date} onChange={e => setDate(e.target.value)}/></label>
    <label className="form-label d-block">Hạn bổ sung (nếu có)<input className="form-control" type="datetime-local" value={deadline} onChange={e => setDeadline(e.target.value)}/></label>
    <label className="form-label d-block">Nguồn giấy tờ<select className="form-select" value={source} onChange={e => setSource(e.target.value)}><option value="RIENG">Học viên nộp file cho yêu cầu này</option><option value="CHUNG">Sử dụng lại giấy tờ trong hồ sơ</option></select></label>
    {source === 'CHUNG' && <label className="form-label d-block">Loại giấy tờ *<select className="form-select" required value={type} onChange={e => setType(e.target.value)}><option value="">Chọn giấy tờ đã có</option>{types.map(row => <option key={row.id} value={row.id}>{row.ten_loai}</option>)}</select></label>}
    <button className="btn btn-primary">{busy ? 'Đang lưu…' : 'Lưu yêu cầu bổ sung'}</button>
  </fieldset></form>
}

function SendSupplement({ url, doc, onSaved, onBusyChange }) {
  const [date, setDate] = useState(''), [confirmed, setConfirmed] = useState(false), [busy, setBusy] = useState(false), [error, setError] = useState(''), [locked, setLocked] = useState(false)
  const pending = useRef(false), payload = useRef(null)
  if (!doc.ngay_yeu_cau_bo_sung || doc.gui_bo_sung_luc || doc.trang_thai !== 'COMPLETED') return null
  async function send(event) {
    event.preventDefault()
    if (pending.current || !confirmed) return
    pending.current = true; setBusy(true); onBusyChange?.(true); setError('')
    payload.current ??= { phien_ban_cap_nhat: doc.phien_ban_cap_nhat, ma_chong_trung: crypto.randomUUID(), gui_luc: iso(date), xac_nhan_da_gui: true }
    setLocked(true)
    try { await api.post(`${url}/${doc.id}/xac-nhan-gui`, payload.current); onSaved() }
    catch (f) { setError(loiDangKy(f)); if (f.response?.status === 422) { payload.current = null; setLocked(false) } }
    finally { pending.current = false; setBusy(false); onBusyChange?.(false) }
  }
  return <form className="dk-subpanel mt-3" onSubmit={send}><h4 className="h5">Xác nhận đã gửi bổ sung</h4><p>Duyệt giấy tờ chỉ xác nhận đã chuẩn bị xong. Chỉ xác nhận gửi sau khi HP thực sự gửi cho trường.</p>
    {error && <p role="alert">{error}</p>}<fieldset disabled={busy}>
      <label className="form-label d-block">Ngày gửi thực tế * (múi giờ thiết bị)<input className="form-control" required disabled={locked} type="datetime-local" value={date} onChange={e => setDate(e.target.value)}/></label>
      <label className="d-block mb-3"><input type="checkbox" required checked={confirmed} onChange={e => setConfirmed(e.target.checked)}/> Tôi xác nhận HP đã gửi giấy tờ này cho trường.</label>
      <button className="btn btn-primary" disabled={!confirmed}>{busy ? 'Đang ghi nhận…' : 'Xác nhận đã gửi bổ sung'}</button>
    </fieldset></form>
}
