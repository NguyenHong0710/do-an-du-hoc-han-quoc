import { useAdminStageUI } from './StagePresentationContext.js'
import { StageFormFrame, StageIcon, StageNumber } from './StagePresentation.jsx'
import { useEffect, useRef, useState } from 'react'
import api from '../../api/client.js'
import { useAuth } from '../../components/AuthContext.js'
import { useSchoolJourney } from './useSchoolJourney.js'
import { date } from './tienDo.js'
import './school-journey.css'
import DangKyTruongPanel from '../registrations/DangKyTruongPanel.jsx'

const base = id => '/ho-so-du-hoc/' + id + '/dang-ky-truong'
const labels = {
  NOP_HO_SO:'Ghi nhận đã nộp', PHONG_VAN:'Cập nhật phỏng vấn', TUYEN_SINH:'Kết quả tuyển sinh',
  INVOICE:'Ghi nhận Invoice', CHUNG_TU_HOC_PHI:'Gửi chứng từ', XAC_NHAN_HOC_PHI:'Xác nhận đã nộp học phí',
  THU_MOI:'Ghi nhận Code / Thư mời', NOP_VISA:'Ghi nhận nộp visa', KET_QUA_VISA:'Kết quả visa',
  NHAN_VISA:'Ghi nhận đã nhận visa', LICH_BAY:'Lưu lịch bay dự kiến', XUAT_CANH:'Xác nhận đã xuất cảnh',
}
const statuses = { CHUA_XAC_DINH:'Chưa xác định', CO:'Có phỏng vấn', KHONG:'Không cần phỏng vấn', CHO_PHONG_VAN:'Chờ phỏng vấn', CHO_KET_QUA:'Đã phỏng vấn · Chờ kết quả', DAU:'Đậu', TRUOT:'Trượt', CAN_BO_SUNG:'Cần bổ sung chứng từ', CHO_XAC_NHAN:'Chờ xác nhận', DA_NOP:'Đã nộp' }
const keys = { INVOICE:'invoice', CHUNG_TU_HOC_PHI:'hoc_phi', THU_MOI:'thu_moi', NOP_VISA:'nop_visa', KET_QUA_VISA:'ket_qua_visa', NHAN_VISA:'nhan_visa', LICH_BAY:'lich_bay', XUAT_CANH:'xuat_canh' }
const events = { NHAN_INVOICE:'INVOICE', DONG_HOC_PHI:'CHUNG_TU_HOC_PHI', NHAN_CODE_THU_MOI:'THU_MOI', NOP_HO_SO_VISA:'NOP_VISA', CHO_KET_QUA_VISA:'KET_QUA_VISA', NHAN_VISA:'NHAN_VISA', CHUAN_BI_XUAT_CANH:'LICH_BAY', XUAT_CANH:'XUAT_CANH' }
const errorText = e => Object.values(e.response?.data?.errors || {}).flat().join(' ') || e.response?.data?.message || 'Chưa nhận được kết quả. Tải lại để kiểm tra trước khi thử tiếp.'
const iso = value => { const d = new Date(value); return d.toISOString().replace('.000Z', '+00:00') }
const local = value => { if (!value) return ''; const d = new Date(value); return new Date(d.getTime()-d.getTimezoneOffset()*60000).toISOString().slice(0,16) }

export function SchoolJourneyStage({ node, number, view, onViewChange }) {
  const [visited, setVisited] = useState(false)
  const { data } = useSchoolJourney(node.ho_so_id)
  const linked = location.hash === '#buoc-' + number
  const open = view?.open ?? linked
  const label = data ? data.buoc?.[node.ma_giai_doan]?.nhan : node.nhan_quy_trinh
  const state = data ? data.buoc[node.ma_giai_doan]?.trang_thai : node.trang_thai_hieu_luc
  return <li className={'timeline-stage journey-stage' + (state ? ' timeline-stage-' + state : '')} id={'buoc-' + number}>
    <details open={open} onToggle={e => { if (e.target !== e.currentTarget) return; onViewChange(node.ma_giai_doan,'open',e.currentTarget.open); if(e.currentTarget.open) setVisited(true) }}>
      <summary><StageNumber number={number} state={state}/><span className="timeline-name">{node.ten_giai_doan}</span>{label && <span className="timeline-status">{label}</span>}</summary>
      {(visited || open) && <SchoolJourneyPanel hoSoId={node.ho_so_id} code={node.ma_giai_doan} />}
    </details>
  </li>
}

const guidance = {
  NOP_HO_SO_TRUONG: 'Ghi nhận ngày nộp thực tế riêng cho từng trường đã được duyệt tại Bước 02.',
  PHONG_VAN_TRUONG: 'Xác định yêu cầu phỏng vấn và kết quả tuyển sinh riêng cho từng trường đã nộp hồ sơ.',
  NHAN_INVOICE: 'Ghi nhận Invoice cho từng trường đã đậu tuyển sinh tại Bước 05.',
  DONG_HOC_PHI: 'Chọn một trường đã có Invoice và gửi chứng từ. HP xác nhận học phí để chốt trường chính thức.',
  NHAN_CODE_THU_MOI: 'Ghi nhận ngày nhận Code / thư mời và đính kèm tài liệu sau khi học phí trường được xác nhận.',
  NOP_HO_SO_VISA: 'Ghi nhận ngày nộp hồ sơ visa thực tế sau khi nhận Code / thư mời.',
  CHO_KET_QUA_VISA: 'Ghi nhận kết quả và ngày có kết quả cho lần nộp visa hiện tại.',
  NHAN_VISA: 'Ghi nhận ngày nhận visa thực tế sau khi có kết quả đậu.',
  CHUAN_BI_XUAT_CANH: 'Cập nhật lịch bay dự kiến và thông tin chuẩn bị xuất cảnh sau khi nhận visa.',
  XUAT_CANH: 'Xác nhận ngày xuất cảnh thực tế sau khi đã chuẩn bị lịch bay. Lịch bay dự kiến không tự hoàn tất hồ sơ.',
}

