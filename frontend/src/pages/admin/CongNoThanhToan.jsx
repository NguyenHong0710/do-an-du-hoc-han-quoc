import ManagementPageTitle from '../../components/ManagementPageTitle.jsx'
import { useEffect, useRef, useState } from 'react'
import { readConcurrent } from '../../api/client.js'
import AdminIcon from '../../components/AdminIcon.jsx'
import TransactionFilters from '../contracts/TransactionFilters.jsx'
import { DebtMetrics, DebtTable, TransactionTable } from './DebtPresentation.jsx'
import '../contracts/hop-dong.css'
import './debt-management.css'

export default function CongNoThanhToan() {
  const [tab, setTab] = useState('cong-no'), [filters, setFilters] = useState({}), [page, setPage] = useState(1)
  const [result, setResult] = useState(null), [failure, setError] = useState(''), [revision, setRevision] = useState(0), [settledRequest, setSettledRequest] = useState(null)
  const requestKey = JSON.stringify([tab, filters, page, revision])
  const loading = settledRequest !== requestKey
  const error = loading ? '' : failure
  const tabs = useRef(null)
  useEffect(() => {
    const controller = new AbortController()
    readConcurrent(`/thanh-toan/${tab}`, { params: { ...filters, page }, signal: controller.signal }).then(r => { if (!controller.signal.aborted) { setResult(r.data.data); setError(''); setSettledRequest(requestKey) } })
      .catch(e => { if (!controller.signal.aborted) { setResult(null); setSettledRequest(requestKey); setError(Object.values(e.response?.data?.errors || {}).flat().join(' ') || e.response?.data?.message || 'Không tải được danh sách.') } })
    return () => controller.abort()
  }, [tab, filters, page, revision, requestKey])
  useEffect(() => {
    function refresh() { if (document.visibilityState === 'visible') setRevision(v => v + 1) }
    const timer = setInterval(refresh, 60000)
    window.addEventListener('focus', refresh)
    return () => { clearInterval(timer); window.removeEventListener('focus', refresh) }
  }, [])
  function apply(value) { setFilters(value); setPage(1); setResult(null) }
  function navigate(next) { if (next !== tab) { setTab(next); apply({}) } }
  function tabKeys(event) {
    if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return
    event.preventDefault()
    const next = event.key === 'Home' ? 'cong-no' : event.key === 'End' ? 'giao-dich' : tab === 'cong-no' ? 'giao-dich' : 'cong-no'
    navigate(next); tabs.current?.querySelector(`[data-tab="${next}"]`)?.focus()
  }
  return <main className="hp-contract hp-debt-admin">
    <header className="hp-debt-heading"><ManagementPageTitle>Công nợ & giao dịch</ManagementPageTitle><p>Theo dõi từng hợp đồng và tra cứu giao dịch. Tự làm mới mỗi phút khi trang hiển thị.</p></header>
    <DebtMetrics revision={revision}/>
    <section className="hp-debt-workspace" aria-label="Quản lý công nợ và giao dịch">
      <div className="hp-debt-navigation"><div className="hp-debt-tabs" role="tablist" aria-label="Nội dung công nợ" ref={tabs} onKeyDown={tabKeys}>
        {[['cong-no', 'Công nợ hợp đồng', 'folder'], ['giao-dich', 'Tra cứu giao dịch', 'content']].map(([value, label, icon]) => <button type="button" role="tab" key={value} id={`debt-tab-${value}`} data-tab={value} aria-selected={tab === value} aria-controls="debt-results" tabIndex={tab === value ? 0 : -1} onClick={() => navigate(value)}><AdminIcon name={icon}/>{label}</button>)}
      </div><button type="button" className="btn btn-outline-primary hp-debt-reload" disabled={loading} onClick={() => setRevision(v => v + 1)}><AdminIcon name="refresh"/>Tải lại danh sách</button></div>
      <div id="debt-results" role="tabpanel" aria-labelledby={`debt-tab-${tab}`}>
        <div className="hp-debt-filters" key={tab}>{tab === 'cong-no' ? <form className="hp-debt-filter-form" onSubmit={e => { e.preventDefault(); apply(Object.fromEntries(new FormData(e.currentTarget))) }}>
          <label>Tìm hồ sơ, học viên, hợp đồng<span className="hp-debt-search"><AdminIcon name="search"/><input name="q" className="form-control" maxLength={120} placeholder="Tìm học viên, mã hồ sơ, hợp đồng..."/></span></label><label>Tình trạng công nợ<select name="state" className="form-select">
            <option value="">Tất cả hợp đồng</option><option value="CON_NO">Còn công nợ</option><option value="DA_THU_DU">Đã thu đủ ba đợt</option><option value="CHO_LAP_THONG_BAO">Đủ điều kiện chưa lập thông báo</option><option value="CHO_THANH_TOAN">Có thông báo chờ thanh toán</option><option value="CAN_KIEM_TRA">Cần đối soát</option><option value="CHO_WEBHOOK">Đang tìm webhook</option><option value="HO_TRO">Có yêu cầu hỗ trợ chưa giải quyết</option>
          </select></label><button className="btn btn-primary">Lọc công nợ</button></form> : <TransactionFilters onApply={apply}/>}</div>
        <div className="hp-debt-results-heading"><h2>{tab === 'cong-no' ? 'Danh sách công nợ' : 'Kết quả giao dịch'}</h2>{result && <span>{result.total.toLocaleString('vi-VN')} kết quả</span>}{loading && result && <small role="status">Đang làm mới…</small>}</div>
        {error ? <p role="alert" className="hp-debt-empty hp-debt-error">{error} Sử dụng nút tải lại để thử lại.</p> : !result ? <p role="status" className="hp-debt-empty">Đang tải danh sách…</p> : !result.data.length ? <p className="hp-debt-empty">Không có kết quả phù hợp.</p> : <>
          <p className="hp-debt-scroll-hint">Vuốt ngang để xem đầy đủ các cột.</p>
          {tab === 'cong-no' ? <DebtTable rows={result.data}/> : <TransactionTable key={`${page}-${JSON.stringify(filters)}`} rows={result.data}/>}
        </>}
        {result && <footer className="hp-debt-pagination"><span>{result.total.toLocaleString('vi-VN')} kết quả · Trang {result.current_page}/{result.last_page}</span>{result.last_page > 1 && <nav aria-label="Phân trang công nợ"><button type="button" className="btn btn-outline-primary" disabled={loading || page <= 1} onClick={() => { setPage(v => v - 1); setResult(null) }}>Trước</button><button type="button" className="btn btn-outline-primary" disabled={loading || page >= result.last_page} onClick={() => { setPage(v => v + 1); setResult(null) }}>Sau</button></nav>}</footer>}
      </div>
    </section>
  </main>
}
