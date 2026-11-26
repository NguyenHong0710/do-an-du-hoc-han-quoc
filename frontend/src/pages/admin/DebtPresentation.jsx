import { Fragment, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import AdminIcon from '../../components/AdminIcon.jsx'
import DocumentIcon from '../documents/DocumentIcon.jsx'
import { money, paymentTone, stageTitles } from '../contracts/ContractPresentation.jsx'
import { paymentStates, paymentReasons } from '../contracts/paymentLabels.js'

const metrics = [
  { state: '', label: 'Tổng số hợp đồng', tone: 'blue', icon: 'content' },
  { state: 'CON_NO', label: 'Còn công nợ', tone: 'orange', icon: 'folder' },
  { state: 'DA_THU_DU', label: 'Đã thanh toán đủ', tone: 'green', icon: 'check' },
  { state: 'CAN_KIEM_TRA', label: 'Cần đối soát', tone: 'red-orange', icon: 'info' },
]
export function DebtMetrics({ revision }) {
  const [snapshot, setSnapshot] = useState(null)
  const counts = snapshot?.revision === revision ? snapshot.counts : null
  const error = snapshot?.revision === revision && snapshot.error
  useEffect(() => {
    const controller = new AbortController()
    // The existing paginator total is global for each server-side state filter.
    // Do not count page rows or aggregate financial amounts across contracts.
    Promise.all(metrics.map(({ state }) => api.get('/thanh-toan/cong-no', { params: { page: 1, ...(state ? { state } : {}) }, signal: controller.signal }))).then(responses => {
      const totals = responses.map(response => response.data.data.total)
      if (!totals.every(total => Number.isSafeInteger(total) && total >= 0)) throw new Error('Missing totals')
      if (!controller.signal.aborted) setSnapshot({ revision, counts: totals, error: false })
    }).catch(() => { if (!controller.signal.aborted) setSnapshot({ revision, counts: null, error: true }) })
    return () => controller.abort()
  }, [revision])
  return <section className="hp-debt-metrics-section" aria-label="Thống kê hợp đồng">
    {counts ? <dl className="hp-debt-metrics">{metrics.map((metric, index) => <div key={metric.state} className={`hp-debt-metric debt-${metric.tone}`}><span className="hp-debt-metric-icon"><AdminIcon name={metric.icon}/></span><div><dt>{metric.label}</dt><dd>{counts[index].toLocaleString('vi-VN')}</dd></div></div>)}</dl> : <p className="hp-debt-summary-state" role="status">{error ? 'Chưa có đủ dữ liệu để hiển thị thống kê. Hãy tải lại danh sách.' : 'Đang tải thống kê hợp đồng…'}</p>}
    <p className="hp-debt-caption">Toàn bộ hợp đồng hiện tại của các hồ sơ · Không phụ thuộc bộ lọc danh sách.</p>
  </section>
}
const amount = value => value == null ? '—' : money(value)
const dossierLink = id => `/admin/ho-so/${id}#hop-dong-thanh-toan`
const stateLabel = state => paymentStates[state] || state || 'Chưa xác định'
function Installments({ row }) {
  return <details className="hp-debt-installments"><summary aria-label={`Xem chi tiết các đợt của hợp đồng ${row.so_hop_dong}`}><span className="hp-debt-stage-markers">{row.cac_dot.map(stage => <span className={`hp-debt-stage debt-${paymentTone(stage.trang_thai)}`} key={stage.dot} title={`Đợt ${stage.dot}: ${stateLabel(stage.trang_thai)}`}><span>{stage.dot}</span>{stage.trang_thai === 'DA_THANH_TOAN' && <AdminIcon name="check"/>}</span>)}</span><span className="hp-debt-stage-hint">Chi tiết</span></summary>
    <ul>{row.cac_dot.map(stage => <li key={stage.dot}><strong>Đợt {stage.dot} · {stageTitles[stage.dot - 1]}</strong><span className={`hp-debt-badge debt-${paymentTone(stage.trang_thai)}`}>{stateLabel(stage.trang_thai)}</span>{stage.ly_do && <p>{stage.ly_do}</p>}{stage.ly_do_khoa_dieu_chinh && stage.ly_do_khoa_dieu_chinh !== stage.ly_do && <p>Điều chỉnh: {stage.ly_do_khoa_dieu_chinh}</p>}</li>)}</ul>
  </details>
}
export function DebtTable({ rows }) {
  return <div className="hp-debt-table-scroll" tabIndex={0} role="region" aria-label="Bảng công nợ hợp đồng"><table className="hp-debt-table"><thead><tr><th scope="col">Học viên / Mã hồ sơ</th><th scope="col">Nhân viên phụ trách</th><th scope="col" className="hp-debt-number">Giá trị hợp đồng</th><th scope="col" className="hp-debt-number">Đã thanh toán</th><th scope="col" className="hp-debt-number">Còn phải đóng</th><th scope="col">Tiến độ thanh toán</th><th scope="col">Thao tác</th></tr></thead><tbody>{rows.map(row => <tr key={row.id}>
    <th scope="row"><strong>{row.hoc_vien || 'Chưa có tên học viên'}</strong><small>{row.ma_ho_so}</small><small>HĐ: {row.so_hop_dong}</small></th><td>{row.nguoi_phu_trach || <span className="hp-debt-muted">Chưa phân công</span>}</td>
    <td className="hp-debt-number">{amount(row.tong_usd)} <small>USD</small></td><td className="hp-debt-number hp-debt-paid">{amount(row.da_thu_usd)} <small>USD</small></td><td className="hp-debt-number hp-debt-owed">{amount(row.con_lai_usd)} <small>USD</small></td>
    <td><Installments row={row}/></td><td><Link className="btn btn-outline-primary hp-debt-detail-button" to={dossierLink(row.ho_so_id)} aria-label={`Chi tiết hồ sơ ${row.ma_ho_so}`}><DocumentIcon name="eye"/>Chi tiết</Link></td>
  </tr>)}</tbody></table></div>
}
const utcDate = value => {
  if (!value) return '—'
  const parsed = new Date(/(Z|[+-]\d\d:\d\d)$/.test(value) ? value : value.replace(' ', 'T') + 'Z')
  return Number.isFinite(parsed.getTime()) ? parsed.toLocaleString('vi-VN', { timeZone: 'UTC' }) : value
}
const txTone = row => row.da_hoan_toan_bo ? 'gray' : row.trang_thai === 'DA_GHI_NHAN' ? 'green' : row.trang_thai === 'CAN_DOI_SOAT' ? 'orange' : row.trang_thai === 'DANG_XU_LY' ? 'blue' : 'gray'
export function TransactionTable({ rows }) {
  const [expanded, setExpanded] = useState(null)
  return <div className="hp-debt-table-scroll" tabIndex={0} role="region" aria-label="Bảng giao dịch"><table className="hp-debt-table hp-debt-transactions"><thead><tr><th scope="col">Giao dịch SePay</th><th scope="col">Mã thanh toán</th><th scope="col" className="hp-debt-number">Số tiền VNĐ</th><th scope="col">Trạng thái</th><th scope="col">Thời gian (UTC)</th><th scope="col">Thao tác</th></tr></thead><tbody>{rows.map(row => <Fragment key={row.id}><tr>
    <th scope="row"><strong>SePay #{row.provider_id}</strong><small>{{ simulation: 'Giả lập', sandbox: 'Sandbox', live: 'Live' }[row.moi_truong] || row.moi_truong}</small></th><td><code>{row.ma_thanh_toan || '—'}</code></td><td className="hp-debt-number">{amount(row.vnd)}</td><td><span className={`hp-debt-badge debt-${txTone(row)}`}>{row.da_hoan_toan_bo ? 'Đã hoàn toàn bộ' : stateLabel(row.trang_thai)}</span></td><td>{utcDate(row.giao_dich_luc)}</td><td><button type="button" className="btn btn-outline-primary" aria-label={`Chi tiết giao dịch ${row.provider_id}`} aria-expanded={expanded === row.id} aria-controls={`debt-tx-${row.id}`} onClick={() => setExpanded(expanded === row.id ? null : row.id)}><DocumentIcon name="eye"/>Chi tiết</button></td>
  </tr>{expanded === row.id && <tr className="hp-debt-expanded"><td colSpan={6} id={`debt-tx-${row.id}`}><dl><div><dt>Mã tham chiếu ngân hàng</dt><dd>{row.bank_reference || 'Chưa có'}</dd></div><div><dt>Thông tin xử lý / đối soát</dt><dd>{paymentReasons[row.ly_do] || row.ly_do || 'Chưa có thông tin bổ sung'}</dd></div></dl>
    {row.ho_so_du_hoc_id ? <Link className="btn btn-outline-primary" to={dossierLink(row.ho_so_du_hoc_id)}>Mở hồ sơ đối soát<AdminIcon name="arrow"/></Link> : <p>{row.ma_thanh_toan?.startsWith('HPK') ? 'Khoản nghiệm thu riêng. Không liên kết với công nợ học viên; xem bảng Nghiệm thu SePay.' : 'Chưa liên kết hồ sơ. Tìm đúng học viên ở tab Công nợ, mở hồ sơ rồi liên kết tại mục Đối soát.'}</p>}
  </td></tr>}</Fragment>)}</tbody></table></div>
}