export default function SchoolJourneyPanel({ hoSoId, code }) {
  const adminStageUI = useAdminStageUI()
  const { data, error, loading, refresh } = useSchoolJourney(hoSoId)
  const { user } = useAuth()
  const [notice,setNotice] = useState(''), [formRevision,setFormRevision] = useState(0)
  const saved = async () => { await refresh(); setNotice('Đã lưu thông tin.') }
  if(!data) return <div className="journey-panel" data-step={adminStageUI ? code : undefined} aria-busy={loading}>{error ? <div role="alert">{error} <button className="btn btn-outline-primary btn-sm" onClick={()=>refresh()}>Thử lại</button></div> : <p className="journey-loading" role="status">Đang tải thông tin trường…</p>}</div>
  if(!data.san_sang) return <p className="journey-guide">Thông tin quy trình chưa khả dụng.</p>
  const official=data.items.find(r=>r.id===data.chinh_thuc_id)
  const common={hoSoId,access:{canManage:data.can_cap_nhat,code,state:data.buoc?.[code]?.trang_thai},choiceRevision:data.phien_ban_lua_chon,onSaved:saved,onReload:async()=>{await refresh();setFormRevision(value=>value+1)}}
  const legacyIds=data.items.filter(row=>row.phien_ban===0&&row.ngay_nop).map(row=>row.id)
  const placeholder={id:'placeholder-'+code,quy_trinh:{},buoc:{},placeholder:true}
  const eligibleRows=code==='NOP_HO_SO_TRUONG'?data.items.filter(row=>row.da_duyet&&!legacyIds.includes(row.id))
    :code==='PHONG_VAN_TRUONG'?data.items.filter(row=>row.ngay_nop&&!row.da_ngung&&row.trang_thai!=='RUT')
    :code==='NHAN_INVOICE'?data.items.filter(row=>row.du_dieu_kien_invoice)
    :official?.buoc?.[code]?.trang_thai!=null?[official]:[]
  const rows=eligibleRows.length?eligibleRows:[placeholder]
  const isManager=['ADMIN','STAFF'].includes(user?.role)
  return <div className="journey-panel" data-step={adminStageUI ? code : undefined} aria-busy={loading}>
    {loading && <p className="journey-loading" role="status">Đang đồng bộ tiến độ…</p>}
    {error && <div className="journey-error" role="alert">{error} <button className="btn btn-outline-danger btn-sm" onClick={()=>refresh()}>Thử lại</button></div>}
    {notice && !loading && !error && <p className="journey-notice" role="status">{notice}</p>}
    <p className={code==='NOP_HO_SO_TRUONG'&&!data.dieu_kien_nop?'journey-requirement':'journey-guide'}>{code==='NOP_HO_SO_TRUONG'&&!data.dieu_kien_nop?'Hoàn tất giấy tờ tại Bước 03 và tiếp nhận hồ sơ để mở khóa ghi nhận ngày nộp.':guidance[code]}</p>
    <fieldset key={formRevision} className="journey-content" disabled={loading || !!error}>
      {data.can_ra_soat_du_lieu_cu && <p className="journey-requirement">Đối chiếu các mốc xử lý cũ với trường trước khi ghi thêm sự kiện. Lịch sử đã có được giữ nguyên.</p>}
      {code==='NOP_HO_SO_TRUONG' && data.dieu_kien_nop && !data.can_cap_nhat && <p className="journey-requirement">Việc ghi nhận nộp hồ sơ do Admin hoặc nhân viên phụ trách thực hiện trên hồ sơ đang xử lý.</p>}
      {code==='DONG_HOC_PHI'?<TuitionPanel {...common} data={data} isManager={isManager}/>:<>
      <div className="journey-schools">{rows.map(row=>{
        const s=row.quy_trinh, event=events[code], fact=s[keys[event]], active=!row.da_ngung&&row.trang_thai!=='RUT'
        const failed=row.trang_thai==='TRUOT'||s.phong_van?.trang_thai==='TRUOT'
        const manager=data.can_cap_nhat&&active&&!row.placeholder
        const canSubmit=manager && data.dieu_kien_nop && row.buoc?.NOP_HO_SO_TRUONG?.trang_thai==='NOT_STARTED'
        const stepLabel=row.buoc?.[code]?.nhan
        let canEvent=false
        if(event==='INVOICE') canEvent=manager&&row.du_dieu_kien_invoice&&!s.hoc_phi?.files?.length&&!s.hoc_phi?.xac_nhan_luc
        if(event==='CHUNG_TU_HOC_PHI') canEvent=active&&row.id===data.chinh_thuc_id&&data.can_tai_chung_tu&&!!s.invoice?.ngay&&!s.hoc_phi?.xac_nhan_luc
        if(event==='THU_MOI') canEvent=manager&&!!s.hoc_phi?.xac_nhan_luc
        if(event==='NOP_VISA') canEvent=manager&&!!s.thu_moi?.ngay&&(!s.nop_visa||s.ket_qua_visa?.trang_thai==='TRUOT')
        if(event==='KET_QUA_VISA') canEvent=manager&&!!s.nop_visa&&!s.ket_qua_visa
        if(event==='NHAN_VISA') canEvent=manager&&s.ket_qua_visa?.trang_thai==='DAU'&&!s.nhan_visa
        if(event==='LICH_BAY') canEvent=manager&&!!s.nhan_visa&&!s.xuat_canh
        if(event==='XUAT_CANH') canEvent=manager&&!!s.nhan_visa&&!!s.lich_bay&&!s.xuat_canh
        return <article className={row.placeholder?"journey-placeholder":"journey-school"} key={row.id} data-school-id={row.placeholder?undefined:row.id}>
          {!row.placeholder&&<header><h4>{row.thu_tu_uu_tien?'NV'+row.thu_tu_uu_tien+' · ':''}{row.ten_truong}</h4>{row.id===data.chinh_thuc_id&&<span className="badge text-bg-success">Trường chính thức</span>}</header>}
          {stepLabel && <p className="journey-school-state" data-state={adminStageUI ? row.buoc?.[code]?.trang_thai : undefined} data-outcome={adminStageUI && event === 'KET_QUA_VISA' ? fact?.trang_thai : undefined}>{stepLabel}</p>}
          {code==='NOP_HO_SO_TRUONG' && row.ngay_nop && <p className="journey-date">Ngày nộp thực tế: {date(row.ngay_nop)}</p>}
          {code==='NOP_HO_SO_TRUONG' && <EventForm {...common} row={row} event="NOP_HO_SO" disabled={!canSubmit}/>}
          {code==='PHONG_VAN_TRUONG' && <>
            {s.phong_van?.ngay&&<p>Ngày phỏng vấn: {date(s.phong_van.ngay)}</p>}
            {s.phong_van?.ngay_ket_qua&&<p>Ngày có kết quả phỏng vấn: {date(s.phong_van.ngay_ket_qua)}</p>}
            {['DAU','TRUOT'].includes(row.trang_thai)&&<p data-outcome={adminStageUI ? row.trang_thai : undefined}>Tuyển sinh chính thức: {statuses[row.trang_thai]}{row.ngay_ket_qua&&' · '+date(row.ngay_ket_qua)}</p>}
            {s.phong_van?.ly_do&&<p>{s.phong_van.ly_do}</p>}
            <div className="journey-pair"><EventForm {...common} row={row} event="PHONG_VAN" disabled={!(manager&&row.ngay_nop&&!failed&&!s.invoice&&!s.hoc_phi&&row.id!==data.chinh_thuc_id&&!['DAU','TRUOT'].includes(s.phong_van?.trang_thai))}/>
            <EventForm {...common} row={row} event="TUYEN_SINH" disabled={!(manager&&row.ngay_nop&&!['DAU','TRUOT'].includes(row.trang_thai)&&!failed)}/></div>
          </>}
          {fact && <dl className="journey-facts">
            {fact.ngay&&<div><dt>{event==='LICH_BAY'?'Lịch bay dự kiến':event==='CHUNG_TU_HOC_PHI'?'Ngày chuyển tiền':'Ngày ghi nhận'}</dt><dd>{date(fact.ngay)}</dd></div>}
            {fact.han_thanh_toan&&<div><dt>Hạn thanh toán</dt><dd>{fact.han_thanh_toan}</dd></div>}
            {fact.xac_nhan_luc&&<div><dt>Đã xác nhận</dt><dd>{date(fact.xac_nhan_luc)}</dd></div>}
            {fact.lan&&<div><dt>Lần nộp</dt><dd>{fact.lan}</dd></div>}
            {fact.ly_do&&<div><dt>{event==='LICH_BAY'?'Thông tin chuẩn bị xuất cảnh':'Ghi chú'}</dt><dd>{fact.ly_do}</dd></div>}
          </dl>}
          {event==='CHUNG_TU_HOC_PHI'&&s.invoice?.han_thanh_toan&&<p>Hạn nộp học phí: <strong>{s.invoice.han_thanh_toan}</strong></p>}
          {!!fact?.files?.length && <Files {...common} row={row} files={fact.files}/>}
          <div className="journey-actions">
            {event&&<EventForm {...common} row={row} event={event} disabled={!canEvent}/>}
            {event==='KET_QUA_VISA'&&s.ket_qua_visa?.trang_thai==='TRUOT'&&manager&&<EventForm {...common} row={row} event="NOP_VISA"/>}
          </div>
          {row.phien_ban>0&&<JourneyHistory {...common} row={row}/>}
        </article>
      })}</div>
      {code==='NOP_HO_SO_TRUONG' && legacyIds.length>0 && <DangKyTruongPanel embedded workflow hoSoId={hoSoId} legacyIds={legacyIds} readOnlyIds={data.chinh_thuc_id?[data.chinh_thuc_id]:[]} onSaved={saved}/>}</>}
    </fieldset>
  </div>
}

