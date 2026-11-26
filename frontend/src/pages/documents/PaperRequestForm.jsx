import { useRef, useState } from 'react'
import api from '../../api/client.js'
import { giayToApi } from './giayTo.js'
import { loiDangKy } from '../registrations/dangKyTruong.js'

export default function PaperRequestForm({ hoSoId, doc, onSaved, controls }) {
  const [count, setCount] = useState(doc.tiep_nhan?.so_ban_can_nop ?? '')
  const [guide, setGuide] = useState(doc.tiep_nhan?.huong_dan_nop ?? '')
  const [busy, setBusy] = useState(false), [error, setError] = useState('')
  const pending = useRef(false)
  const example = ['HOC_BA', 'HOC_BA_THPT'].includes(doc.loai_giay_to?.ma_loai) ? 'Cần bảng điểm Đại học' : ['BANG_TOT_NGHIEP', 'BANG_TOT_NGHIEP_THPT'].includes(doc.loai_giay_to?.ma_loai) ? 'Cần bằng tốt nghiệp Đại học' : 'Bản gốc hoặc bản sao công chứng'
  async function save(event) {
    event.preventDefault()
    if (pending.current || controls.stale) return
    pending.current = true; setBusy(true); controls.setBusy(true); setError('')
    try {
      const { data } = await api.post(`${giayToApi(hoSoId)}/${doc.id}/yeu-cau-ban-giay`, {
        phien_ban_cap_nhat: doc.phien_ban_cap_nhat, so_ban_can_nop: Number(count), huong_dan_nop: guide.trim(),
      })
      onSaved(data.message)
    } catch (failure) {
      setError(loiDangKy(failure))
      if (failure.response?.status !== 422) controls.blockWrites()
    } finally { pending.current = false; setBusy(false); controls.setBusy(false) }
  }
  return <form onSubmit={save}><fieldset disabled={busy || controls.stale}>
    <p>File scan đã được duyệt. Chỉ gửi yêu cầu bản giấy khi lưu.</p>
    <label htmlFor="paper-required">Số lượng bản giấy cần nộp</label>
    <input id="paper-required" className="form-control" type="number" min="1" max="10000" step="1" required value={count} onChange={event => setCount(event.target.value)} />
    <label className="mt-3" htmlFor="paper-guidance">Ghi chú hướng dẫn</label>
    <textarea id="paper-guidance" className="form-control" rows={3} maxLength={4000} placeholder={"Ví dụ: " + example} value={guide} onChange={event => setGuide(event.target.value)} />
    <p className="small text-muted mt-2">Ghi chú chỉ áp dụng cho giấy tờ này, dùng để yêu cầu bổ sung hoặc thay thế. Nhân viên vẫn phải xác nhận đã nhận đủ bản giấy hợp lệ.</p>
    <button className="btn btn-primary mt-2" type="submit">{busy ? 'Đang gửi…' : 'Lưu và gửi yêu cầu'}</button>
  </fieldset>{error && <p className="alert alert-danger mt-3" role="alert">{error}</p>}</form>
}
