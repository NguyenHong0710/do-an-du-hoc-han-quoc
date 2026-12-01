import { useEffect, useId, useRef, useState } from 'react'
import { useLocation } from 'react-router-dom'
import { loadDossierTimeline, invalidateTimeline, watchPendingReception } from '../../api/dossierTimeline.js'
import { watchHoSoSources } from '../../api/hoSoEvents.js'
import { useAuth } from '../../components/AuthContext.js'
import { trangThaiHoSo } from '../admin/hoSo.js'
import CapNhatTienDoForm from './CapNhatTienDoForm.jsx'
import DossierJournal from './DossierJournal.jsx'
import { states, percent, hasPercent, flattenStages, stageCounts } from './tienDo.js'
import './timeline.css'
import { DossierTimeline } from '../admin/HoSoProgress.jsx'
import '../admin/ho-so-detail.css'
import './role-dossier.css'
import HopDongPanel from '../contracts/HopDongPanel.jsx'


export default function TienDoHoSoPanel({ hoSoId }) {
  return <Timeline key={hoSoId} hoSoId={hoSoId} />
}

function Timeline({ hoSoId }) {
  const { user } = useAuth()
  const { hash, search, key: locationKey } = useLocation()
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [revision, setRevision] = useState(0)
  const [notice, setNotice] = useState('')
  const [stageViews, setStageViews] = useState({})
  const [tab, setTab] = useState(hash === '#hop-dong-thanh-toan' ? 'contract' : 'progress')
  const [tabLocationKey, setTabLocationKey] = useState(locationKey)
  const [historyVisited, setHistoryVisited] = useState(false)
  useEffect(() => {
    // Legacy links may change only the hash and retain the browser history key.
    if (['#sources', '#giay-to-truong', '#giay-to-va-truong'].includes(hash)
      || (!hash && new URLSearchParams(search).get('tab') === 'sources')) setTab('progress')
  }, [hash, search, locationKey])
  const [editCode, setEditCode] = useState('')
  const tabId = useId()
  const tabBar = useRef(null)
  useEffect(() => watchHoSoSources(hoSoId, () => {
    invalidateTimeline(hoSoId); setError(''); setEditCode(''); setRevision((value) => value + 1)

  }), [hoSoId])
  const receptionComplete = data?.items?.find(node => node.ma_giai_doan === 'TIEP_NHAN_HO_SO')?.trang_thai_hieu_luc === 'COMPLETED'
  useEffect(() => {
    if (receptionComplete) return
    return watchPendingReception(hoSoId, fresh => { setData(fresh); setError('') })
  }, [hoSoId, receptionComplete])
  useEffect(() => {
    const controller = new AbortController()
    loadDossierTimeline(hoSoId, controller.signal).then(({ data: response }) => {
      if (!controller.signal.aborted) setData(response.data)
    }).catch((failure) => {
      if (!controller.signal.aborted) setError(failure.response?.status === 404 ? 'Không tìm thấy hồ sơ trong phạm vi được xem.' : 'Không tải được tiến độ. Vui lòng thử lại.')
    })
    return () => controller.abort()
  }, [hoSoId, revision])
  function reload() { invalidateTimeline(hoSoId); setError(''); setEditCode(''); setRevision((v) => v + 1) }
  function saved(message) { setNotice(message); reload() }
  const nodes = data ? flattenStages(data.items) : []
  const editNodes = nodes.filter((node) => data.quyen.can_cap_nhat && node.can_cap_nhat && !node.quy_trinh_buoc03)
  const editNode = editNodes.find((node) => node.ma_giai_doan === editCode)
  // Keep the current view across refreshes, but remove controls if permissions changed.
  const tabs = [['progress', 'Tiến độ'], ['contract', 'Hợp đồng & Thanh toán'], ['history', 'Nhật ký hồ sơ'], ...(editNodes.length ? [['edit', 'Cập nhật tiến độ']] : [])]
  const requestedTab = locationKey !== tabLocationKey && hash === '#hop-dong-thanh-toan' ? 'contract'
    : locationKey !== tabLocationKey && (['#buoc-02', '#buoc-04', '#dang-ky-truong', '#sources', '#giay-to-truong', '#giay-to-va-truong'].includes(hash) || new URLSearchParams(search).get('tab') === 'sources') ? 'progress' : tab
  const activeTab = tabs.some(([key]) => key === requestedTab) ? requestedTab : 'progress'
  function navigate(next, code, focus = true) {
    if (!tabs.some(([key]) => key === next)) next = 'progress'
    if (next === 'history') setHistoryVisited(true)
    if (next === 'edit' && code) setEditCode(code)
    setTab(next); setTabLocationKey(locationKey)
    if (focus) {
      const button = tabBar.current?.querySelector(`[data-tab="${next}"]`)
      button?.focus({ preventScroll: true })
      button?.scrollIntoView({ block: 'nearest', inline: 'nearest' })
    }
  }
  function tabKeys(event) {
    const index = tabs.findIndex(([key]) => key === activeTab)
    const next = event.key === 'ArrowRight' ? (index + 1) % tabs.length : event.key === 'ArrowLeft' ? (index - 1 + tabs.length) % tabs.length : event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : null
    if (next !== null) { event.preventDefault(); navigate(tabs[next][0]) }
  }
  return <section className="timeline-panel" aria-label="Tiến độ hồ sơ">
    <header className="timeline-heading"><div><p>Theo dõi tiến độ xử lý của từng giai đoạn.</p></div>{error && <button type="button" className="btn timeline-reload" onClick={reload}><span aria-hidden="true">↻</span> Tải lại tiến độ</button>}</header>
    {notice && <p className="alert alert-success" role="status">{notice}</p>}
    {error ? <p className="alert alert-danger" role="alert">{error}</p> : !data ? <div className="timeline-loading" role="status">Đang tải tiến độ…</div> : <>
      <Overview data={data} />
      {!!data.canh_bao.length && <details className="timeline-warnings"><summary><span aria-hidden="true">!</span><strong>{data.canh_bao.length} thông tin cần rà soát</strong><span className="timeline-warning-hint">Xem chi tiết</span></summary><ul>{data.canh_bao.map((warning) => <li key={warning.ma + (warning.giai_doan || '')}>{warning.noi_dung}{warning.giai_doan && ` (${nodes.find((node) => node.ma_giai_doan === warning.giai_doan)?.ten_giai_doan || 'Bước tiến độ'})`}</li>)}</ul></details>}
      {!data.quyen.t2_san_sang && user.role !== 'STUDENT' && <p className="alert alert-info">Timeline đang ở chế độ chỉ xem. Chức năng cập nhật và lịch sử chưa sẵn sàng; vui lòng liên hệ quản trị viên.</p>}
      <div className="timeline-tabs" role="tablist" aria-label="Nội dung tiến độ hồ sơ" ref={tabBar} onKeyDown={tabKeys}>{tabs.map(([key, label]) => <button key={key} id={`${tabId}-${key}`} data-tab={key} role="tab" type="button" aria-selected={activeTab === key} aria-controls={`${tabId}-panel-${key}`} tabIndex={activeTab === key ? 0 : -1} onClick={() => navigate(key, null, false)}>{label}</button>)}</div>
      <div role="tabpanel" id={`${tabId}-panel-progress`} aria-labelledby={`${tabId}-progress`} hidden={activeTab !== 'progress'} tabIndex={0}>
        <div className="dossier-dashboard hp-dossier-detail role-progress">
          <div id="dossier-panel-progress">
            <DossierTimeline autoOpenProcessing={false} hoSoId={hoSoId} viewState={[stageViews, setStageViews]} progress={{ data, revision, reload: saved }} onHistory={() => navigate('history')}
              documentsPath={`/${user.role === 'STAFF' ? 'staff' : 'hoc-sinh'}/ho-so/${hoSoId}/giay-to`}
              documentsLabel={user.role === 'STUDENT' ? 'Xem giấy tờ' : 'Xử lý giấy tờ'} />
          </div>
        </div>
      </div>
      <div role="tabpanel" id={`${tabId}-panel-history`} aria-labelledby={`${tabId}-history`} hidden={activeTab !== 'history'} tabIndex={0}>
        {historyVisited && <DossierJournal hoSoId={hoSoId} />}
      </div>
      <div role="tabpanel" id={`${tabId}-panel-contract`} aria-labelledby={`${tabId}-contract`} hidden={activeTab !== 'contract'} tabIndex={0}>
        {activeTab === 'contract' && <HopDongPanel hoSoId={hoSoId} />}
      </div>
      {!!editNodes.length && <div role="tabpanel" id={`${tabId}-panel-edit`} aria-labelledby={`${tabId}-edit`} hidden={activeTab !== 'edit'} tabIndex={0}>
        <div className="timeline-tab-heading"><h3>Cập nhật tiến độ</h3><p>Chọn giai đoạn cần thao tác. Mỗi lần lưu được ghi nhận trong lịch sử.</p></div>
        <StagePicker id={`${tabId}-edit-select`} label="Giai đoạn cần cập nhật" nodes={editNodes} value={editNode?.ma_giai_doan || ''} onChange={setEditCode} />
        {editNode ? <CapNhatTienDoForm key={`${editNode.id}-${revision}`} hoSoId={hoSoId} node={editNode} onSaved={saved} onReload={reload} onClose={() => setEditCode('')} /> : <p className="timeline-empty">Chọn một giai đoạn ở trên để bắt đầu cập nhật.</p>}
        <p className="timeline-footnote">Bước tổng hợp được tính từ giấy tờ hoặc các bước con. Cập nhật dữ liệu tại từng mục tương ứng.</p>
      </div>}
    </>}
  </section>
}

