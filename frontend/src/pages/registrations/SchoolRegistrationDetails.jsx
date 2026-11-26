import { useEffect, useRef, useState } from 'react'
import api from '../../api/client.js'
import { useAuth } from '../../components/AuthContext.js'
import SchoolDialog from './SchoolDialog.jsx'
import { dangKyApi, loiDangKy, thoiDiem } from './dangKyTruong.js'
import { intake, schoolName, submissionStatus } from './programPresentation.js'
import KetQuaDangKyForm from './KetQuaDangKyForm.jsx'
import LuaChonTruong, { ChonTruongForm } from './LuaChonTruong.jsx'
import { RegistrationHistory } from './DangKyTruongPanel.jsx'
import GiayToBoSungPanel from '../documents/GiayToBoSungPanel.jsx'

export default function SchoolRegistrationDetails({ hoSoId, selected, editable, selection, onOfficialSaved, onClose, onSaved }) {
  const { user } = useAuth()
  const [item,setItem] = useState(null), [error,setError] = useState(''), [view,setView] = useState(selected.mode === 'edit' ? 'edit' : 'overview')
  const [history,setHistory] = useState(false), [stopping,setStopping] = useState(false), [choosing,setChoosing] = useState(false)
  const url = `${dangKyApi(hoSoId)}/${selected.id}`
  useEffect(() => {
    const controller = new AbortController()
    api.get(url,{signal:controller.signal}).then(({data})=>{if(!controller.signal.aborted)setItem(data.data)})
      .catch(failure=>{if(!controller.signal.aborted)setError(loiDangKy(failure))})
    return ()=>controller.abort()
  }, [url])
  const canEdit = editable && item && !item.ket_thuc_theo_duoi_luc && ['CHUAN_BI','DA_NOP','CHO_PHONG_VAN'].includes(item.trang_thai)
  const canChoose = !selection.quy_trinh_truong && editable && user.role === 'ADMIN' && item?.trang_thai === 'DAU' && item.ngay_nop && item.ngay_ket_qua && new Date(item.ngay_ket_qua) >= new Date(item.ngay_nop) && new Date(item.ngay_ket_qua) <= new Date() && selection.dang_ky_chinh_thuc_id !== item.id
  return <SchoolDialog title={item ? `${schoolName(item.chuong_trinh.truong.ten_truong)} · ${intake(item.chuong_trinh)}` : 'Chi tiết trường'} onClose={onClose}>
    {error ? <p role="alert" className="alert alert-danger">{error}</p> : !item ? <p role="status">Đang tải chi tiết…</p> : <>
      <div className="school-detail-tabs" aria-label="Nội dung chi tiết">
        {[['overview','Thông tin hồ sơ'],...(canEdit ? [['edit',item.trang_thai==='CHUAN_BI'?'Ghi nhận nộp hồ sơ':'Cập nhật tình trạng']] : [])].map(([key,label])=><button key={key} type="button" className={`btn btn-sm ${view===key?'btn-primary':'btn-outline-primary'}`} aria-pressed={view===key} onClick={()=>setView(key)}>{label}</button>)}
      </div>
      {view==='overview' && <>
        <dl className="school-detail-facts"><div><dt>Tình trạng</dt><dd>{submissionStatus(item)}</dd></div><div><dt>Ngày đã nộp</dt><dd>{thoiDiem(item.ngay_nop)}</dd></div>
          {item.ngay_phong_van && <div><dt>Phỏng vấn</dt><dd>{thoiDiem(item.ngay_phong_van)}</dd></div>}{item.ngay_ket_qua && <div><dt>Ngày kết quả</dt><dd>{thoiDiem(item.ngay_ket_qua)}</dd></div>}
          {item.ket_thuc_theo_duoi_luc && <div><dt>Ngừng đăng ký lúc</dt><dd>{thoiDiem(item.ket_thuc_theo_duoi_luc)}</dd></div>}
        </dl>
        {item.noi_dung_ket_qua && <p className="dk-text">{item.noi_dung_ket_qua}</p>}{item.ghi_chu && <p className="dk-text">Ghi chú nội bộ: {item.ghi_chu}</p>}{item.ly_do_rut && <p className="dk-text">Lý do rút: {item.ly_do_rut}</p>}
        <GiayToBoSungPanel hoSoId={hoSoId} dangKyId={item.id} readOnly/>
        {canChoose && <button type="button" className="btn btn-primary" onClick={()=>setChoosing(!choosing)}>Xác nhận theo học</button>}
        {choosing && canChoose && <ChonTruongForm hoSoId={hoSoId} registration={item} selection={selection} onSaved={onOfficialSaved}/>}
        {(item.trang_thai==='DAU' || selection.chuong_trinh_hien_tai_id===item.chuong_trinh_truong_id) && <details className="mt-3"><summary>Quyết định và lịch sử theo học</summary><LuaChonTruong hoSoId={hoSoId} selection={selection} canChoose={editable && user.role==='ADMIN'} onSaved={onOfficialSaved}/></details>}
        {canEdit && item.ngay_nop && <div className="mt-3"><button type="button" className="btn btn-outline-danger btn-sm" onClick={()=>setStopping(!stopping)}>Ngừng đăng ký</button>{stopping && <StopRegistration hoSoId={hoSoId} item={item} onSaved={onSaved}/>}</div>}
        <div className="mt-3"><button type="button" className="btn btn-outline-secondary btn-sm" aria-expanded={history} onClick={()=>setHistory(!history)}>{history?'Ẩn lịch sử xử lý':'Xem lịch sử xử lý'}</button>{history && <RegistrationHistory url={url}/>}</div>
      </>}
      {view==='edit' && (canEdit ? <KetQuaDangKyForm workflow hoSoId={hoSoId} item={item} onSaved={onSaved}/> : <p>Đăng ký hiện chỉ được xem.</p>)}
    </>}
  </SchoolDialog>
}

