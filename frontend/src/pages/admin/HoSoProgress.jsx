import { useState } from 'react'
import AdminIcon from '../../components/AdminIcon.jsx'
import { AdminStageContext } from '../timeline/StagePresentationContext.js'
import './dossier-stage-content.css'
import { Stage } from '../timeline/DossierStage.jsx'
import { flattenStages, hasPercent, percent, states } from '../timeline/tienDo.js'

export function DossierOverview({ progress }) {
  const { data, error } = progress
  if (!data) return <div className="dossier-summary-state" role={error ? 'alert' : 'status'}>{error || 'Đang tải tổng quan hồ sơ…'}{error && <button className="btn btn-link" onClick={() => progress.reload()}>Thử lại</button>}</div>
  const active = data.items.filter(node => ['PROCESSING', 'NEEDS_SUPPLEMENT'].includes(node.trang_thai_hieu_luc))
  const work = flattenStages(data.items).filter(node => !node.quy_trinh_buoc03 && node.ma_giai_doan !== 'CHUAN_BI_XU_LY_GIAY_TO' && ['PROCESSING', 'NEEDS_SUPPLEMENT'].includes(node.trang_thai_hieu_luc) && node.noi_dung_cong_khai)
  return <section className="dossier-overview" aria-label="Tổng quan hồ sơ">
    <dl className="dossier-summary-grid">
      <div className="dossier-metric dossier-metric-current"><dt><AdminIcon name="overview" />Giai đoạn hiện tại</dt><dd>{active.length === 1 && <strong className="dossier-current-number" aria-label={'Bước ' + active[0].thu_tu}>{String(active[0].thu_tu).padStart(2, '0')}</strong>}{active.length === 1 ? active[0].ten_giai_doan : active.length ? `${active.length} giai đoạn đang xử lý` : 'Chưa ghi nhận'}{active.length > 1 && <small>{active.map(node => node.ten_giai_doan).join(' · ')}</small>}</dd></div>
      <div className="dossier-metric dossier-metric-complete"><dt><AdminIcon name="check" />Giai đoạn hoàn thành</dt><dd><strong>{data.tong_hop.so_giai_doan_hoan_thanh}</strong>{data.tong_hop.so_giai_doan_ap_dung != null && <span> / {data.tong_hop.so_giai_doan_ap_dung}</span>}<small>{data.tong_hop.so_giai_doan_ap_dung == null ? 'Chưa xác định số giai đoạn áp dụng' : 'Giai đoạn áp dụng'}</small></dd></div>
      <div className="dossier-metric dossier-metric-documents"><dt><AdminIcon name="folder" />Giấy tờ đã duyệt</dt><dd><strong>{data.giay_to.so_hoan_thanh}</strong><span> / {data.giay_to.so_ap_dung}</span><small>{data.giay_to.da_xac_nhan ? 'Đã xác nhận rà soát' : 'Chưa hoàn tất rà soát'}</small></dd></div>
    </dl>
    <div className="dossier-next-work"><strong>Công việc cần xử lý</strong><span>{work.length ? work.map(node => node.noi_dung_cong_khai).join(' · ') : active.length ? active.map(node => `${node.ten_giai_doan}: ${states[node.trang_thai_hieu_luc]}`).join(' · ') : 'Chưa có công việc đang thực hiện hoặc yêu cầu bổ sung được ghi nhận.'}</span></div>
    <div className="dossier-total" aria-label="Tiến độ tổng thể">
      <div className="dossier-total-label"><strong>Tiến độ tổng thể</strong><span>{hasPercent(data.tong_hop.phan_tram) ? percent(data.tong_hop.phan_tram) : 'Chưa đủ dữ liệu tính tỷ lệ'}</span></div>
      {hasPercent(data.tong_hop.phan_tram) ? <progress max="100" value={data.tong_hop.phan_tram} aria-label="Tiến độ tổng" /> : <div className="dossier-progress-unknown" role="img" aria-label="Thanh tiến độ chưa xác định, không quy đổi thành 0%" />}
      {!hasPercent(data.tong_hop.phan_tram) && <small>Theo dõi số giai đoạn hoàn thành và trạng thái thực tế ở trên; chưa có tỷ lệ tổng được xác nhận.</small>}
    </div>
  </section>
}

export function DossierTimeline({ hoSoId, progress, onHistory, onOfficialChanged, documentsPath, documentsLabel, viewState, autoOpenProcessing = true }) {
  const { data, error, notice, revision, reload } = progress
  const [localViews, setLocalViews] = useState({})
  const [views, setViews] = viewState || [localViews, setLocalViews]
  const [edit, setEdit] = useState(null)
  function navigate(mode, code) {
    if (mode === 'history') onHistory(code)
    else setEdit({ code, revision })
  }
  const workspace = { hoSoId, autoOpenProcessing, editingCode: edit?.revision === revision && data?.quyen.can_cap_nhat ? edit.code : '', onSaved: reload, onReload: () => reload(), onOfficialChanged }
  return <AdminStageContext.Provider value={true}><section className="timeline-panel dossier-timeline" aria-label="Tiến độ hồ sơ">
    <div className="dossier-panel-heading"><div><h2>Tiến độ xử lý</h2><p>{data ? `${data.items.length} giai đoạn chính · ${data.tong_hop.so_ban_ghi_da_khoi_tao}/18 bước đã khởi tạo` : 'Các giai đoạn của hồ sơ'}</p></div>{error && <button type="button" className="btn btn-outline-secondary btn-sm" onClick={() => reload()}>Tải lại tiến độ</button>}</div>
    {notice && <p className="alert alert-success" role="status">{notice}</p>}
    {error ? <p className="alert alert-danger" role="alert">{error}</p> : !data ? <p role="status">Đang tải tiến độ…</p> : <>
      {!!data.canh_bao.length && <details className="dossier-warning"><summary>{data.canh_bao.length} thông tin cần rà soát</summary><ul>{data.canh_bao.map(w => <li key={w.ma + (w.giai_doan || '')}>{w.noi_dung}</li>)}</ul></details>}
      {!data.quyen.can_cap_nhat && <p className="dossier-muted">Tiến độ hiện chỉ được xem{!data.quyen.t2_san_sang ? '; chức năng cập nhật và lịch sử chưa sẵn sàng' : ''}.</p>}
      <ol className="timeline-list">{data.items.map(node => <Stage key={node.ma_giai_doan} node={node} number={String(node.thu_tu).padStart(2, '0')} stageViews={views} onViewChange={(code, field, value) => setViews(old => ({ ...old, [code]: { ...old[code], [field]: value } }))} onNavigate={navigate} workspace={workspace} documentsPath={documentsPath} documentsLabel={documentsLabel} />)}</ol>
      <p className="dossier-footnote">Trạng thái từng bước phản ánh công việc thực tế. Giai đoạn giấy tờ được tổng hợp từ 5 bước con; trạng thái hành chính không thay thế tiến độ.</p>
    </>}
  </section></AdminStageContext.Provider>
}
