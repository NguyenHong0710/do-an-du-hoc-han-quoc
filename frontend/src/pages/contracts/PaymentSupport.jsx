import { useEffect, useState } from 'react'
import api from '../../api/client.js'

const states = { MOI: 'Mới tiếp nhận', DANG_XU_LY: 'Đang xử lý', DA_GIAI_QUYET: 'Đã giải quyết' }
const failure = e => Object.values(e.response?.data?.errors || {}).flat().join(' ') || e.response?.data?.message || 'Không tải được hỗ trợ. Hãy tải lại.'

export default function PaymentSupport({ base, role, notices, writable }) {
  const [open, setOpen] = useState(false), [rows, setRows] = useState(null), [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0), [error, setError] = useState(''), [busy, setBusy] = useState(false)
  useEffect(() => {
    if (!open) return
    const controller = new AbortController()
    api.get(`${base}/ho-tro`, { params: { page }, signal: controller.signal }).then(r => { setRows(r.data.data); setError('') })
      .catch(e => { if (!controller.signal.aborted) { setRows(null); setError(failure(e)) } })
    return () => controller.abort()
  }, [base, open, page, revision])
  async function submit(event, item) {
    event.preventDefault(); if (busy) return
    const form = event.currentTarget, data = new FormData(form)
    setBusy(true); setError('')
    try {
      await api.post(`${base}/ho-tro${item ? `/${item.id}` : ''}`, item
        ? { phien_ban: item.phien_ban, trang_thai: data.get('state'), noi_dung: data.get('message') }
        : { thong_bao_id: Number(data.get('notice')), tham_chieu: data.get('reference'), noi_dung: data.get('message') })
      form.reset(); setRevision(v => v + 1); window.dispatchEvent(new Event('hp:notifications-changed'))
    } catch (e) { setError(failure(e)); setRevision(v => v + 1) }
    finally { setBusy(false) }
  }
  return <details className="hp-contract-card" onToggle={e => setOpen(e.currentTarget.open)}><summary>Hỗ trợ thanh toán</summary>
    <p>Đã chuyển khoản nhưng chưa được ghi nhận? Gửi mã tham chiếu và mô tả để Admin kiểm tra. Yêu cầu hỗ trợ không xác nhận đã thu. Không chuyển thêm tiền trong lúc chờ kiểm tra.</p>
    <p>Chỉ gửi mã tra soát và thông tin cần thiết; không gửi mật khẩu hoặc OTP. Nội dung và kết quả hiển thị cho học viên, nhân viên phụ trách và Admin.</p>
    <button type="button" className="btn btn-link" onClick={() => setRevision(v => v + 1)}>Tải lại hỗ trợ</button>
    {error && <p role="alert">{error}</p>}
    {writable && notices.length > 0 && <form onSubmit={e => submit(e)}><fieldset disabled={busy} className="hp-contract-form">
      <label>Đợt cần hỗ trợ<select name="notice" className="form-select">{notices.map(n => <option value={n.id} key={n.id}>Đợt {n.dot} · {n.ma_thanh_toan}</option>)}</select></label>
      <label>Mã giao dịch / tham chiếu ngân hàng<input name="reference" className="form-control" required minLength={3} maxLength={120} /></label>
      <label>Nội dung cần hỗ trợ<textarea name="message" className="form-control" required minLength={10} maxLength={2000} /></label>
      <button className="btn btn-primary">Gửi yêu cầu hỗ trợ</button>
    </fieldset></form>}
    {!rows && !error && <p role="status">Đang tải yêu cầu…</p>}
    {rows?.data.length === 0 && <p>Chưa có yêu cầu hỗ trợ.</p>}
    {rows?.data.map(item => <article key={`${item.id}-${item.phien_ban}`} className="hp-contract-card"><h4>Yêu cầu #{item.id} · {states[item.trang_thai]}</h4>
      <p>{item.noi_dung}<br />Tham chiếu: {item.tham_chieu}</p>
      <ol>{item.lich_su.map(h => <li key={h.id}>{states[h.trang_thai]} · {h.noi_dung} · {h.created_at} UTC</li>)}</ol>
      {role === 'ADMIN' && writable && item.trang_thai !== 'DA_GIAI_QUYET' && <form onSubmit={e => submit(e, item)}><fieldset disabled={busy} className="hp-contract-form">
        <label>Trạng thái xử lý<select name="state" className="form-select"><option value="DANG_XU_LY">Đang xử lý</option><option value="DA_GIAI_QUYET">Đã giải quyết</option></select></label>
        <label>Kết quả gửi học viên<textarea name="message" className="form-control" required minLength={10} maxLength={2000} /></label><button className="btn btn-primary">Lưu kết quả hỗ trợ</button>
      </fieldset></form>}
    </article>)}
    {rows && <nav aria-label="Trang hỗ trợ"><button disabled={page === 1} onClick={() => { setRows(null); setPage(v => v - 1) }}>Trước</button> {rows.current_page}/{rows.last_page} <button disabled={page >= rows.last_page} onClick={() => { setRows(null); setPage(v => v + 1) }}>Sau</button></nav>}
  </details>
}
