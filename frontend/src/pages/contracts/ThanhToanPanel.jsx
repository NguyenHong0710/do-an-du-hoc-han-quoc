import { useEffect, useRef, useState } from 'react'
import QRCode from 'qrcode'
import api from '../../api/client.js'
import { useAuth } from '../../components/AuthContext.js'
import { watchHoSoSources } from '../../api/hoSoEvents.js'
import { createPaymentPoller } from './paymentPolling.js'
import TransactionFilters from './TransactionFilters.jsx'
import { paymentReasons } from './paymentLabels.js'
import DocumentIcon from '../documents/DocumentIcon.jsx'
import { money, PaymentOverview, PaymentHistory, paymentTone, stageTitles } from './ContractPresentation.jsx'
import './contract-workspace.css'

const states = { CHUA_DU_DIEU_KIEN: 'Chưa đủ điều kiện', CHO_LAP_THONG_BAO: 'Chờ Admin lập thông báo', CHO_THANH_TOAN: 'Chờ thanh toán', CAN_KIEM_TRA: 'Cần kiểm tra', DA_THANH_TOAN: 'Thanh toán thành công', DA_THAY_THE: 'Thông báo đã thay thế' }
const date = value => value ? new Date(value.includes('T') ? value : `${value.replace(' ', 'T')}Z`).toLocaleString('vi-VN') : '—'
const errorText = e => Object.values(e.response?.data?.errors || {}).flat().join(' ') || e.response?.data?.message || 'Không xác định được kết quả. Hãy tải lại để kiểm tra.'

export default function ThanhToanPanel({ hoSoId, children, embedded = false }) {
  const { user } = useAuth()
  return <PaymentPanel key={`${hoSoId}-${user.role}`} hoSoId={hoSoId} role={user.role} embedded={embedded}>{children}</PaymentPanel>
}

