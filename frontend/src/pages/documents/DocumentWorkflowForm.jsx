import { useRef, useState } from 'react'
import api from '../../api/client.js'
import { giayToApi } from './giayTo.js'
import { canTranslate, translationStates } from './translation.js'
import { loiDangKy } from '../registrations/dangKyTruong.js'

export default function DocumentWorkflowForm({ hoSoId, doc, initialMode = '', onSaved, controls }) {
  const [mode, setMode] = useState(initialMode), [count, setCount] = useState(doc.so_ban_da_nhan ?? ''), [valid, setValid] = useState(doc.ban_giay_hop_le === true)
  const [state, setState] = useState('PROCESSING'), [reason, setReason] = useState(''), [note, setNote] = useState('')
  const [busy, setBusy] = useState(false), [error, setError] = useState(''), [blocked, setBlocked] = useState(false)
  const submitting = useRef(false), prefix = `b03-${doc.id}`
  const paperReady = doc.du_ban && doc.so_ban_can_nop > 0 && doc.ban_giay_hop_le === true
  const actions = [...(doc.da_yeu_cau_ban_giay && doc.scan_da_duyet ? [['NHAN_BAN','Tiếp nhận bản giấy']] : []), ...((doc.can_dich_thuat || doc.can_cong_chung) ? [['DICH_CONG_CHUNG','Dịch thuật công chứng']] : [])]
  async function save(event) {
    event.preventDefault(); if (submitting.current || blocked || controls.stale) return
    submitting.current = true; setBusy(true); controls.setBusy(true); setError('')
    const payload = { thao_tac: mode, phien_ban_cap_nhat: doc.phien_ban_cap_nhat, noi_dung: reason.trim(), ghi_chu_noi_bo: note.trim() || null,
      ...(mode === 'NHAN_BAN' ? { so_ban_da_nhan: Number(count), ban_giay_hop_le: valid } : { trang_thai: state }) }
    try { const { data } = await api.patch(`${giayToApi(hoSoId)}/${doc.id}/buoc-03`, payload); onSaved(data.message) }
    catch (failure) { setError(loiDangKy(failure)); setBlocked(failure.response?.status !== 422); if (failure.response?.status !== 422) controls.blockWrites() }
    finally { submitting.current = false; setBusy(false); controls.setBusy(false) }
  }
  return <div className="b03-editor">
    <div className="b03-file-actions" aria-label="Tiếp nhận và xử lý tại HP">{actions.map(([key,label]) => <button key={key} type="button" className="btn btn-outline-primary btn-sm" aria-pressed={mode === key} disabled={busy || blocked || controls.stale || (key !== 'NHAN_BAN' && !canTranslate(doc))} onClick={() => controls.guard(() => { setMode(key); setError(''); setReason(''); setNote(''); setState('PROCESSING') })}>{label}</button>)}</div>
    {!paperReady && (doc.can_dich_thuat || doc.can_cong_chung) && <p className="small text-muted">HP chỉ bắt đầu xử lý khi nhận đủ bản giấy và xác nhận bản gốc/bản sao công chứng hợp lệ.</p>}
    {actions.some(([key]) => key === mode) && <form onSubmit={save}><fieldset disabled={busy || blocked || controls.stale}>
      {mode === 'NHAN_BAN' ? <>
        <p>Yêu cầu: {doc.so_ban_can_nop ?? 'Chưa xác nhận'} bản. {doc.huong_dan_nop}</p>
        <label htmlFor={`${prefix}-received`}>Tổng số bản đã nhận</label><input id={`${prefix}-received`} className="form-control" type="number" min="0" max="10000" step="1" required value={count} onChange={e => setCount(e.target.value)} />
        <label className="b03-check-option mt-3"><input type="checkbox" checked={valid} onChange={e => setValid(e.target.checked)} /> Đã kiểm tra bản giấy hợp lệ, đúng hướng dẫn (bản gốc/bản sao công chứng nếu yêu cầu).</label>
        <p className="small text-muted">Ghi tổng số đã nhận, không cộng lại các bản cũ. Không yêu cầu học viên nộp lại phần đã đủ.</p>
      </> : <><label htmlFor={`${prefix}-state`}>Trạng thái dịch thuật công chứng</label><select id={`${prefix}-state`} className="form-select" value={state} onChange={e => setState(e.target.value)}>{['NOT_STARTED','PROCESSING','COMPLETED'].map(key => <option key={key} value={key}>{translationStates[key]}</option>)}</select><p className="small text-muted">HP thực hiện công đoạn này. Chọn cập nhật riêng khi giấy tờ có ngoại lệ.</p></>}
      <label className="d-block mt-3" htmlFor={`${prefix}-reason`}>Nội dung xác nhận / lý do thay đổi *</label><textarea id={`${prefix}-reason`} className="form-control" required maxLength={4000} value={reason} onChange={e => setReason(e.target.value)} />
      <label className="d-block mt-3" htmlFor={`${prefix}-note`}>Ghi chú nội bộ</label><textarea id={`${prefix}-note`} className="form-control" maxLength={4000} value={note} onChange={e => setNote(e.target.value)} />
      <button type="submit" className="btn btn-primary mt-3" disabled={mode === 'NHAN_BAN' && doc.so_ban_can_nop == null}>{busy ? 'Đang lưu…' : 'Lưu xử lý'}</button>
    </fieldset></form>}
    {error && <p className="alert alert-danger mt-3" role="alert">{error}</p>}{blocked && <button type="button" className="btn btn-link" onClick={controls.reload}>Tải lại dữ liệu</button>}
  </div>
}
