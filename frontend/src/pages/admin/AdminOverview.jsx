import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import AdminIcon from '../../components/AdminIcon.jsx'
import { trangThaiHoSo } from './hoSo.js'
import './admin-overview.css'

const cards = [
  { key: 'students', title: 'Tổng số học viên', path: 'hoc-sinh', icon: 'students' },
  { key: 'active_staff', title: 'Nhân viên hoạt động', path: 'nhan-vien', icon: 'staff' },
  { key: 'dossiers', title: 'Tổng số hồ sơ du học', path: 'ho-so', icon: 'folder' },
  { key: 'active_schools', title: 'Trường đang công khai', path: 'truong-chuong-trinh', icon: 'school' },
]
const number = value => new Intl.NumberFormat('vi-VN').format(value)
const arrow = <AdminIcon name="arrow" />
const countFields = { totals: cards.map(c => c.key), consultation_requests: ['pending', 'in_progress'], chat_threads: ['waiting', 'human'], dossier_statuses: Object.keys(trangThaiHoSo) }
const validData = data => data && Object.entries(countFields).every(([group, keys]) => keys.every(key => Number.isFinite(data[group]?.[key]) && data[group][key] >= 0)) && Number.isFinite(data.needs_documents) && data.needs_documents >= 0

function MetricRow({ label, value, to, priority = false }) {
  return <Link className={'hp-dashboard-metric' + (priority ? ' is-priority' : '')} to={to}>
    <span>{label}</span><span className="hp-dashboard-metric-value"><strong>{number(value)}</strong>{arrow}</span>
  </Link>
}