function EventForm({hoSoId,row,event,onSaved,onReload,disabled=false,choiceRevision,access}) {
  const adminStageUI = useAdminStageUI()
  const [error,setError]=useState(''),[busy,setBusy]=useState(false),[blocked,setBlocked]=useState(false)
  const lock=useRef(false),request=useRef(null),dirty=useRef(false),formRef=useRef(null)
  const [snapshot,setSnapshot]=useState(row),[snapshotChoice,setSnapshotChoice]=useState(choiceRevision)
  const factKey=event==='PHONG_VAN'?'phong_van':event==='TUYEN_SINH'?'tuyen_sinh':event==='XAC_NHAN_HOC_PHI'?'hoc_phi':keys[event]
  const existing=row.quy_trinh[factKey]
  const initialStatus=event==='XAC_NHAN_HOC_PHI'?'DA_NOP':event==='PHONG_VAN'?(existing?.trang_thai||''):(existing?.trang_thai||(['DAU','TRUOT'].includes(row.trang_thai)&&event==='TUYEN_SINH'?row.trang_thai:event==='TUYEN_SINH'?'CHO_KET_QUA':''))
  const [requirement,setRequirement]=useState(row.quy_trinh.phong_van?.yeu_cau||'CHUA_XAC_DINH')
  const [status,setStatus]=useState(initialStatus)
  // Refresh pristine forms, but keep the revision of a draft to detect concurrent writes.
  useEffect(()=>{
    if(dirty.current)return
    setSnapshot(row);setSnapshotChoice(choiceRevision);setRequirement(row.quy_trinh.phong_van?.yeu_cau||'CHUA_XAC_DINH');setStatus(initialStatus)
    formRef.current?.reset()
  },[row,initialStatus,choiceRevision])
  const files=['INVOICE','CHUNG_TU_HOC_PHI','THU_MOI'].includes(event)
  const interviewInactive=event==='PHONG_VAN'&&requirement!=='CO'
  const dateInactive=interviewInactive||(event==='TUYEN_SINH'&&status==='CHO_KET_QUA')||(event==='XAC_NHAN_HOC_PHI'&&status==='CAN_BO_SUNG')
  const retry=event==='NOP_VISA'&&row.quy_trinh.ket_qua_visa?.trang_thai==='TRUOT'
  const savedDate=event==='NOP_HO_SO'?row.ngay_nop:event==='XAC_NHAN_HOC_PHI'?existing?.xac_nhan_luc:event==='TUYEN_SINH'?existing?.ngay||row.ngay_ket_qua:event==='PHONG_VAN'&&['DAU','TRUOT'].includes(status)?existing?.ngay_ket_qua:existing?.ngay
  async function submit(e) {
    e.preventDefault()
    if(disabled||busy||blocked||lock.current||e.currentTarget.querySelector('fieldset').matches(':disabled'))return
    if(event==='TUYEN_SINH'&&status==='CHO_KET_QUA')return
    const form=new FormData(e.currentTarget), body={su_kien:event,phien_ban:snapshot.phien_ban}
    if(['CHUNG_TU_HOC_PHI','XAC_NHAN_HOC_PHI'].includes(event))body.phien_ban_lua_chon=snapshotChoice
    for(const [k,v]of form)if(k!=='file'&&v!=='')body[k]=k==='ngay'?iso(v):v
    if(event==='XAC_NHAN_HOC_PHI')body.chung_tu_id=snapshot.quy_trinh.hoc_phi?.chung_tu_id
    const file=form.get('file'),upload=file?.size>0
    const signature=JSON.stringify([body,upload?[file.name,file.size,file.lastModified]:null])
    if(request.current?.signature!==signature)request.current={signature,id:crypto.randomUUID()}
    body.ma_yeu_cau=request.current.id
    dirty.current=true;lock.current=true;setBusy(true);setError('')
    try{
      if(upload){const payload=new FormData();Object.entries(body).forEach(([k,v])=>payload.append(k,v));payload.append('file',file);await api.post(base(hoSoId)+'/'+row.id+'/quy-trinh/tep',payload)}
      else await api.patch(base(hoSoId)+'/'+row.id+'/quy-trinh',body)
      dirty.current=false;request.current=null;await onSaved()
    }catch(e){setError(errorText(e));setBlocked(e.response?.status!==422)}finally{lock.current=false;setBusy(false)}
  }
  const title=existing?.ngay&&['INVOICE','THU_MOI'].includes(event)?'Bổ sung file '+(event==='INVOICE'?'Invoice':'thư mời'):labels[event]
  const presentationState = row.buoc?.[access?.code]?.trang_thai ?? access?.state
  const unavailable = presentationState === 'NOT_APPLICABLE' ? 'Không áp dụng theo trạng thái hiện tại của hồ sơ.'
    : presentationState === 'COMPLETED' ? 'Đã ghi nhận dữ liệu. Biểu mẫu này hiện không thể cập nhật.'
    : access?.canManage === false && !row.placeholder ? 'Chỉ xem: hiện không có quyền cập nhật tại bước này.'
    : 'Chưa đủ điều kiện. ' + ({ NOP_HO_SO: 'Cần trường đã duyệt, tiếp nhận hồ sơ và hoàn tất Bước 03.', PHONG_VAN: 'Cần trường đã nộp hồ sơ và còn được phép cập nhật phỏng vấn.', TUYEN_SINH: 'Cần trường đã nộp hồ sơ và còn được phép ghi nhận kết quả.', INVOICE: 'Cần trường đủ điều kiện nhận Invoice, chưa gửi hoặc xác nhận học phí.', CHUNG_TU_HOC_PHI: 'Lưu lựa chọn trường có Invoice và kiểm tra quyền gửi chứng từ.', XAC_NHAN_HOC_PHI: 'Cần chứng từ đang chờ xác nhận và quyền kiểm tra học phí.', THU_MOI: 'Cần xác nhận học phí cho trường chính thức.', NOP_VISA: 'Cần Code / thư mời và đủ điều kiện ghi nhận lần nộp visa.', KET_QUA_VISA: 'Cần lần nộp visa chưa có kết quả.', NHAN_VISA: 'Cần kết quả visa đậu và chưa ghi nhận nhận visa.', LICH_BAY: 'Cần nhận visa và hồ sơ chưa xuất cảnh.', XUAT_CANH: 'Cần nhận visa, lưu lịch bay và chưa xác nhận xuất cảnh.' }[event] || 'Kiểm tra thông tin và các bước trước.')
  return <div className="journey-event" data-event={adminStageUI ? event : undefined}><StageFormFrame disabled={disabled} message={unavailable}><form ref={formRef} className="journey-form" onChange={()=>{dirty.current=true}} onSubmit={submit} aria-label={labels[event]}><fieldset disabled={disabled||busy||blocked}>
    {event!=='NOP_HO_SO'&&(!adminStageUI || ['PHONG_VAN','TUYEN_SINH','CHUNG_TU_HOC_PHI','XAC_NHAN_HOC_PHI'].includes(event))&&<legend>{adminStageUI && <StageIcon name={event==='CHUNG_TU_HOC_PHI'?'upload':event==='XAC_NHAN_HOC_PHI'?'check':'document'}/>} {adminStageUI ? ({PHONG_VAN:'Thông tin phỏng vấn',TUYEN_SINH:'Kết quả tuyển sinh',CHUNG_TU_HOC_PHI:'B. Gửi chứng từ chuyển tiền',XAC_NHAN_HOC_PHI:'C. Kiểm tra và xác nhận học phí'}[event] || labels[event]) : labels[event]}</legend>}
    {event==='XAC_NHAN_HOC_PHI'&&<label>Kết quả kiểm tra<select className="form-select" name="trang_thai" value={status} onChange={e=>setStatus(e.target.value)}><option value="DA_NOP">Đã nộp học phí</option><option value="CAN_BO_SUNG">Yêu cầu bổ sung chứng từ</option></select></label>}
    {event==='PHONG_VAN'&&<label>Yêu cầu phỏng vấn<select className="form-select" name="yeu_cau" value={requirement} onChange={e=>{setRequirement(e.target.value);if(e.target.value==='CO'&&!status)setStatus('CHO_PHONG_VAN')}}>{['CHUA_XAC_DINH','CO','KHONG'].map(k=><option key={k} value={k}>{statuses[k]}</option>)}</select></label>}
    {(event==='PHONG_VAN'||['TUYEN_SINH','KET_QUA_VISA'].includes(event))&&<label>{event==='PHONG_VAN'?'Tình trạng phỏng vấn':'Kết quả'}<select className="form-select" name="trang_thai" disabled={interviewInactive} value={status} required={!interviewInactive} onChange={e=>setStatus(e.target.value)}><option value="">Chọn {event==='PHONG_VAN'?'tình trạng':'kết quả'}</option>{(event==='PHONG_VAN'?['CHO_PHONG_VAN','CHO_KET_QUA','DAU','TRUOT']:event==='TUYEN_SINH'?['CHO_KET_QUA','DAU','TRUOT']:['DAU','TRUOT']).map(k=><option key={k} value={k}>{event==='TUYEN_SINH'&&k==='CHO_KET_QUA'?'Chờ kết quả':statuses[k]}</option>)}</select></label>}
    <label>{event==='NOP_HO_SO'?'Ngày nộp thực tế':event==='LICH_BAY'?'Ngày bay dự kiến':event==='CHUNG_TU_HOC_PHI'?'Ngày chuyển tiền':event==='XAC_NHAN_HOC_PHI'?'Ngày xác nhận đã nộp':event==='INVOICE'?'Ngày nhận Invoice':event==='THU_MOI'?'Ngày nhận Code / thư mời':event==='NOP_VISA'?'Ngày nộp hồ sơ visa':event==='NHAN_VISA'?'Ngày nhận visa thực tế':event==='XUAT_CANH'?'Ngày xuất cảnh thực tế':event==='PHONG_VAN'&&(!status||status==='CHO_PHONG_VAN')?'Lịch phỏng vấn (nếu đã có)':event==='PHONG_VAN'&&status==='CHO_KET_QUA'?'Ngày phỏng vấn thực tế':'Ngày có kết quả'}<input className="form-control" type="datetime-local" name="ngay" disabled={dateInactive} required={!(event==='PHONG_VAN'&&(status==='CHO_PHONG_VAN'||(status==='CHO_KET_QUA'&&snapshot.quy_trinh.phong_van?.ngay)))} defaultValue={retry?'':local(savedDate)} readOnly={!!existing?.ngay&&['INVOICE','THU_MOI'].includes(event)}/></label>
    {event==='INVOICE'&&<label>Hạn thanh toán (nếu có)<input className="form-control" type="date" name="han_thanh_toan" defaultValue={existing?.han_thanh_toan||''}/></label>}
    {files&&<label className={adminStageUI ? 'hp-stage-upload' : undefined}>{adminStageUI && <StageIcon name="upload"/>}{event==='CHUNG_TU_HOC_PHI'?'File chứng từ chuyển tiền':'File đính kèm (nếu có)'}<input className="form-control" type="file" name="file" accept=".pdf,.png,.jpg,.jpeg" required={event==='CHUNG_TU_HOC_PHI'||!!existing?.ngay}/><small>PDF, JPG, PNG · Tối đa 10 MB. Các file đã tải được giữ trong lịch sử.</small></label>}
    {['PHONG_VAN','TUYEN_SINH','KET_QUA_VISA','NOP_VISA','LICH_BAY','XAC_NHAN_HOC_PHI'].includes(event)&&<label>{event==='XAC_NHAN_HOC_PHI'?'Nội dung yêu cầu bổ sung (nếu có)':event==='LICH_BAY'?'Thông tin chuẩn bị xuất cảnh':status==='TRUOT'?'Lý do trượt':'Ghi chú / Phương án xử lý'}<textarea className="form-control" rows={adminStageUI ? 2 : undefined} name="ly_do" maxLength={4000} defaultValue={retry?'':existing?.ly_do||''} required={status==='CAN_BO_SUNG'||(!interviewInactive&&status==='TRUOT')||(event==='NOP_VISA'&&!!row.quy_trinh.nop_visa)}/></label>}
    {event==='XAC_NHAN_HOC_PHI'&&<p>{snapshot.quy_trinh.hoc_phi?.files?.length?<>Xác nhận chứng từ mới nhất: <strong>{snapshot.quy_trinh.hoc_phi.files.at(-1)?.ten_file_goc}</strong>. {status==='CAN_BO_SUNG'?'Yêu cầu học viên gửi bổ sung chứng từ.':'Sau khi xác nhận, trường chính thức sẽ bị khóa.'}</>:'Cần tải chứng từ chuyển tiền để xác nhận học phí.'}</p>}
    {error&&<p className="text-danger" role="alert">{error}</p>}<button className="btn btn-primary" disabled={event==='TUYEN_SINH'&&status==='CHO_KET_QUA'}>{busy?'Đang lưu…':event==='XAC_NHAN_HOC_PHI'&&status==='CAN_BO_SUNG'?'Yêu cầu bổ sung':title}</button>
  </fieldset>{blocked&&<button type="button" className="btn btn-outline-primary btn-sm mt-2" onClick={onReload}>Tải lại dữ liệu trường</button>}</form></StageFormFrame></div>
}

