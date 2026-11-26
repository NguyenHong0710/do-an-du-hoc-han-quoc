import { useId, useRef, useState } from 'react'
import api from '../../api/client.js'
import ProgramIdentity from './ProgramIdentity.jsx'
import { dangKyApi, loiDangKy } from './dangKyTruong.js'
import './buoc04.css'

const statuses = { CHUAN_BI: 'Chưa nộp', DA_NOP: 'Đã nộp', DAU: 'Đã đậu', TRUOT: 'Trượt' }
const currentStatus = row => row.trang_thai === 'CHO_PHONG_VAN' ? 'DA_NOP' : row.trang_thai
const showDate = value => value ? new Intl.DateTimeFormat('vi-VN', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(value)) : '—'
const localDate = value => { if (!value) return ''; const date = new Date(value); return new Date(date.getTime()-date.getTimezoneOffset()*60000).toISOString().slice(0,19) }

export default function SchoolSubmissionTable({ hoSoId, result, editable, onSaved, onReload, readOnlyIds = [] }) {
  const active = result.items.filter(row => row.trang_thai_phe_duyet === 'DA_DUYET' || row.ngay_nop || ['DA_NOP','CHO_PHONG_VAN','DAU','TRUOT'].includes(row.trang_thai))
    .sort((a,b) => (a.thu_tu_uu_tien ?? Infinity) - (b.thu_tu_uu_tien ?? Infinity) || a.id-b.id)
  return <div className="b04-workspace">
    {result.buoc_04 && !result.buoc_04.buoc_03_hoan_thanh && <p className="alert alert-info">Cần hoàn thành Bước 03 trước khi cập nhật trường chưa nộp thành đã nộp.</p>}
    {!active.length ? <p className="b04-empty">Chưa có trường được phê duyệt tại Bước 02.</p> :
      <table className="b04-table b04-simple" aria-label="Danh sách trường đăng ký"><thead><tr><th scope="col">Trường</th><th scope="col">Trạng thái</th><th scope="col">Ngày nộp</th><th scope="col">Ngày có kết quả</th>{editable && <th scope="col">Cập nhật</th>}</tr></thead>
        <tbody>{active.map(row => <tr key={row.id} data-registration-id={row.id}>
          <td data-label="Trường"><ProgramIdentity program={row.chuong_trinh}/>{row.thu_tu_uu_tien && <small className="b04-order">Ưu tiên {row.thu_tu_uu_tien}</small>}{row.trang_thai_phe_duyet !== 'DA_DUYET' && <small>Hồ sơ đã nộp trước đây · Chỉ xem</small>}</td>
          <td data-label="Trạng thái"><span className={`b04-status b04-${currentStatus(row)}`}>{statuses[currentStatus(row)] || 'Chưa nộp'}</span></td>
          <td data-label="Ngày nộp"><time dateTime={row.ngay_nop || undefined}>{showDate(row.ngay_nop)}</time></td>
          <td data-label={row.trang_thai === 'DAU' ? 'Ngày đậu' : row.trang_thai === 'TRUOT' ? 'Ngày trượt' : 'Ngày có kết quả'}>{row.ngay_ket_qua && <small className="b04-result-label">{row.trang_thai === 'DAU' ? 'Ngày đậu' : row.trang_thai === 'TRUOT' ? 'Ngày trượt' : 'Ngày có kết quả'}</small>}<time dateTime={row.ngay_ket_qua || undefined}>{showDate(row.ngay_ket_qua)}</time></td>
          {editable && <td data-label="Cập nhật">{!readOnlyIds.includes(row.id) && row.trang_thai_phe_duyet === 'DA_DUYET' && !row.ket_thuc_theo_duoi_luc && (['CHUAN_BI','DA_NOP','CHO_PHONG_VAN'].includes(row.trang_thai) || result.buoc_04?.dinh_chinh_san_sang && ['DAU','TRUOT'].includes(row.trang_thai))
            ? <SchoolStatusForm key={`${row.id}:${row.phien_ban_cap_nhat}:${row.trang_thai}`} hoSoId={hoSoId} row={row} ready={result.buoc_04?.buoc_03_hoan_thanh === true} canCorrect={result.buoc_04?.dinh_chinh_san_sang === true} onSaved={onSaved} onReload={onReload}/>
            : <span className="text-muted">Chỉ xem</span>}</td>}
        </tr>)}</tbody>
      </table>}
  </div>
}