function PaymentPanel({ hoSoId, role, children, embedded }) {
  const base = `/ho-so-du-hoc/${hoSoId}/thanh-toan`
  const [data, setData] = useState(null), [error, setError] = useState('')
  const [checkout, setCheckout] = useState(null), [qr, setQr] = useState(''), [processing, setProcessing] = useState(false)
  const generation = useRef(0)
  const poller = useRef(null), checkoutId = useRef(null)
  const confirmedFirstPayment = useRef(null)
  useEffect(() => () => { generation.current++ }, [])
  useEffect(() => {
    let publishingPaymentChange = false
    const current = createPaymentPoller({
      load: async signal => (await api.get(base, { signal })).data.data,
      onData: result => {
        setData(result); setError('')
        const first = result.items?.find(n => n.dot === 1 && n.trang_thai === 'DA_THANH_TOAN')
        const key = first ? result.hop_dong_id + '-' + first.id : null
        if (key && key !== confirmedFirstPayment.current) {
          confirmedFirstPayment.current = key
          // Other panels must refresh, but this poller already has the new payment snapshot.
          publishingPaymentChange = true
          try { window.dispatchEvent(new CustomEvent('ho-so:nguon-thay-doi', { detail: String(hoSoId) })) }
          finally { publishingPaymentChange = false }
        }
      },
      onError: e => {
        generation.current++; checkoutId.current = null
        setData(null); setCheckout(null); setProcessing(false); setError(errorText(e))
      },
      getCheckoutId: () => checkoutId.current,
    })
    poller.current = current
    const unwatch = watchHoSoSources(hoSoId, () => { if (!publishingPaymentChange) current.reload() }, { watchVisibility: false })
    return () => { unwatch(); current.stop(); poller.current = null }
  }, [base, hoSoId])
  function reload() { poller.current?.reload() }
  async function pay(notice) {
    const current = ++generation.current
    setProcessing(true); setError(''); setCheckout(null); setQr('')
    try {
      const response = await api.get(`${base}/${notice.id}/checkout`)
      const result = response.data.data
      const image = result.qr_text ? await QRCode.toDataURL(result.qr_text, { width: 280, margin: 2 }) : result.qr_url
      if (generation.current === current) {
        setCheckout(result); setQr(image); checkoutId.current = result.id; poller.current?.reschedule()
      }
    } catch (e) { if (generation.current === current) { setError(errorText(e)); reload() } }
    finally { if (generation.current === current) setProcessing(false) }
  }
  const latest = data?.items?.filter((n, index, list) => list.findIndex(x => x.dot === n.dot) === index) || []
  const active = data?.items?.find(n => n.id === checkout?.id)
  const latestDue = latest.find(n => n.dot === data?.dot_tiep)
  const due = data?.cac_dot?.find(n => n.dot === data.dot_tiep)
  const canPay = n => data?.enabled && data.cap_qr_moi !== false && !data.ly_do_chua_mo && n?.co_the_thanh_toan === true && n.trang_thai === 'CHO_THANH_TOAN' && !n.can_doi_soat
  return <div className="hp-finance-content"><PaymentOverview data={data}/>{children}<section className="hp-contract-card hp-payments" aria-label="Thanh toán hợp đồng">
    <header className="hp-contract-heading"><h3><DocumentIcon name="paper"/>Thanh toán hợp đồng</h3>{!embedded && <button type="button" className="btn btn-outline-primary" onClick={reload}><DocumentIcon name="refresh"/>Tải lại thanh toán</button>}</header>
    {error && <p className="alert alert-danger" role="alert">{error}</p>}
    {!data ? <p role="status">{error ? 'Không tải được thanh toán.' : 'Đang tải thanh toán…'}</p> : !data.san_sang ? <p>Thanh toán trực tuyến chưa được mở.</p> : <>
      {['simulation', 'sandbox'].includes(data.mode) && <p className="alert alert-warning">Môi trường thử nghiệm — không chuyển tiền thật. QR mô phỏng không phải lệnh chuyển khoản ngân hàng.</p>}
      {!data.enabled && <p className="alert alert-info">Thanh toán đang tắt trên môi trường này.</p>}
      <p className="hp-finance-muted">Khoản thu theo hợp đồng HP, không phải xác nhận đóng học phí cho trường.</p>
      {data.ly_do_chua_mo && <p role="status">{data.ly_do_chua_mo}</p>}
      <div className="hp-payment-stages">{[1, 2, 3].map(stage => {
        const notice = latest.find(n => n.dot === stage)
        const status = data.cac_dot?.find(n => n.dot === stage)
        const state = notice?.can_doi_soat ? 'CAN_KIEM_TRA' : status?.trang_thai || notice?.trang_thai || 'CHUA_DU_DIEU_KIEN'
        const receipt = data.khoan_thu?.find(item => item.dot === stage)
        const amount = notice?.usd ?? receipt?.usd
        const canIssue = stage === data.dot_tiep && role === 'ADMIN' && data.enabled && (due?.co_the_lap || due?.co_the_dieu_chinh)
        return <section key={stage} className={`hp-payment-stage is-${paymentTone(state)}`} aria-label={`Đợt ${stage} – ${stageTitles[stage - 1]}`}>
          <header><span className="hp-payment-stage-index">{String(stage).padStart(2,'0')}</span><h4>Đợt {stage}<small>{stageTitles[stage - 1]}</small></h4></header>
          <p className="hp-payment-amount">{amount == null ? '—' : money(amount)} <small>USD</small></p>
          <span className={`hp-finance-badge is-${paymentTone(state)}`}>{state === 'CAN_KIEM_TRA' ? 'Cần đối soát' : states[state] || (paymentTone(state) === 'red' ? 'Giao dịch lỗi' : state)}</span>
          <p className="hp-payment-condition">{stage === 1 ? 'Sau khi hợp đồng hoàn tất ký hai bên' : stage === 2 ? 'Sau Invoice của trường' : 'Sau khi học viên có visa Hàn Quốc'}</p>
          {notice ? <p className="hp-payment-vnd">{money(notice.vnd)} VNĐ <small>Đã chốt tỷ giá</small></p> : <p className="hp-payment-vnd hp-finance-muted">Chưa phát hành thông báo<small>Số tiền hiển thị theo thông báo được phát hành.</small></p>}
          {status?.ly_do && state !== 'DA_THANH_TOAN' && <p role="status" className="hp-payment-reason">{status.ly_do}</p>}
          {notice?.can_doi_soat && <p className="hp-payment-warning">Có giao dịch cần HP kiểm tra. Không chuyển thêm tiền.</p>}
          {notice?.trang_thai === 'CHO_THANH_TOAN' && (notice.co_the_thanh_toan === false || (data.enabled && data.cap_qr_moi === false)) && <p className="hp-payment-reason">Tạm ngừng cấp QR. Nếu đã chuyển tiền, chờ HP đối soát; không chuyển thêm.</p>}
          {notice?.cho_webhook && <p role="status" className="hp-payment-warning">Đang tìm webhook thất lạc. Không chuyển thêm tiền.</p>}
          <div className="hp-payment-stage-actions">
            {notice && canPay(notice) && <button type="button" className="btn btn-primary" disabled={processing} onClick={() => pay(notice)}>{processing ? 'Đang xử lý…' : role === 'STUDENT' ? 'Thanh toán ngay' : 'Xem hướng dẫn thanh toán'}</button>}
            {canIssue && <NoticeForm key={`${data.hop_dong_id}-${latestDue?.id || 0}`} base={base} data={data} latest={latestDue} onSaved={reload}/>}
          </div>
          {notice && <details className="hp-payment-detail"><summary>Chi tiết thanh toán</summary>
            <dl className="hp-finance-detail-grid"><div><dt>Tỷ giá bán USD/VNĐ Vietcombank</dt><dd>{money(notice.ty_gia)}</dd></div><div><dt>Nguồn tỷ giá</dt><dd>{notice.nguon_ty_gia || '—'}</dd></div><div><dt>Thời điểm chốt</dt><dd>{date(notice.chot_luc)}</dd></div><div><dt>Mã thanh toán</dt><dd><code>{notice.ma_thanh_toan}</code></dd></div></dl>
            <p className="hp-finance-muted">Số VNĐ làm tròn đến 1 đồng; từ 0,5 trở lên làm lên. Chỉ khoản được xác nhận mới giảm công nợ.</p>
            {role === 'ADMIN' && notice.ly_do_khoa_dieu_chinh && <p className="hp-finance-muted">Không thể điều chỉnh: {notice.ly_do_khoa_dieu_chinh}</p>}
            {role === 'ADMIN' && data.co_the_ghi && ['CHO_THANH_TOAN', 'CAN_KIEM_TRA'].includes(notice.trang_thai) && <MissingWebhook key={`${notice.id}-${notice.phien_ban_doi_soat}`} base={base} notice={notice} onSaved={reload}/>}
            {role === 'ADMIN' && !!notice.lich_su_doi_soat?.length && <details><summary>Lịch sử xử lý thông báo (50 mục gần nhất)</summary><ol>{notice.lich_su_doi_soat.map(event => <li key={event.id}>{date(event.created_at)} · Người thao tác #{event.nguoi_thuc_hien_id} · {event.noi_dung}<Evidence detail={event.chi_tiet}/></li>)}</ol></details>}
          </details>}
        </section>
      })}</div>
      {checkout && active && <section className="hp-payment-checkout" aria-label="QR thanh toán" aria-live="polite">
        {canPay(active) ? <>
          <p className="hp-payment-demo-notice" role="note">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M12 3 2 21h20L12 3Z M12 9v5 M12 17h.01"/></svg>
            <span><strong>Lưu ý:</strong> Chức năng thanh toán chỉ phục vụ đồ án tốt nghiệp, không mang tính thương mại. Vui lòng không quét mã QR hoặc chuyển tiền thực tế.</span>
          </p>
          <img src={qr} alt="QR thanh toán của đợt đang đến hạn" width="280" height="280" referrerPolicy="no-referrer" onError={() => setError('Không tải được QR. Không chuyển tiền khi chưa kiểm tra được thông tin.')} />
          <div><h4>{data.mode !== 'live' ? 'QR mô phỏng' : 'Quét VietQR'}</h4><p>{checkout.ngan_hang_nhan} · {checkout.tai_khoan_nhan}<br />{checkout.ten_nguoi_nhan}</p>
            <p>Số tiền: <strong>{money(checkout.vnd)} VNĐ</strong><br />Nội dung: <code>{checkout.ma_thanh_toan}</code></p>
            <CopyValue label="tài khoản" value={checkout.tai_khoan_nhan} /><CopyValue label="số tiền" value={checkout.vnd} /><CopyValue label="nội dung" value={checkout.ma_thanh_toan} />
            <p>{data.mode === 'live' ? 'Giữ nguyên số tiền và mã. Chỉ chuyển một lần.' : 'Chỉ mô phỏng giao dịch, không chuyển tiền thật.'} Website tự cập nhật sau khi nhận giao dịch hợp lệ.</p><p role="status">{data.mode === 'live' ? 'Đang chờ xác nhận từ ngân hàng…' : 'Đang chờ giao dịch thử nghiệm hợp lệ…'}</p></div>
        </> : <p role="status">{states[active.trang_thai]}{active.can_doi_soat ? ' · Có giao dịch cần kiểm tra. Không chuyển thêm tiền.' : ''}{active.trang_thai === 'CHO_THANH_TOAN' ? ' · QR tạm khóa. Vui lòng liên hệ HP kiểm tra.' : ''}</p>}
      </section>}
      <PaymentHistory receipts={data.khoan_thu}/>
      {data.items.some(n => n.trang_thai === 'DA_THAY_THE') && <details><summary>Thông báo cũ đã thay thế</summary><ul>{data.items.filter(n => n.trang_thai === 'DA_THAY_THE').map(n => <li key={n.id}>Đợt {n.dot}, lần {n.lan}: {money(n.vnd)} VNĐ · {n.ma_thanh_toan}. Không thanh toán theo mã này.</li>)}</ul></details>}
    </>}
  </section></div>
}

function CopyValue({ label, value }) {
  const [message, setMessage] = useState('')
  async function copy() {
    try { await navigator.clipboard.writeText(String(value)); setMessage(`Đã sao chép ${label}.`) }
    catch { setMessage('Không sao chép được. Hãy chọn và sao chép trực tiếp thông tin hiển thị.') }
  }
  return <span><button type="button" className="btn btn-outline-primary" onClick={copy}>Sao chép {label}</button>{message && <small role="status">{message}</small>} </span>
}

function NoticeForm({ base, data, latest, onSaved }) {
  const [quote, setQuote] = useState(null), [payload, setPayload] = useState(null), [error, setError] = useState(''), [busy, setBusy] = useState(false)
  const pending = useRef(false)
  async function preview(event) {
    event.preventDefault(); if (pending.current) return
    pending.current = true; setBusy(true); setError(''); setQuote(null)
    const form = new FormData(event.currentTarget)
    const p = { hop_dong_id: data.hop_dong_id, dot: data.dot_tiep, ty_gia: form.get('ty_gia'), nguon_ty_gia: form.get('nguon_ty_gia'),
      chot_luc: new Date(form.get('chot_luc')).toISOString().replace('.000Z', '+00:00'), thay_the_id: latest?.id || null, ly_do: form.get('ly_do') }
    try { const response = await api.post(`${base}/xem-truoc`, p); setPayload(p); setQuote(response.data.data) }
    catch (e) { setError(errorText(e)) }
    finally { pending.current = false; setBusy(false) }
  }
  async function send() {
    if (pending.current) return
    pending.current = true; setBusy(true); setError('')
    try {
      await api.post(`${base}/gui`, { ...payload, vnd_da_xem: quote.vnd, tai_khoan_da_xem: quote.tai_khoan_nhan })
      setQuote(null); onSaved(); window.dispatchEvent(new Event('hp:notifications-changed'))
    } catch (e) { setError(errorText(e)); setQuote(null); onSaved() }
    finally { pending.current = false; setBusy(false) }
  }
  return <details className="hp-contract-card"><summary>{latest ? 'Điều chỉnh thông báo chưa thu' : `Lập thông báo đợt ${data.dot_tiep}`}</summary>
    {error && <p role="alert" className="alert alert-danger">{error}</p>}
    <form onSubmit={preview} onChange={() => setQuote(null)}><fieldset disabled={busy} className="hp-contract-form">
      <label>Tỷ giá bán USD/VNĐ Vietcombank<input name="ty_gia" className="form-control" inputMode="decimal" pattern="[0-9]{1,10}([.][0-9]{1,6})?" required /></label>
      <label>Nguồn tham chiếu tỷ giá<input name="nguon_ty_gia" className="form-control" maxLength={2000} required /></label>
      <label>Thời điểm chốt tỷ giá (giờ trên thiết bị)<input type="datetime-local" name="chot_luc" className="form-control" required /></label>
      {latest && <label>Lý do điều chỉnh<textarea name="ly_do" className="form-control" maxLength={2000} required /></label>}
      <button className="btn btn-outline-primary">Xem trước số tiền</button>
    </fieldset></form>
    {quote && <div className="alert alert-info"><p>{quote.usd} USD × {quote.ty_gia} → <strong>{money(quote.vnd)} VNĐ</strong> (làm tròn đến 1 đồng, từ 0,5 làm lên).</p><p>Nhận tại {quote.tai_khoan_nhan} · {quote.ten_nguoi_nhan}</p><p>Sau khi gửi, tỷ giá và số VNĐ được cố định.</p><button type="button" className="btn btn-primary" disabled={busy} onClick={send}>Xác nhận gửi thông báo</button></div>}
  </details>
}

export function Reconciliation({ base, data, onSaved }) {
  const [filters, setFilters] = useState({})
  const [result, setResult] = useState(null), [page, setPage] = useState(1), [open, setOpen] = useState(false), [revision, setRevision] = useState(0)
  const [noticeMessage, setNoticeMessage] = useState('')
  const requestKey = `${base}-${page}-${revision}-${JSON.stringify(filters)}`
  const rows = result?.key === requestKey ? result.rows : null
  const error = result?.key === requestKey ? result.error : ''
  function saved(message = 'Đã cập nhật đối soát.') { setNoticeMessage(message); setRevision(v => v + 1); onSaved() }
  useEffect(() => {
    if (!open) return
    const refresh = () => { if (document.visibilityState === 'visible') setRevision(v => v + 1) }
    const timer = setInterval(refresh, 60000)
    window.addEventListener('focus', refresh)
    return () => { clearInterval(timer); window.removeEventListener('focus', refresh) }
  }, [open])
  useEffect(() => {
    if (!open) return
    const controller = new AbortController()
    api.get(`${base}/doi-soat`, { params: { ...filters, page }, signal: controller.signal })
      .then(r => { if (!controller.signal.aborted) setResult({ key: requestKey, rows: r.data.data, error: '' }) })
      .catch(e => { if (!controller.signal.aborted) setResult({ key: requestKey, rows: null, error: errorText(e) }) })
    return () => controller.abort()
  }, [base, open, page, requestKey, filters])
  return <details className="hp-contract-card" onToggle={e => setOpen(e.currentTarget.open)}><summary>Đối soát giao dịch (Admin)</summary>
    <p>Gồm giao dịch của hồ sơ này và giao dịch chưa xác định được hồ sơ. Khoản thiếu/dư cần đối chiếu và hoàn toàn bộ trước khi thanh toán lại. Chứng từ hoàn tiền được thực hiện ngoài website; hệ thống không tự chuyển tiền.</p>
    {error && <p role="alert">{error}</p>}
    {noticeMessage && <p role="status">{noticeMessage}</p>}
    <button type="button" className="btn btn-outline-primary" onClick={() => setRevision(v => v + 1)}>Tải lại đối soát</button>
    <TransactionFilters onApply={value => { setFilters(value); setPage(1) }} />
    {!rows && !error && <p role="status">Đang tải giao dịch…</p>}{rows?.data.length === 0 && <p>Không có giao dịch phù hợp.</p>}
    {rows?.data.map(tx => <article key={tx.id} className="hp-contract-card"><h4>SePay #{tx.provider_id} · {tx.da_hoan_toan_bo && tx.ly_do !== 'PROVIDER_ID_CONFLICT' ? 'Đã xác nhận hoàn toàn bộ' : tx.trang_thai === 'DA_GHI_NHAN' ? 'Đã ghi nhận' : 'Cần đối soát'}</h4>
      <p>{money(tx.vnd)} VNĐ · {tx.chieu} · {date(tx.giao_dich_luc)}<br />{tx.gateway} / {tx.tai_khoan}<br />Mã ngân hàng: {tx.bank_reference || 'Thiếu'}<br />Mã thanh toán: {tx.ma_thanh_toan || 'Không xác định'}</p>
      <p>{tx.thong_bao_thanh_toan_id ? 'Đã xác định thông báo liên quan' : 'Chưa xác định hồ sơ — kiểm tra trước khi gửi thông báo cho học viên hiện tại.'}</p>
      {tx.ly_do && <p>Lý do kiểm tra: {paymentReasons[tx.ly_do] || tx.ly_do}</p>}
      {data.co_the_ghi && <ReconciliationNote base={base} tx={tx} onSaved={saved} />}
      {data.co_the_ghi && tx.trang_thai === 'CAN_DOI_SOAT' && !tx.da_hoan_toan_bo &&
        <Resolution key={`${tx.id}-${tx.phien_ban}`} base={base} tx={tx} notices={data.items} onSaved={saved} />}
      {!!tx.lich_su?.length && <details><summary>Lịch sử đối soát</summary><ol>{tx.lich_su.map(event => <li key={event.id}>
        {date(event.created_at)} · {event.nguoi_thuc_hien_id ? `Người thao tác #${event.nguoi_thuc_hien_id}` : 'Hệ thống'} · {event.noi_dung}
        <Evidence detail={event.chi_tiet} />
      </li>)}</ol></details>}
    </article>)}
    {rows && <div><button type="button" className="btn btn-link" disabled={page <= 1} onClick={() => setPage(p => p - 1)}>Trước</button>Trang {rows.current_page}/{rows.last_page}<button type="button" className="btn btn-link" disabled={page >= rows.last_page} onClick={() => setPage(p => p + 1)}>Sau</button></div>}
  </details>
}

function ReconciliationNote({ base, tx, onSaved }) {
  const [message, setMessage] = useState(''), [busy, setBusy] = useState(false)
  async function submit(event) {
    event.preventDefault(); if (busy) return
    const form = event.currentTarget, data = new FormData(form), notify = data.has('notify')
    if (notify && !window.confirm('Gửi nội dung đối soát này cho học viên của hồ sơ đang mở?')) return
    setBusy(true); setMessage('')
    try { await api.post(`${base}/doi-soat/${tx.id}/ghi-chu`, { noi_dung: data.get('note'), thong_bao_hoc_vien: notify }); form.reset(); onSaved('Đã lưu vào Nhật ký hồ sơ.') }
    catch (e) { setMessage(errorText(e)) }
    finally { setBusy(false) }
  }
  return <form onSubmit={submit} className="hp-contract-form"><label>Nội dung đối soát<textarea name="note" className="form-control" required maxLength={2000} /></label><label><span><input type="checkbox" name="notify" disabled={!tx.thong_bao_thanh_toan_id} /> Thông báo cho học viên hồ sơ này</span></label><button className="btn btn-outline-primary" disabled={busy}>Lưu ghi chú đối soát</button>{message && <p role="status">{message}</p>}</form>
}

function Evidence({ detail }) {
  let value
  try { value = typeof detail === 'string' ? JSON.parse(detail) : detail } catch { return null }
  return value?.bang_chung ? <p>Chứng từ: {value.bang_chung}<br />Ghi chú: {value.ghi_chu}{value.ma_hoan_tien && <><br />Mã hoàn tiền: {value.ma_hoan_tien} · {money(value.vnd_hoan)} VNĐ</>}</p> : null
}

function Resolution({ base, tx, notices, onSaved }) {
  const linked = tx.thong_bao || notices.find(n => n.id === tx.thong_bao_thanh_toan_id)
  const canConfirm = linked && String(linked.vnd) === String(tx.vnd) && ['CHO_THANH_TOAN', 'CAN_KIEM_TRA'].includes(linked.trang_thai)
    && ['UNKNOWN_PAYMENT_CODE', 'AMBIGUOUS_OR_MISSING_CODE', 'NOTICE_NOT_PAYABLE', 'MILESTONE_NO_LONGER_VALID'].includes(tx.ly_do)
  const choices = tx.thong_bao_thanh_toan_id ? (linked ? [linked] : []) : notices
  const [action, setAction] = useState(tx.thong_bao_thanh_toan_id ? (canConfirm ? 'XAC_NHAN_DUNG_TIEN' : 'HOAN_TOAN_BO') : 'LIEN_KET')
  const [busy, setBusy] = useState(false), [message, setMessage] = useState('')
  const pending = useRef(false)
  const blocked = ['PROVIDER_ID_CONFLICT', 'DUPLICATE_BANK_REFERENCE', 'UNSUPPORTED_STATUS_FIELD', 'UNSUPPORTED_SUBACCOUNT'].includes(tx.ly_do)
  async function submit(event) {
    event.preventDefault(); if (pending.current) return
    const form = new FormData(event.currentTarget)
    if (!window.confirm(action === 'HOAN_TOAN_BO' ? 'Xác nhận đã kiểm tra chứng từ ngân hàng hoàn TOÀN BỘ khoản này? Website chỉ ghi lịch sử, không thực hiện hoàn tiền.' : action === 'LIEN_KET' ? 'Xác nhận giao dịch thuộc đúng hồ sơ và thông báo đã chọn? Thao tác này khóa QR để đối soát.' : 'Xác nhận giao dịch đúng người nộp, đúng số tiền và điều kiện thanh toán? Khoản hợp lệ sẽ giảm công nợ.')) return
    pending.current = true; setBusy(true); setMessage('')
    try {
      await api.post(`${base}/doi-soat/${tx.id}/xu-ly`, { thao_tac: action, thong_bao_id: Number(form.get('notice')), phien_ban: tx.phien_ban,
        bang_chung: form.get('evidence'), noi_dung: form.get('reason'), xac_nhan: form.has('confirmed'),
        ...(action === 'HOAN_TOAN_BO' ? { vnd_hoan: form.get('refund'), ma_hoan_tien: form.get('reference') } : {}) })
      onSaved()
    } catch (e) { setMessage(errorText(e)) }
    finally { pending.current = false; setBusy(false) }
  }
  if (blocked) return <p className="alert alert-warning">Xung đột giao dịch hoặc dữ liệu không hỗ trợ. Cần đối chiếu riêng với ngân hàng/SePay; không được xác nhận hay hoàn tiền tại đây.</p>
  return <details><summary>Giải quyết giao dịch</summary><form onSubmit={submit}><fieldset disabled={busy} className="hp-contract-form">
    <label>Thông báo cần đối soát<select aria-label="Thông báo cần đối soát" name="notice" className="form-select" required defaultValue={tx.thong_bao_thanh_toan_id || ''}>
      <option value="" disabled>Chọn đúng thông báo của hồ sơ</option>
      {choices.map(n => <option key={n.id} value={n.id}>Đợt {n.dot} · {n.ma_thanh_toan} · {money(n.vnd)} VNĐ</option>)}
    </select></label>
    <label>Cách xử lý<select aria-label="Cách xử lý" className="form-select" value={action} onChange={e => setAction(e.target.value)}>
      {!tx.thong_bao_thanh_toan_id ? <option value="LIEN_KET">Liên kết giao dịch sai mã (chưa ghi nhận thu)</option> : <>
        {canConfirm && <option value="XAC_NHAN_DUNG_TIEN">Xác nhận giao dịch khớp hoàn toàn</option>}<option value="HOAN_TOAN_BO">Xác nhận đã hoàn toàn bộ ngoài hệ thống</option>
      </>}
    </select></label>
    {action === 'HOAN_TOAN_BO' && <><label>Số VNĐ đã hoàn toàn bộ<input name="refund" className="form-control" inputMode="numeric" pattern="[0-9]{1,20}" required /></label><label>Mã giao dịch hoàn tiền tại ngân hàng<input name="reference" className="form-control" required minLength={3} maxLength={120} /></label></>}
    <EvidenceFields />
    <button className="btn btn-primary">Xác nhận xử lý đối soát</button>
  </fieldset></form>{message && <p role="alert">{message}</p>}</details>
}

function EvidenceFields() {
  return <><label>Chứng từ / mã tra soát đã kiểm tra<textarea name="evidence" className="form-control" required minLength={10} maxLength={2000} /></label>
    <label>Kết quả đối chiếu<textarea name="reason" className="form-control" required minLength={10} maxLength={2000} /></label>
    <label><span><input type="checkbox" name="confirmed" required /> Tôi đã kiểm tra chứng từ và chịu trách nhiệm về kết quả đối chiếu</span></label></>
}

function MissingWebhook({ base, notice, onSaved }) {
  const [busy, setBusy] = useState(false), [message, setMessage] = useState('')
  const pending = useRef(false)
  async function submit(event) {
    event.preventDefault(); if (pending.current) return
    const form = new FormData(event.currentTarget)
    if (!window.confirm(notice.cho_webhook ? 'Đóng yêu cầu sau khi đối chiếu ngân hàng? Nếu không còn giao dịch cần kiểm tra, QR sẽ được mở lại; thao tác này không ghi nhận tiền.' : 'Khóa QR và theo dõi giao dịch thất lạc? Bạn cần yêu cầu SePay gửi lại webhook với phương thức xác thực đã cấu hình.')) return
    pending.current = true; setBusy(true); setMessage('')
    try {
      await api.post(`${base}/${notice.id}/webhook-that-lac`, { thao_tac: notice.cho_webhook ? 'DONG_YEU_CAU' : 'CHO_GUI_LAI',
        phien_ban: notice.phien_ban_doi_soat, bank_reference: form.get('reference'), bang_chung: form.get('evidence'), noi_dung: form.get('reason'), xac_nhan: form.has('confirmed') })
      onSaved()
    } catch (e) { setMessage(errorText(e)) }
    finally { pending.current = false; setBusy(false) }
  }
  return <details><summary>{notice.cho_webhook ? 'Đóng yêu cầu tìm webhook' : 'Báo giao dịch chưa nhận được webhook'}</summary>
    <p>Đối chiếu sao kê MB và lịch sử SePay. Yêu cầu gửi lại từ SePay; không nhập payload thủ công. Chỉ webhook hợp lệ hoặc đối soát giao dịch đã nhận mới ghi nhận thu.</p>
    <form onSubmit={submit}><fieldset disabled={busy} className="hp-contract-form">
      {!notice.cho_webhook && <label>Mã giao dịch ngân hàng đang tìm<input name="reference" className="form-control" required maxLength={120} /></label>}
      <EvidenceFields /><button className="btn btn-outline-primary">{notice.cho_webhook ? 'Xác nhận đóng yêu cầu' : 'Ghi nhận yêu cầu tìm webhook'}</button>
    </fieldset></form>{message && <p role="alert">{message}</p>}
  </details>
}