function TuitionPanel({hoSoId,data,isManager,onSaved,onReload,choiceRevision}) {
  const adminStageUI = useAdminStageUI()
  const options=data.items.filter(row=>row.du_dieu_kien_chon||row.id===data.chinh_thuc_id)
  const [selectedId,setSelectedId]=useState(data.dang_chon_id||''),[error,setError]=useState(''),[busy,setBusy]=useState(false),[blocked,setBlocked]=useState(false)
  const snapshot=useRef(data),dirty=useRef(false),lock=useRef(false)
  useEffect(()=>{if(!dirty.current){setSelectedId(data.dang_chon_id||'');snapshot.current=data}},[data])
  const row=options.find(r=>r.id===Number(selectedId)),savedSelection=!!row&&row.id===data.dang_chon_id
  const canChoose=data.can_chon_truong&&!data.khoa_truong&&options.length>0
  const canUpload=savedSelection&&data.can_tai_chung_tu&&!data.khoa_truong&&!row.da_ngung
  const state=row?.quy_trinh.hoc_phi,common={hoSoId,onSaved,onReload,choiceRevision,access:{canManage:data.can_cap_nhat,code:'DONG_HOC_PHI',state:data.buoc?.DONG_HOC_PHI?.trang_thai}}
  const formRow=row||{id:'tuition-placeholder',quy_trinh:{},placeholder:true}
  async function choose(e){
    e.preventDefault();if(!canChoose||!row||savedSelection||blocked||lock.current||e.currentTarget.querySelector('fieldset').matches(':disabled'))return
    lock.current=true;setBusy(true);setError('')
    try{
      await api.patch(base(hoSoId)+'/lua-chon-chinh-thuc',{dang_ky_truong_id:row.id,phien_ban_lua_chon:snapshot.current.phien_ban_lua_chon,chuong_trinh_hien_tai_id:snapshot.current.chuong_trinh_hien_tai_id,ly_do:new FormData(e.currentTarget).get('ly_do')||null})
      dirty.current=false;await onSaved()
    }catch(e){setError(errorText(e));setBlocked(e.response?.status!==422)}finally{lock.current=false;setBusy(false)}
  }
  return <div className="journey-tuition">
    <StageFormFrame disabled={!canChoose} message={data.khoa_truong ? 'Trường chính thức đã được xác nhận và khóa lựa chọn.' : !data.can_chon_truong && options.length ? 'Chỉ xem: hiện không có quyền thay đổi lựa chọn trường.' : 'Chưa đủ điều kiện. Cần trường có Invoice tại Bước 06 để chọn đóng học phí.'}><form className="journey-choice" aria-label="Chọn trường đóng học phí" onSubmit={choose}>
      <fieldset disabled={!canChoose||busy||blocked}>
        <legend>{adminStageUI ? 'A. Lựa chọn trường đóng học phí' : 'Trường muốn đóng học phí'}</legend>
        <div className="journey-options">{adminStageUI && options.length ? <label>Trường đóng học phí<select className="form-select" aria-label="Trường đóng học phí" name="truong" value={selectedId} onChange={e=>{dirty.current=true;setSelectedId(e.target.value)}}><option value="">Chọn trường có Invoice</option>{options.map(option=><option value={option.id} key={option.id}>NV{option.thu_tu_uu_tien} · {option.ten_truong}</option>)}</select></label> : options.length?options.map(option=><label className={'journey-option'+(option.id===Number(selectedId)?' is-selected':'')} key={option.id}>
          <input type="radio" name="truong" value={option.id} checked={option.id===Number(selectedId)} onChange={()=>{dirty.current=true;setSelectedId(option.id)}}/>
          <span><strong>NV{option.thu_tu_uu_tien} · {option.ten_truong}</strong><small>Invoice: {date(option.quy_trinh.invoice?.ngay)}{option.quy_trinh.invoice?.han_thanh_toan&&<> · Hạn thanh toán: {option.quy_trinh.invoice.han_thanh_toan}</>}</small></span>
        </label>):<label>Trường đóng học phí<select className="form-select" disabled><option>Chờ trường đậu và nhận Invoice tại Bước 06</option></select></label>}</div>
        {!data.khoa_truong&&!!data.dang_chon_id&&<label>Lý do đổi trường<textarea name="ly_do" className="form-control" maxLength={4000} required={!savedSelection} onChange={()=>{dirty.current=true}}/></label>}
        {!data.khoa_truong&&<button className="btn btn-primary" disabled={!row||savedSelection}>{busy?'Đang lưu…':savedSelection?'Đã chọn trường này':'Lưu lựa chọn trường'}</button>}
      </fieldset>
      {error&&<p role="alert" className="text-danger">{error}</p>}{blocked&&<button type="button" className="btn btn-outline-primary btn-sm" onClick={onReload}>Tải lại dữ liệu trường</button>}
    </form></StageFormFrame>
    {row&&<div className="journey-selected-heading"><h4>NV{row.thu_tu_uu_tien} · {row.ten_truong}</h4>{data.chinh_thuc_id===row.id?<span className="badge text-bg-success">Trường chính thức · Đã khóa</span>:savedSelection?<span>Đang chọn đóng học phí</span>:<span>Lưu lựa chọn để gửi chứng từ cho trường này.</span>}</div>}
    {adminStageUI && row?.quy_trinh.invoice && <dl className="journey-facts"><div><dt>Ngày nhận Invoice</dt><dd>{date(row.quy_trinh.invoice.ngay)}</dd></div>{row.quy_trinh.invoice.han_thanh_toan && <div><dt>Hạn thanh toán</dt><dd>{row.quy_trinh.invoice.han_thanh_toan}</dd></div>}</dl>}
    {row?.quy_trinh.invoice?.files?.length>0&&<div className="journey-invoice-files"><h5>Invoice của trường</h5><Files {...common} row={row} files={row.quy_trinh.invoice.files}/></div>}
    {savedSelection&&row.buoc?.DONG_HOC_PHI?.nhan&&<p className="journey-school-state">{row.buoc.DONG_HOC_PHI.nhan}</p>}
    {state?.yeu_cau_bo_sung&&<p className="journey-requirement"><strong>Yêu cầu bổ sung:</strong> {state.yeu_cau_bo_sung}</p>}
    {state?.xac_nhan_luc&&<p>Đã xác nhận: {date(state.xac_nhan_luc)}{state.nguoi_xac_nhan&&<> · {state.nguoi_xac_nhan.ten} ({state.nguoi_xac_nhan.vai_tro})</>}</p>}
    <div className={isManager?'journey-pair':'journey-upload'} key={formRow.id}>
      <div><EventForm {...common} row={formRow} event="CHUNG_TU_HOC_PHI" disabled={!canUpload}/>{!!state?.files?.length&&<Files {...common} row={row} files={state.files}/>}</div>
      {isManager&&<EventForm {...common} row={formRow} event="XAC_NHAN_HOC_PHI" disabled={!(canUpload&&data.can_cap_nhat&&state?.trang_thai==='CHO_XAC_NHAN')}/>}
    </div>
    {row?.phien_ban>0&&<JourneyHistory {...common} row={row}/>}
    {data.phien_ban_lua_chon>0&&<SelectionHistory hoSoId={hoSoId} revision={data.phien_ban_lua_chon}/>}
  </div>
}