function SchoolStatusForm({ hoSoId, row, ready, canCorrect, onSaved, onReload }) {
  const id=useId(), current=currentStatus(row)
  const [next,setNext]=useState(current), [busy,setBusy]=useState(false), [blocked,setBlocked]=useState(false), [error,setError]=useState('')
  const originalSubmission=localDate(row.ngay_nop), originalResult=localDate(row.ngay_ket_qua)
  const [submitted,setSubmitted]=useState(originalSubmission), [resultDate,setResultDate]=useState(originalResult), [editing,setEditing]=useState(false)
  const pending=useRef(false)
  const preparing=current==='CHUAN_BI', correction=canCorrect && !preparing
  const allowed=preparing ? (ready ? ['DA_NOP'] : []) : current==='DA_NOP' && canCorrect ? ['DA_NOP','DAU','TRUOT'] : ['DAU','TRUOT']
  const hasResult=['DAU','TRUOT'].includes(next)
  const changed=next!==current || submitted!==originalSubmission || resultDate!==originalResult
  function cancel(){setEditing(false);setNext(current);setSubmitted(originalSubmission);setResultDate(originalResult);setError('')}
  async function save(event) {
    event.preventDefault()
    if(pending.current || blocked || !allowed.includes(next) || !changed)return
    const submission=new Date(submitted), result=hasResult?new Date(resultDate):null
    if (Number.isNaN(submission.getTime()) || result && Number.isNaN(result.getTime())) {setError('Vui lòng chọn ngày giờ thực tế.');return}
    if (result && result < submission) {setError('Ngày kết quả không được trước ngày nộp.');return}
    pending.current=true;setBusy(true);setError('')
    try {
      const {data}=await api.patch(`${dangKyApi(hoSoId)}/${row.id}/ghi-nhan`,{
        chi_trang_thai:true,phien_ban_cap_nhat:row.phien_ban_cap_nhat,trang_thai_hien_tai:row.trang_thai,trang_thai:next,
        ...(preparing || submitted!==originalSubmission ? {ngay_nop:`${submission.toISOString().slice(0,19)}+00:00`} : {}),
        ...(result ? {ngay_ket_qua:`${result.toISOString().slice(0,19)}+00:00`} : {}),
      })
      onSaved(data.message)
    } catch(failure) {setError(loiDangKy(failure));setBlocked(failure.response?.status!==422)}
    finally {pending.current=false;setBusy(false)}
  }
  if(correction && !editing)return <button type="button" className="btn btn-outline-primary btn-sm" onClick={()=>setEditing(true)}>Chỉnh sửa</button>
  return <form className="b04-status-form" onSubmit={save}>
    <fieldset disabled={busy || blocked}>
      <label className="visually-hidden" htmlFor={id}>Trạng thái trường {row.thu_tu_uu_tien || row.id}</label>
      <select id={id} className="form-select form-select-sm" value={next} onChange={event=>{setNext(event.target.value);setResultDate('');setError('')}}>{Object.entries(statuses).map(([value,label])=><option key={value} value={value} disabled={value!==current && !allowed.includes(value)}>{label}</option>)}</select>
      {(correction || preparing && next==='DA_NOP') && <DateFields id={`${id}-submission`} kind="submission" label="Ngày nộp thực tế" value={submitted} onChange={setSubmitted}/>}
      {hasResult && <DateFields id={`${id}-result`} kind="result" label={next==='DAU'?'Ngày đậu':'Ngày trượt'} value={resultDate} onChange={setResultDate}/>}
      <button className="btn btn-primary btn-sm" disabled={!allowed.includes(next) || !changed}>{busy?'Đang lưu…':'Cập nhật'}</button>
      {correction && <button type="button" className="btn btn-link btn-sm" onClick={cancel}>Hủy</button>}
    </fieldset>
    {current==='CHUAN_BI' && !ready && <small>Cần hoàn thành Bước 03.</small>}
    {error && <p className="text-danger mt-2" role="alert">{error}</p>}
    {blocked && <button type="button" className="btn btn-outline-primary btn-sm" onClick={onReload}>Tải lại danh sách</button>}
  </form>
}

function DateFields({id,kind,label,value,onChange}) {
  const [date='',time='']=value.split('T')
  return <div className="b04-date-input" data-date-field={kind}><label htmlFor={`${id}-date`}>{label}</label><input id={`${id}-date`} type="date" required className="form-control form-control-sm" value={date} onChange={event=>onChange(`${event.target.value}T${time}`)}/><label htmlFor={`${id}-time`}>Giờ thực tế</label><input id={`${id}-time`} type="time" step="1" required className="form-control form-control-sm" value={time} onChange={event=>onChange(`${date}T${event.target.value.length===5?event.target.value+':00':event.target.value}`)}/><small className="text-muted">Ngày giờ theo thiết bị</small></div>
}