function Overview({ data }) {
  const { user } = useAuth()
  const count = stageCounts(data.items)
  return <div className="timeline-overview">
    <div className="timeline-identity"><div><span className="timeline-file-code">{data.ho_so.ma_ho_so}</span><h3>{data.ho_so.ho_ten}</h3></div><div className="timeline-file-state"><span>Trạng thái hồ sơ</span><strong>{trangThaiHoSo[data.ho_so.trang_thai]}</strong>{!data.quyen.can_cap_nhat && <small>{user.role === 'STUDENT' && data.ho_so.trang_thai === 'DANG_XU_LY' ? 'HP cập nhật tiến độ' : 'Chỉ xem'}</small>}</div></div>
    <div className="timeline-metrics"><div><strong>{data.tong_hop.so_giai_doan_hoan_thanh}<small> / {data.tong_hop.so_giai_doan_ap_dung ?? data.items.length}</small></strong><span>Giai đoạn hoàn thành</span></div><div><strong>{count.PROCESSING}</strong><span>Đang thực hiện</span></div><div><strong>{count.NEEDS_SUPPLEMENT}</strong><span>Cần bổ sung</span></div><div><strong>{count.NOT_STARTED}</strong><span>Chưa bắt đầu</span></div></div>
    <div className="timeline-ratio">{hasPercent(data.tong_hop.phan_tram) ? <><strong>Tiến độ tổng: {percent(data.tong_hop.phan_tram)}</strong><progress className="timeline-progress" max="100" value={data.tong_hop.phan_tram} aria-label="Tiến độ tổng" /></> : <p>Chưa đủ cơ sở tính tỷ lệ tổng. Theo dõi trạng thái thực tế của từng giai đoạn bên dưới.</p>}
    </div>
  </div>
}

function StagePicker({ id, label, nodes, value, onChange }) {
  return <div className="timeline-picker"><label className="form-label" htmlFor={id}>{label}</label><select className="form-select" id={id} value={value} onChange={(event) => onChange(event.target.value)}><option value="">Chọn giai đoạn</option>{nodes.map((node) => <option key={node.ma_giai_doan} value={node.ma_giai_doan}>{node.ten_giai_doan} · {states[node.trang_thai_hieu_luc] || 'Chưa đủ dữ liệu'}</option>)}</select></div>
}
