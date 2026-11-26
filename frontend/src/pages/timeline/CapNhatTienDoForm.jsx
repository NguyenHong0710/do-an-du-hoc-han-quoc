import { useRef, useState } from 'react'
import api from '../../api/client.js'
import { apiDate, localDate, states, timelineError } from './tienDo.js'

export default function CapNhatTienDoForm({ compactStamp = false, hoSoId, node, onSaved, onClose, onReload, onBusyChange, onRequireReload }) {
  const [values, setValues] = useState({ trang_thai: node.trang_thai_hieu_luc, ngay_bat_dau: localDate(node.ngay_bat_dau), ngay_hoan_thanh: localDate(node.ngay_hoan_thanh), ghi_chu: node.ghi_chu || '', noi_dung_cong_khai: node.noi_dung_cong_khai || '', ly_do_khong_ap_dung: node.quy_trinh_buoc03 ? '' : node.ly_do_khong_ap_dung || '', ly_do_thay_doi: '' })
  const [busy, setBusy] = useState(false)
  const [blocked, setBlocked] = useState(false)
  const [error, setError] = useState('')
  const submitting = useRef(false)
  const prefix = `tien-do-${node.id}`
  const changedDate = (node.ngay_bat_dau && values.ngay_bat_dau !== localDate(node.ngay_bat_dau)) || (node.ngay_hoan_thanh && values.ngay_hoan_thanh !== localDate(node.ngay_hoan_thanh))
  const reasonRequired = node.can_ra_soat_lai || changedDate || (node.trang_thai_hieu_luc === 'COMPLETED' && values.trang_thai !== 'COMPLETED') || (node.trang_thai_hieu_luc !== 'NOT_STARTED' && values.trang_thai === 'NOT_STARTED') || (node.trang_thai_hieu_luc === 'NOT_APPLICABLE' && values.trang_thai !== 'NOT_APPLICABLE')
  function change(name, value) {
    setValues((old) => ({ ...old, [name]: value, ...(name === 'trang_thai' && value !== 'COMPLETED' ? { ngay_hoan_thanh: '' } : {}), ...(name === 'trang_thai' && value !== 'NOT_APPLICABLE' ? { ly_do_khong_ap_dung: '' } : {}) }))
  }
  async function save(event) {
    event.preventDefault()
    if (submitting.current || blocked) return
    submitting.current = true; setBusy(true); onBusyChange?.(true); setError('')
    try {
      const payload = { ...values, phien_ban: node.phien_ban, ngay_bat_dau: apiDate(values.ngay_bat_dau), ngay_hoan_thanh: apiDate(values.ngay_hoan_thanh) }
      for (const field of ['ghi_chu', 'noi_dung_cong_khai', 'ly_do_khong_ap_dung', 'ly_do_thay_doi']) payload[field] = payload[field].trim() || null
      const { data } = await api.patch(`/ho-so-du-hoc/${hoSoId}/tien-do/${node.id}`, payload)
      onSaved(data.message)
    } catch (failure) {
      setError(timelineError(failure)); setBlocked(failure.response?.status !== 422)
      if (failure.response?.status !== 422) onRequireReload?.()
    } finally { submitting.current = false; setBusy(false); onBusyChange?.(false) }
  }
  return <form className="timeline-form" onSubmit={save}>
    <h4>Cập nhật {node.ten_giai_doan}</h4>
    <p className="small text-muted">Nhập ngày giờ thực tế theo múi giờ thiết bị. Hệ thống không tự điền ngày thực hiện. Lịch/kết quả trường và giấy tờ vẫn quản lý ở mục riêng.</p>
    {error && <div className="alert alert-danger" role="alert">{error}</div>}
    <fieldset disabled={busy || blocked}>
      <label htmlFor={`${prefix}-status`} className="form-label">Trạng thái</label><select id={`${prefix}-status`} className="form-select" value={values.trang_thai} onChange={(event) => change('trang_thai', event.target.value)}>{Object.entries(states).filter(([key]) => key !== 'NOT_APPLICABLE' || (!node.quy_trinh_buoc03 && !['NHAN_VISA', 'XUAT_CANH'].includes(node.ma_giai_doan))).filter(([key]) => !compactStamp || ['NOT_STARTED','PROCESSING','COMPLETED'].includes(key) || key === values.trang_thai).map(([key, label]) => <option key={key} value={key}>{compactStamp ? ({NOT_STARTED: 'Chưa bắt đầu', PROCESSING: 'Đang xử lý', COMPLETED: 'Đã có kết quả hợp lệ'}[key] || label) : label}</option>)}</select>
      <div className="timeline-form-dates"><div><label htmlFor={`${prefix}-start`} className="form-label">{['XIN_TEM_VANG','XIN_TEM_TIM'].includes(node.ma_giai_doan) ? (compactStamp ? 'Ngày nộp' : 'Ngày xin tem') : 'Ngày bắt đầu thực tế'}{['PROCESSING', 'COMPLETED'].includes(values.trang_thai) ? ' *' : ''}</label><input id={`${prefix}-start`} type="datetime-local" step="1" className="form-control" value={values.ngay_bat_dau} required={['PROCESSING', 'COMPLETED'].includes(values.trang_thai)} onChange={(event) => change('ngay_bat_dau', event.target.value)} /></div>
        {values.trang_thai === 'COMPLETED' && <div><label htmlFor={`${prefix}-end`} className="form-label">{compactStamp ? 'Ngày có kết quả *' : 'Ngày hoàn thành thực tế *'}</label><input id={`${prefix}-end`} type="datetime-local" step="1" className="form-control" value={values.ngay_hoan_thanh} required onChange={(event) => change('ngay_hoan_thanh', event.target.value)} /></div>}
      </div>
      <label htmlFor={`${prefix}-public`} className="form-label mt-3">{values.trang_thai === 'NEEDS_SUPPLEMENT' ? 'Nội dung cần bổ sung cho học sinh *' : 'Nội dung học sinh được xem'}</label><textarea id={`${prefix}-public`} className="form-control" rows="2" maxLength="4000" required={values.trang_thai === 'NEEDS_SUPPLEMENT'} value={values.noi_dung_cong_khai} onChange={(event) => change('noi_dung_cong_khai', event.target.value)} />
      <label htmlFor={`${prefix}-note`} className="form-label mt-3">Ghi chú nội bộ</label><textarea id={`${prefix}-note`} className="form-control" rows="2" maxLength="4000" value={values.ghi_chu} onChange={(event) => change('ghi_chu', event.target.value)} />
      {values.trang_thai === 'NOT_APPLICABLE' && <><label htmlFor={`${prefix}-exempt`} className="form-label mt-3">Lý do không áp dụng (nội bộ) *</label><textarea id={`${prefix}-exempt`} className="form-control" rows="2" maxLength="4000" required value={values.ly_do_khong_ap_dung} onChange={(event) => change('ly_do_khong_ap_dung', event.target.value)} /></>}
      <label htmlFor={`${prefix}-reason`} className="form-label mt-3">Lý do thay đổi / mở lại (nội bộ){reasonRequired ? ' *' : ''}</label><textarea id={`${prefix}-reason`} className="form-control" rows="2" maxLength="4000" required={Boolean(reasonRequired)} value={values.ly_do_thay_doi} onChange={(event) => change('ly_do_thay_doi', event.target.value)} />
      {node.trang_thai_hieu_luc === 'COMPLETED' && values.trang_thai !== 'COMPLETED' && <p className="small mt-2">Ngày hoàn thành hiện hành sẽ để trống; mốc hoàn thành cũ được giữ trong lịch sử.</p>}
    </fieldset>
    <div className="timeline-actions mt-3"><button className="btn btn-primary" disabled={busy || blocked}>{busy ? 'Đang lưu…' : 'Lưu tiến độ'}</button><button type="button" className="btn btn-outline-secondary" disabled={busy} onClick={onClose}>Đóng form</button>{blocked && <button type="button" className="btn btn-outline-primary" onClick={onReload}>Tải lại tiến độ</button>}</div>
  </form>
}
