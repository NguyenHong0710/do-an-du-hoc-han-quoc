import { useEffect, useState } from 'react'
import api from '../../api/client.js'
import { paymentReasons } from './paymentLabels.js'
const labels = { CHO_WEBHOOK: 'Chờ webhook', HET_HAN: 'Hết thời gian thử — cần đối soát trước khi làm tiếp', CAN_KIEM_TRA: 'Có sai lệch — không chuyển thêm tiền', DA_NHAN_WEBHOOK: 'Đã nhận webhook hợp lệ — chờ xác nhận tiền vào MB', DA_XAC_MINH_MB: 'Đã xác minh tiền vào MB' }
const endpoint = '/thanh-toan/nghiem-thu'
export default function SePayAcceptance() {
  const [data, setData] = useState(null), [error, setError] = useState(''), [busy, setBusy] = useState(false)
  const [refresh, setRefresh] = useState(0), [readError, setReadError] = useState('')
  useEffect(() => {
    let alive = true, timer
    const controller = new AbortController()
    async function load() {
      try {
        const result = (await api.get(endpoint, { signal: controller.signal })).data.data
        if (!alive) return
        setData(result); setReadError('')
        if (result.enabled) timer = setTimeout(load, 10000)
      } catch (e) {
        if (!alive) return
        setData(null); setReadError(e.response?.data?.message || 'Không tải được trạng thái nghiệm thu.')
        if (![401, 403, 404].includes(e.response?.status)) timer = setTimeout(load, 30000)
      }
    }
    load()
    return () => { alive = false; controller.abort(); clearTimeout(timer) }
  }, [refresh])
  async function submit(event, id) {
    event.preventDefault()
    if (busy) return
    setBusy(true); setError('')
    const values = new FormData(event.currentTarget)
    try {
      if (id) await api.post(endpoint + '/' + id + '/xac-minh-mb', {
        bank_reference: values.get('reference'), bang_chung: values.get('evidence'), da_thay_tien_mb: values.has('verified'),
      })
      else await api.post(endpoint, { xac_nhan_khoan_rieng: values.has('approved') })
      setRefresh(v => v + 1)
    } catch (e) { setError(e.response?.data?.message || 'Chưa hoàn tất. Tải lại để kiểm tra trước khi thao tác tiếp.'); setRefresh(v => v + 1) }
    finally { setBusy(false) }
  }
  if (data && !data.enabled) return null
  return <section className="hp-contract-card" aria-label="Nghiệm thu SePay">
    <h2>Nghiệm thu riêng 5.000 VNĐ</h2>
    <p>Không trừ công nợ học viên. Người phụ trách phải kiểm tra tiền vào trong MB; webhook không thay thế bước xác nhận này.</p>
    {(error || readError) && <p role="alert">{error || readError}</p>}
    {!data ? <p>Chưa tải được trạng thái.</p> : <>
      {data.mode !== 'live' && <p className="alert alert-warning">Dữ liệu thử — không chuyển tiền thật.</p>}
      {!data.items.length && <form onSubmit={e => submit(e)}>
        <label><input name="approved" type="checkbox" required /> Tôi đã được phép lập khoản nghiệm thu riêng.</label>
        <button disabled={busy}>Lập khoản nghiệm thu 5.000 VNĐ</button>
      </form>}
      {data.items.map(p => <article key={p.id}>
        <h3>{labels[p.trang_thai]}</h3>
        <p>Mã: <code>{p.ma}</code> · Số tiền: 5.000 VNĐ · {p.gateway} · Tài khoản: {p.tai_khoan}</p>
        <p>Hạn giao dịch: {p.het_han_luc} UTC. Chỉ chuyển một lần sau khi được phê duyệt; không chuyển thêm nếu chưa thấy cập nhật.</p>
        {p.giao_dich.map(t => <p key={t.id}>SePay #{t.provider_id} · {t.vnd} VNĐ · Mã ngân hàng: {t.bank_reference || 'Chưa có'} · {paymentReasons[t.ly_do] || t.ly_do}</p>)}
        {p.trang_thai === 'DA_NHAN_WEBHOOK' && <form onSubmit={e => submit(e, p.id)}>
          <label>Mã tham chiếu trên MB <input name="reference" required maxLength={120} /></label>
          <label>Căn cứ đã kiểm tra tiền vào MB <textarea name="evidence" required minLength={10} maxLength={1000} /></label>
          <label><input name="verified" type="checkbox" required /> Tôi đã thấy đúng 5.000 VNĐ vào tài khoản MB nhận đã cấu hình.</label>
          <button disabled={busy}>Xác nhận đã kiểm tra MB</button>
        </form>}
        {p.xac_minh_luc && <p>Đã xác nhận lúc {p.xac_minh_luc} UTC bởi quản trị viên #{p.nguoi_xac_minh_id}.</p>}
      </article>)}
    </>}
  </section>
}