function Files({hoSoId,row,files}) {
  const [error,setError]=useState('')
  async function download(file){try{const r=await api.get(base(hoSoId)+'/'+row.id+'/quy-trinh/tep/'+file.id,{responseType:'blob'});const url=URL.createObjectURL(r.data),a=document.createElement('a');a.href=url;a.download=file.ten_file_goc;a.click();setTimeout(()=>URL.revokeObjectURL(url),1000)}catch{setError('Không tải được file. Tải lại hoặc liên hệ HP.')}}
  return <details className="journey-files"><summary>File đã tải ({files.length})</summary><ul>{files.map((f,i)=><li key={f.id}><button className="btn btn-link btn-sm" onClick={()=>download(f)}>{i+1}. {f.ten_file_goc}</button><small>{date(f.created_at)}{f.nguoi_tai&&<> · {f.nguoi_tai.ten} ({f.nguoi_tai.vai_tro})</>}</small></li>)}</ul>{error&&<p role="alert">{error}</p>}</details>
}

function JourneyHistory({hoSoId,row}) {
  const [data,setData]=useState(null),[page,setPage]=useState(1),[open,setOpen]=useState(false),[error,setError]=useState('')
  useEffect(()=>{if(!open)return;const c=new AbortController();api.get(base(hoSoId)+'/'+row.id+'/quy-trinh/lich-su',{params:{page},signal:c.signal}).then(r=>{setData(r.data.data);setError('')}).catch(e=>{if(!c.signal.aborted)setError(errorText(e))});return()=>c.abort()},[hoSoId,row.id,row.phien_ban,page,open])
  return <details className="journey-history" onToggle={e=>{if(e.target===e.currentTarget)setOpen(e.currentTarget.open)}}><summary>Lịch sử xử lý</summary>{error&&<p role="alert">{error}</p>}{open&&!data&&!error&&<p>Đang tải…</p>}{data&&<><ol>{data.items.map(e=><li key={e.id}><strong>{e.su_kien==='XAC_NHAN_HOC_PHI'&&e.sau.hoc_phi?.trang_thai==='CAN_BO_SUNG'?'Yêu cầu bổ sung chứng từ':labels[e.su_kien]||e.su_kien}</strong> · {date(e.created_at)}{e.nguoi_thuc_hien&&<span> · {e.nguoi_thuc_hien.ten} ({e.nguoi_thuc_hien.vai_tro})</span>}<HistoryFact item={e} row={row}/></li>)}</ol>{!data.items.length&&<p>Chưa có sự kiện mới.</p>}{data.pagination.last_page>1&&<div className="journey-heading"><button className="btn btn-outline-secondary btn-sm" disabled={page===1} onClick={()=>setPage(p=>p-1)}>Trước</button><span>{page}/{data.pagination.last_page}</span><button className="btn btn-outline-secondary btn-sm" disabled={page===data.pagination.last_page} onClick={()=>setPage(p=>p+1)}>Sau</button></div>}</>}</details>
}

