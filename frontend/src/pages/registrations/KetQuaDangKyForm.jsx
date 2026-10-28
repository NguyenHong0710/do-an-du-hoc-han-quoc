import { useRef, useState } from 'react'
import api from '../../api/client.js'
import { dangKyApi, loiDangKy, trangThaiDangKy } from './dangKyTruong.js'
import { AdmissionNotice } from './ProgramIdentity.jsx'
import { outsideAdmissionSchedule } from './programPresentation.js'

export default function KetQuaDangKyForm({ hoSoId, item, onSaved, workflow = false }) {
  const preparing = item.trang_thai === 'CHUAN_BI'
  const submissionOnly = workflow && preparing
  const [next, setNext] = useState(submissionOnly ? 'DA_NOP' : '')
  const [reason, setReason] = useState('')
  const [scheduleConfirmed, setScheduleConfirmed] = useState(false)
  const [scheduleChanged, setScheduleChanged] = useState(false)
  const outside = outsideAdmissionSchedule(item.chuong_trinh.lich_tuyen_sinh) || scheduleChanged
  const [date, setDate] = useState('')
  const [submittedAt, setSubmittedAt] = useState('')
  const [content, setContent] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [stale, setStale] = useState(false)
  const submitting = useRef(false)
  const options = preparing ? ['DA_NOP', 'CHO_PHONG_VAN', 'DAU', 'TRUOT'] : item.trang_thai === 'DA_NOP' ? ['CHO_PHONG_VAN', 'DAU', 'TRUOT'] : ['DAU', 'TRUOT']
  async function save(event) {
    event.preventDefault()
    if (submitting.current || stale || !next) return
    if (preparing && !submittedAt) { setError('Cần biết ngày giờ nộp thực tế. Hãy xác minh trước khi cập nhật; không dùng ngày ước đoán.'); return }
    if (preparing && outside && (!scheduleConfirmed || !reason.trim())) { setError('Cần xác nhận nộp ngoài lịch và nhập lý do.'); return }
    if (['DAU', 'TRUOT'].includes(next) && !content.trim()) { setError('Vui lòng nhập nội dung kết quả.'); return }
    const instant = next === 'DA_NOP' ? null : new Date(date)
    const submission = preparing ? new Date(submittedAt) : null
    if ((instant && Number.isNaN(instant.getTime())) || (submission && Number.isNaN(submission.getTime()))) { setError('Ngày giờ không hợp lệ.'); return }
    if (!window.confirm(`Ghi nhận “${trangThaiDangKy[next]}” cho ${item.chuong_trinh.ten_chuong_trinh}? Kết quả đã ghi nhận không được sửa qua thao tác này.`)) return
    submitting.current = true; setBusy(true); setError('')
    const timestamp = instant ? `${instant.toISOString().slice(0, 19)}+00:00` : null
    try {
      const { data } = await api.patch(`${dangKyApi(hoSoId)}/${item.id}/ghi-nhan`, {
        phien_ban_cap_nhat: item.phien_ban_cap_nhat,
        trang_thai_hien_tai: item.trang_thai, trang_thai: next,
        ...(submission && reason.trim() ? { ly_do: reason.trim() } : {}),
        ...(submission && outside ? { xac_nhan_ngoai_lich: scheduleConfirmed } : {}),
        ...(submission ? { ngay_nop: `${submission.toISOString().slice(0, 19)}+00:00` } : {}),
        ...(next === 'DA_NOP' ? {} : next === 'CHO_PHONG_VAN' ? { ngay_phong_van: timestamp } : { ngay_ket_qua: timestamp, noi_dung_ket_qua: content.trim() }),
      })
      onSaved(data.message)
    } catch (failure) { setError(loiDangKy(failure)); if (failure.response?.data?.errors?.xac_nhan_ngoai_lich) { setScheduleChanged(true); setScheduleConfirmed(false) } setStale(!failure.response || failure.response.status >= 500 || [401,403,404].includes(failure.response.status) || failure.response.data?.message?.includes('Đăng ký đã thay đổi')) }
    finally { submitting.current = false; setBusy(false) }
  }
  return <form onSubmit={save} className="dk-subpanel mt-3">
    <h3 className="h5">{workflow ? preparing ? 'Ghi nhận nộp hồ sơ' : 'Theo dõi hồ sơ' : 'Cập nhật thông tin'}</h3>
    {error && <p className="alert alert-danger" role="alert">{error}</p>}
    {stale && <p>Hãy tải lại danh sách trước khi thao tác tiếp.</p>}
    <fieldset disabled={busy || stale}>
      {preparing && <><label htmlFor="dk-submitted-at" className="form-label">Ngày giờ thực tế đã nộp hồ sơ cho trường * (múi giờ thiết bị)</label><input id="dk-submitted-at" type="datetime-local" required className="form-control" value={submittedAt} onChange={(event) => setSubmittedAt(event.target.value)} /><p className="small text-muted">Chỉ ghi nhận khi đã nộp thực tế. Chưa biết ngày nộp: xác minh trước, không điền ngày ước đoán.</p></>}
      {preparing && <><AdmissionNotice schedule={item.chuong_trinh.lich_tuyen_sinh} outside={outside} confirmed={scheduleConfirmed} onConfirm={setScheduleConfirmed}/><label className="form-label d-block">{outside ? 'Lý do ghi nhận nộp ngoài lịch * (nội bộ)' : 'Lý do nộp khác thứ tự đăng ký (nếu có)'}<textarea className="form-control" required={outside} maxLength={4000} rows={2} value={reason} onChange={e=>setReason(e.target.value)}/><small>Bắt buộc khi xác nhận nộp ngoài lịch hoặc còn lựa chọn đã duyệt đứng trước chưa nộp. Thứ tự của học viên không thay đổi.</small></label></>}
      {!submissionOnly && <><label htmlFor="dk-result-status" className="form-label">Thông tin cần ghi nhận *</label>
      <select id="dk-result-status" className="form-select mb-3" required value={next} onChange={(event) => { setNext(event.target.value); setDate(''); setContent('') }}><option value="">Chọn trạng thái</option>{options.map((value) => <option key={value} value={value}>{trangThaiDangKy[value]}</option>)}</select></>}
      {next && <>{next !== 'DA_NOP' && <><label htmlFor="dk-result-date" className="form-label">{next === 'CHO_PHONG_VAN' ? 'Lịch phỏng vấn' : 'Ngày kết quả'} * (múi giờ thiết bị)</label><input id="dk-result-date" type="datetime-local" required className="form-control mb-3" value={date} onChange={(event) => setDate(event.target.value)} /></>}
        {['DAU', 'TRUOT'].includes(next) && <><label htmlFor="dk-result-content" className="form-label">Nội dung kết quả * — học sinh được xem</label><textarea id="dk-result-content" required rows={3} maxLength={4000} className="form-control mb-3" value={content} onChange={(event) => setContent(event.target.value)} /><p className="small text-muted">Chỉ nhập thông tin kết quả dành cho học sinh; không nhập ghi chú nội bộ.</p></>}
        <button className="btn btn-primary">{busy ? 'Đang lưu…' : submissionOnly ? 'Xác nhận đã nộp thực tế' : 'Lưu thông tin'}</button></>}
    </fieldset>
  </form>
}