export default function AdminOverview() {
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(false)
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    const controller = new AbortController()
    let active = true
    api.get('/admin/dashboard', { signal: controller.signal }).then(({ data: response }) => {
      if (!response.success || !validData(response.data)) throw new Error('Invalid dashboard response')
      if (active) setData(response.data)
    }).catch(err => {
      if (active && err.code !== 'ERR_CANCELED') { setError(true); setData(null) }
    }).finally(() => { if (active) setLoading(false) })
    return () => { active = false; controller.abort() }
  }, [attempt])

  function refresh() {
    setLoading(true)
    setError(false)
    setAttempt(value => value + 1)
  }

  const attention = data ? [
    { count: data.consultation_requests.pending, title: 'Yêu cầu tư vấn chưa xử lý', note: 'Liên hệ khách qua điện thoại hoặc Zalo.', to: '/admin/yeu-cau-tu-van?status=PENDING', icon: 'phone' },
    { count: data.chat_threads.waiting, title: 'Hội thoại chờ tiếp nhận', note: 'Tiếp nhận và phân công nhân viên hỗ trợ.', to: '/admin/hoi-thoai?status=WAITING', icon: 'chat' },
    { count: data.needs_documents, title: 'Hồ sơ cần bổ sung giấy tờ', note: 'Mở hồ sơ đang xử lý để kiểm tra giấy tờ.', to: '/admin/ho-so?trang_thai=DANG_XU_LY', icon: 'folder' },
  ].filter(item => item.count > 0) : []

  return <section className="hp-dashboard" aria-label="Tổng quan quản trị" aria-busy={loading}>
    <div className="hp-dashboard-heading">
      <div className="hp-dashboard-welcome"><strong>Chào mừng trở lại, Quản trị viên!</strong><p>Theo dõi hoạt động và những việc cần xử lý.</p></div>
      <div className="hp-dashboard-refresh">
        {data && !loading && !error && <time dateTime={data.updated_at}>Cập nhật {new Date(data.updated_at).toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Ho_Chi_Minh' })}</time>}
        <button type="button" onClick={refresh} disabled={loading}><AdminIcon name="refresh" />{loading ? 'Đang tải…' : 'Làm mới'}</button>
      </div>
    </div>

    {error && <div className="hp-dashboard-error" role="alert"><strong>Chưa thể tải số liệu tổng quan.</strong><p>Vui lòng kiểm tra kết nối và thử lại.</p><button type="button" onClick={refresh}>Thử lại</button></div>}
    {loading && <div className="hp-dashboard-loading" role="status" aria-live="polite"><span>Đang tải số liệu từ hệ thống HP…</span><div className="hp-dashboard-cards" aria-hidden="true">{cards.map(({ key }) => <div className="hp-dashboard-skeleton" key={key}><i /><i /></div>)}</div></div>}

    {!loading && !error && data && <>
      <div className="hp-dashboard-cards" aria-label="Thống kê chính">
        {cards.map(({ key, title, path, icon }) => <Link className={`hp-dashboard-card hp-dashboard-card--${key}`} to={`/admin/${path}`} key={key}>
          <span className="hp-dashboard-card-top"><span>{title}</span><span className="hp-dashboard-icon"><AdminIcon name={icon} /></span></span>
          <span className="hp-dashboard-card-bottom"><strong className="hp-dashboard-number" data-metric={key}>{number(data.totals[key])}</strong>{arrow}</span>
        </Link>)}
      </div>

      <section className="hp-dashboard-consulting" aria-labelledby="hp-consulting-title">
        <div className="hp-dashboard-section-heading"><h2 id="hp-consulting-title">Tư vấn khách hàng</h2><span>Tiếp nhận & chăm sóc</span></div>
        <div className="hp-dashboard-consulting-grid">
          <div className="hp-dashboard-channel hp-dashboard-channel--requests"><header><span className="hp-dashboard-icon"><AdminIcon name="phone" /></span><div><h3>Yêu cầu tư vấn</h3><p>Khách đăng ký để được liên hệ lại</p></div></header>
            <div className="hp-dashboard-channel-metrics"><MetricRow label="Chưa xử lý" value={data.consultation_requests.pending} to="/admin/yeu-cau-tu-van?status=PENDING" priority />
            <MetricRow label="Đang tư vấn" value={data.consultation_requests.in_progress} to="/admin/yeu-cau-tu-van?status=IN_PROGRESS" /></div>
          </div>
          <div className="hp-dashboard-channel hp-dashboard-channel--chat"><header><span className="hp-dashboard-icon"><AdminIcon name="chat" /></span><div><h3>Hội thoại tư vấn</h3><p>Trò chuyện trực tiếp trên website</p></div></header>
            <div className="hp-dashboard-channel-metrics"><MetricRow label="Chờ tiếp nhận" value={data.chat_threads.waiting} to="/admin/hoi-thoai?status=WAITING" priority />
            <MetricRow label="Đang tư vấn" value={data.chat_threads.human} to="/admin/hoi-thoai?status=HUMAN" /></div>
          </div>
        </div>
      </section>

      <div className="hp-dashboard-bottom">
        <section className="hp-dashboard-panel hp-dashboard-tasks" aria-labelledby="hp-attention-title">
          <div className="hp-dashboard-section-heading"><h2 id="hp-attention-title">Công việc cần chú ý</h2><span className="hp-dashboard-priority">Ưu tiên xử lý</span></div>
          {attention.length ? <div className="hp-dashboard-attention">{attention.map(item => <Link className={`hp-dashboard-attention--${item.icon}`} to={item.to} key={item.title}>
            <span className="hp-dashboard-icon"><AdminIcon name={item.icon} /></span><span className="hp-dashboard-attention-copy"><strong>{item.title}</strong><small>{item.note}</small></span><b>{number(item.count)}</b>{arrow}
          </Link>)}</div> : <p className="hp-dashboard-empty"><AdminIcon name="check" />Không có công việc cần chú ý lúc này.</p>}
        </section>
        <section className="hp-dashboard-panel" aria-labelledby="hp-dossiers-title">
          <div className="hp-dashboard-section-heading"><h2 id="hp-dossiers-title">Trạng thái hồ sơ du học</h2></div>
          {data.totals.dossiers === 0 && <p className="hp-dashboard-zero">Chưa có hồ sơ du học trong hệ thống.</p>}
          <div className="hp-dashboard-statuses">{Object.entries(trangThaiHoSo).map(([status, label]) => <Link className={`status-${status}`} to={`/admin/ho-so?trang_thai=${status}`} key={status}>
            <span className={'hp-dashboard-status-dot status-' + status} aria-hidden="true" /><span>{label}</span><strong>{number(data.dossier_statuses[status])}</strong>{arrow}
          </Link>)}</div>
          <Link className="hp-dashboard-all" to="/admin/ho-so">Tất cả hồ sơ {arrow}</Link>
        </section>
      </div>
    </>}
  </section>
}