function SelectionHistory({hoSoId,revision}) {
  const [open,setOpen]=useState(false),[data,setData]=useState(null),[page,setPage]=useState(1),[error,setError]=useState('')
  useEffect(()=>{if(!open)return;const c=new AbortController();api.get(base(hoSoId)+'/lua-chon-chinh-thuc',{params:{page},signal:c.signal}).then(r=>{setData(r.data.data);setError('')}).catch(e=>{if(!c.signal.aborted)setError(errorText(e))});return()=>c.abort()},[hoSoId,revision,page,open])
  return <details className="journey-history" onToggle={e=>{if(e.target===e.currentTarget)setOpen(e.currentTarget.open)}}><summary>Lịch sử chọn trường đóng học phí</summary>{error&&<p role="alert">{error}</p>}{open&&!data&&!error&&<p>Đang tải…</p>}{data&&<><ol>{data.items.map(item=><li key={item.id}><strong>{item.su_kien==='BO'?'Bỏ lựa chọn':item.su_kien==='DOI'?'Đổi trường':'Chọn trường'}</strong>: {item.chuong_trinh_truoc && item.chuong_trinh_truoc+' → '}{item.chuong_trinh_sau||'Chưa chọn'} · {date(item.created_at)}{item.ly_do&&<p>{item.ly_do}</p>}</li>)}</ol>{!data.items.length&&<p>Chưa có xác nhận.</p>}{data.pagination?.last_page>1&&<div className="journey-heading"><button className="btn btn-outline-secondary btn-sm" disabled={page===1} onClick={()=>setPage(p=>p-1)}>Trước</button><span>{page}/{data.pagination.last_page}</span><button className="btn btn-outline-secondary btn-sm" disabled={page===data.pagination.last_page} onClick={()=>setPage(p=>p+1)}>Sau</button></div>}</>}</details>
}

function HistoryFact({item,row}) {
  const key=item.su_kien==='PHONG_VAN'?'phong_van':item.su_kien==='TUYEN_SINH'?'tuyen_sinh':item.su_kien==='XAC_NHAN_HOC_PHI'?'hoc_phi':keys[item.su_kien]
  const fact=item.sau[key],when=item.su_kien==='NOP_HO_SO'?row.ngay_nop:item.su_kien==='XAC_NHAN_HOC_PHI'?fact?.xac_nhan_luc:fact?.ngay
  return <p>{when&&<>Ngày thực tế: {date(when)}. </>}{fact?.ngay_ket_qua&&<>Ngày có kết quả phỏng vấn: {date(fact.ngay_ket_qua)}. </>}{fact?.yeu_cau&&statuses[fact.yeu_cau]+'. '}{fact?.trang_thai&&statuses[fact.trang_thai]+'. '}{fact?.ly_do}{fact?.yeu_cau_bo_sung&&<> · {fact.yeu_cau_bo_sung}</>}</p>
}

