import { useRef, useState } from 'react'
import api from '../../api/client.js'
import { loiDangKy, thoiDiem } from '../registrations/dangKyTruong.js'
import { giayToApi } from './giayTo.js'

const groups = { DAT: 'Đã đạt', CHUA_NOP: 'Chưa nộp', CHO_KIEM_TRA: 'Chờ kiểm tra', CAN_BO_SUNG: 'Cần bổ sung', MIEN: 'Được miễn', CAN_KIEM_TRA: 'Dữ liệu cần kiểm tra' }
const states = { HOAN_TAT: 'Đã hoàn tất rà soát giấy tờ bắt buộc.', TOAN_BO_MIEN: 'Đã rà soát — toàn bộ giấy tờ được miễn.',
  XAC_NHAN_CU: 'Xác nhận danh sách theo nghiệp vụ cũ — cần rà soát lại.', CAN_RA_SOAT_LAI: 'Giấy tờ đã thay đổi — cần rà soát lại.', CHUA_HOAN_TAT: 'Chưa hoàn tất rà soát giấy tờ.' }

export default function XacNhanDanhSach({ hoSoId, review, onSaved, onReload, onSelect, compact = false }) {
  const [accepted, setAccepted] = useState(false)
  const [busy, setBusy] = useState(false)
  const [blocked, setBlocked] = useState(false)
  const [error, setError] = useState('')
  const pending = useRef(false)
  async function confirm(event) {
    event.preventDefault()
    if (pending.current || blocked || !accepted || !review.can_xac_nhan) return
    pending.current = true; setBusy(true); setError('')
    try {
      const { data } = await api.post(`${giayToApi(hoSoId)}/xac-nhan-danh-sach`, { ma_ra_soat: review.ma_ra_soat, da_ra_soat: true })
      onSaved(data.message)
    } catch (failure) {
      setError(loiDangKy(failure))
      setBlocked(failure.response?.status !== 422)
    } finally { pending.current = false; setBusy(false) }
  }
  const outstanding = review.items?.filter(item => !['DAT', 'MIEN'].includes(item.nhom)) ?? []
  const statistics = <ul className="d-flex flex-wrap gap-4">{Object.entries(groups).map(([key, label]) => <li key={key}>{label}: {review.thong_ke[key]}</li>)}</ul>
  const explanation = <p>Chỉ hoàn tất khi mọi giấy tờ bắt buộc đã được duyệt đạt. Việc nhận bản giấy và checklist của từng trường được theo dõi riêng.</p>
  return <section className={`dk-subpanel mb-3 ${compact ? 'dossier-review' : ''}`} aria-label="Rà soát giấy tờ">
    <h3>Rà soát giấy tờ</h3>
    <p>{review.tong_so} mục · {review.so_ap_dung} bắt buộc · {review.so_chua_dat} chưa đạt</p>
    {!compact && statistics}
    <p role="status">{states[review.trang_thai_ra_soat]}{review.da_xac_nhan && ` (${thoiDiem(review.xac_nhan_luc)})`}</p>
    {review.toan_bo_mien && !review.da_xac_nhan && <p>Toàn bộ giấy tờ được miễn hợp lệ; xác nhận chỉ ghi nhận việc rà soát các mục miễn.</p>}
    {!compact && explanation}
    {review.items && <details><summary>Rà soát toàn bộ {review.tong_so} mục</summary>
      {compact && <>{statistics}{explanation}</>}
      <div className="table-responsive"><table className="table"><thead><tr><th>Giấy tờ</th><th>Kết quả</th><th>Chi tiết</th><th>Thao tác</th></tr></thead>
        <tbody>{review.items.map(item => <tr key={item.id}><td>{item.ten_loai}</td><td>{groups[item.nhom]}</td><td>{item.ly_do}</td>
          <td><button type="button" className="btn btn-link" onClick={() => onSelect?.(item.id)}>Xem giấy tờ {item.ten_loai}</button></td></tr>)}</tbody></table></div>
      {outstanding.length > 0 && <div className="alert alert-warning"><strong>Chưa thể hoàn tất. Những giấy tờ cần xử lý:</strong><ul>{outstanding.map(item => <li key={item.id}>{item.ten_loai} — {groups[item.nhom]}: {item.ly_do}</li>)}</ul></div>}
      {!review.da_xac_nhan && <form onSubmit={confirm}><fieldset disabled={busy || blocked || !review.can_xac_nhan}>
        <label className="d-block mb-2"><input type="checkbox" required checked={accepted} onChange={(event) => setAccepted(event.target.checked)} /> Tôi đã kiểm tra toàn bộ giấy tờ bắt buộc và các mục được miễn.</label>
        <button type="submit" className="btn btn-primary" disabled={!accepted}>{busy ? 'Đang xác nhận…' : 'Xác nhận hoàn tất rà soát'}</button>
      </fieldset></form>}
    </details>}
    {!review.du_lieu_hop_le && <p className="text-warning-emphasis">Danh sách trống hoặc dữ liệu chưa hợp lệ; cần rà soát trước khi xác nhận.</p>}
    {error && <p className="alert alert-danger" role="alert">{error}</p>}
    {blocked && <p>Hãy tải lại để kiểm tra kết quả và rà soát danh sách mới trước khi thao tác tiếp. <button type="button" className="btn btn-link" onClick={onReload}>Tải lại danh sách</button></p>}
  </section>
}