function StopRegistration({ hoSoId, item, onSaved }) {
  const [revision,setRevision] = useState(null), [reason,setReason] = useState(''), [error,setError] = useState(''), [busy,setBusy] = useState(false), [blocked,setBlocked] = useState(false)
  const pending = useRef(false), url = `/ho-so-du-hoc/${hoSoId}/buoc-02`
  useEffect(()=>{const controller=new AbortController();api.get(url,{signal:controller.signal}).then(({data})=>{if(!controller.signal.aborted)setRevision(data.data.phien_ban)}).catch(f=>{if(!controller.signal.aborted)setError(loiDangKy(f))});return()=>controller.abort()},[url])
  async function save(event) {
    event.preventDefault()
    if(pending.current || blocked || revision===null || !reason.trim())return
    if(!window.confirm('Ngừng đăng ký trường này? Ngày nộp và lịch sử được giữ nguyên; các trường khác không thay đổi.'))return
    pending.current=true;setBusy(true);setError('')
    try { await api.patch(url,{thao_tac:'DUNG_THEO_DUOI',phien_ban:revision,dang_ky_id:item.id,ly_do:reason.trim()});onSaved('Đã ngừng đăng ký trường và giữ nguyên lịch sử.') }
    catch(failure){setError(loiDangKy(failure));setBlocked(failure.response?.status!==422)}
    finally{pending.current=false;setBusy(false)}
  }
  return <form className="mt-3" onSubmit={save}>{error && <p role="alert">{error}</p>}{blocked && <p>Đóng chi tiết và tải lại trước khi thao tác tiếp.</p>}<fieldset disabled={busy || blocked || revision===null}><label className="form-label d-block">Lý do ngừng đăng ký (nội bộ)<textarea className="form-control" required maxLength={4000} value={reason} onChange={event=>setReason(event.target.value)}/></label><button className="btn btn-danger" disabled={!reason.trim()}>{busy?'Đang lưu…':'Xác nhận ngừng đăng ký'}</button></fieldset></form>
}
