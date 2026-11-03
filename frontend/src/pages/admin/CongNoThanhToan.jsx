
import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import TransactionFilters from '../contracts/TransactionFilters.jsx'
import { paymentStates, paymentReasons } from '../contracts/paymentLabels.js'
import '../contracts/hop-dong.css'

export default function CongNoThanhToan() {
  const [tab, setTab] = useState('cong-no'), [filters, setFilters] = useState({}), [page, setPage] = useState(1)
  const [result, setResult] = useState(null), [error, setError] = useState(''), [revision, setRevision] = useState(0)
  useEffect(() => {
    const controller = new AbortController()
    api.get(`/thanh-toan/${tab}`, { params: { ...filters, page }, signal: controller.signal }).then(r => { if (!controller.signal.aborted) { setResult(r.data.data); setError('') } })
      .catch(e => { if (!controller.signal.aborted) { setResult(null); setError(Object.values(e.response?.data?.errors || {}).flat().join(' ') || e.response?.data?.message || 'Không tải được công nợ.') } })
    return () => controller.abort()
  }, [tab, filters, page, revision])
  useEffect(() => {
    function refresh() { if (document.visibilityState === 'visible') setRevision(v => v + 1) }
    const timer = setInterval(refresh, 60000)
    window.addEventListener('focus', refresh)
    return () => { clearInterval(timer); window.removeEventListener('focus', refresh) }
  }, [])
  function apply(value) { setFilters(value); setPage(1); setResult(null) }
  return <main className="hp-contract"><h1>Công nợ & giao dịch</h1><p>Công nợ tính theo USD đã thu. Mỗi đợt giữ nguyên tỷ giá khi phát hành thông báo. Danh sách tự làm mới mỗi phút khi trang đang hiển thị.</p>
    <div><button className="btn btn-outline-primary" onClick={() => { setTab('cong-no'); apply({}) }}>Công nợ hợp đồng</button> <button className="btn btn-outline-primary" onClick={() => { setTab('giao-dich'); apply({}) }}>Tìm giao dịch</button> <button className="btn btn-link" onClick={() => setRevision(v => v + 1)}>Tải lại danh sách</button></div>
    {tab === 'cong-no' ? <form className="hp-contract-form" onSubmit={e => { e.preventDefault(); apply(Object.fromEntries(new FormData(e.currentTarget))) }}>
      <label>Tìm hồ sơ, học viên, hợp đồng<input name="q" className="form-control" maxLength={120} /></label><label>Tình trạng công nợ<select name="state" className="form-select">
        <option value="">Tất cả hợp đồng</option><option value="CON_NO">Còn công nợ</option><option value="DA_THU_DU">Đã thu đủ ba đợt</option><option value="CHO_LAP_THONG_BAO">Đủ điều kiện chưa lập thông báo</option><option value="CHO_THANH_TOAN">Có thông báo chờ thanh toán</option><option value="CAN_KIEM_TRA">Cần đối soát</option><option value="CHO_WEBHOOK">Đang tìm webhook</option><option value="HO_TRO">Có yêu cầu hỗ trợ chưa giải quyết</option>
      </select></label><button className="btn btn-primary">Lọc công nợ</button></form> : <TransactionFilters onApply={apply} />}
    {error && <p role="alert">{error}</p>}{!result && !error && <p role="status">Đang tải danh sách…</p>}{result?.data.length === 0 && <p>Không có kết quả phù hợp.</p>}
    {result?.data.map(row => <article className="hp-contract-card" key={`${tab}-${row.id}`}>
      {tab === 'cong-no' ? <><h2>{row.ma_ho_so} · {row.hoc_vien}</h2><p>Hợp đồng {row.so_hop_dong} · Phụ trách: {row.nguoi_phu_trach || 'Chưa phân công'}<br />Tổng {row.tong_usd} USD · Đã thu {row.da_thu_usd} USD · Còn {row.con_lai_usd} USD</p>
        <ul>{row.cac_dot.map(stage => <li key={stage.dot}>Đợt {stage.dot}: {paymentStates[stage.trang_thai]}{stage.ly_do ? ` · ${stage.ly_do}` : ''}</li>)}</ul><Link to={`/admin/ho-so/${row.ho_so_id}`}>Mở hồ sơ để xử lý</Link></>
        : <><h2>SePay #{row.provider_id} · {row.da_hoan_toan_bo ? 'Đã hoàn toàn bộ' : paymentStates[row.trang_thai]}</h2><p>{row.vnd} VNĐ · {row.moi_truong} · {row.giao_dich_luc} UTC<br />{row.ma_thanh_toan} · Tham chiếu {row.bank_reference}<br />{paymentReasons[row.ly_do] || row.ly_do}</p>
          {row.ho_so_du_hoc_id ? <Link to={`/admin/ho-so/${row.ho_so_du_hoc_id}`}>Mở hồ sơ đối soát</Link> : <p>{row.ma_thanh_toan?.startsWith('HPK') ? 'Khoản nghiệm thu riêng. Không liên kết với công nợ học viên; xem bảng Nghiệm thu SePay.' : 'Chưa liên kết hồ sơ. Tìm đúng học viên ở tab Công nợ, mở hồ sơ rồi liên kết tại mục Đối soát.'}</p>}</>}
    </article>)}
    {result && <nav aria-label="Phân trang công nợ"><button disabled={page <= 1} onClick={() => { setPage(v => v - 1); setResult(null) }}>Trước</button> Trang {result.current_page}/{result.last_page} · {result.total} kết quả <button disabled={page >= result.last_page} onClick={() => { setPage(v => v + 1); setResult(null) }}>Sau</button></nav>}
    
  </main>
}
