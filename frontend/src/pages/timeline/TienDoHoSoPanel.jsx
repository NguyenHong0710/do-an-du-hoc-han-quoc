import { useEffect, useId, useRef, useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { loadDossierTimeline, invalidateTimeline } from '../../api/dossierTimeline.js'
import { watchHoSoSources } from '../../api/hoSoEvents.js'
import { useAuth } from '../../components/AuthContext.js'
import { trangThaiHoSo } from '../admin/hoSo.js'
import CapNhatTienDoForm from './CapNhatTienDoForm.jsx'
import DossierJournal from './DossierJournal.jsx'
import { date, states, percent, hasPercent, flattenStages, stageCounts } from './tienDo.js'
import './timeline.css'
import Buoc02Panel from '../registrations/Buoc02Panel.jsx'
import DangKyTruongPanel from '../registrations/DangKyTruongPanel.jsx'
import HopDongPanel from '../contracts/HopDongPanel.jsx'

const documents = { NOT_SUBMITTED: 'Chưa nộp', SUBMITTED: 'Đã nộp', PROCESSING: 'Đang xử lý', COMPLETED: 'Đã duyệt', NEEDS_SUPPLEMENT: 'Cần bổ sung', NOT_REQUIRED: 'Được miễn' }
const registrations = { CHUAN_BI: 'Đang chuẩn bị', DA_NOP: 'Đã nộp', CHO_PHONG_VAN: 'Chờ phỏng vấn', DAU: 'Đậu tuyển sinh', TRUOT: 'Trượt', RUT: 'Đã rút' }

export default function TienDoHoSoPanel({ hoSoId }) {
  return <Timeline key={hoSoId} hoSoId={hoSoId} />
}

function Timeline({ hoSoId }) {
  const { user } = useAuth()
  const { hash } = useLocation()
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [revision, setRevision] = useState(0)
  const [notice, setNotice] = useState('')
  const [stageViews, setStageViews] = useState({})
  const [tab, setTab] = useState(hash === '#hop-dong-thanh-toan' ? 'contract' : 'progress')
  const [tabHash, setTabHash] = useState(hash)
  const [historyVisited, setHistoryVisited] = useState(false)
  const [editCode, setEditCode] = useState('')
  const tabId = useId()
  const tabBar = useRef(null)
  useEffect(() => watchHoSoSources(hoSoId, () => {
    invalidateTimeline(hoSoId); setError(''); setEditCode(''); setRevision((value) => value + 1)

  }), [hoSoId])
  function changeStageView(code, field, value) {
    setStageViews((views) => Boolean(views[code]?.[field]) === value ? views : {
      ...views, [code]: { ...views[code], [field]: value },
    })
  }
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
  const activeTab = hash !== tabHash && hash === '#hop-dong-thanh-toan' ? 'contract' : hash !== tabHash && ['#buoc-02','#buoc-04','#dang-ky-truong'].includes(hash) ? 'progress' : tab === 'edit' && !editNodes.length ? 'progress' : tab
  const tabs = [['progress', 'Tiến độ'], ['contract', 'Hợp đồng & Thanh toán'], ['history', 'Nhật ký hồ sơ'], ...(editNodes.length ? [['edit', 'Cập nhật tiến độ']] : []), ['sources', 'Giấy tờ & trường']]
  function navigate(next, code, focus = true) {
    if (next === 'history') setHistoryVisited(true)
    if (next === 'edit' && code) setEditCode(code)
    setTab(next); setTabHash(hash)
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
    <header className="timeline-heading"><div><p className="timeline-eyebrow">HÀNH TRÌNH DU HỌC</p><h2>Tiến độ hồ sơ</h2><p>Theo dõi từng bước, chủ động hành trình của bạn.</p></div><button type="button" className="btn timeline-reload" onClick={reload}><span aria-hidden="true">↻</span> Tải lại tiến độ</button></header>
    {notice && <p className="alert alert-success" role="status">{notice}</p>}
    {error ? <p className="alert alert-danger" role="alert">{error}</p> : !data ? <div className="timeline-loading" role="status">Đang tải tiến độ…</div> : <>
      <Overview data={data} />
      {!!data.canh_bao.length && <details className="timeline-warnings"><summary><span aria-hidden="true">!</span><strong>{data.canh_bao.length} thông tin cần rà soát</strong><span className="timeline-warning-hint">Xem chi tiết</span></summary><ul>{data.canh_bao.map((warning) => <li key={warning.ma + (warning.giai_doan || '')}>{warning.noi_dung}{warning.giai_doan && ` (${nodes.find((node) => node.ma_giai_doan === warning.giai_doan)?.ten_giai_doan || 'Bước tiến độ'})`}</li>)}</ul></details>}
      {!data.quyen.t2_san_sang && user.role !== 'STUDENT' && <p className="alert alert-info">Timeline đang ở chế độ chỉ xem. Chức năng cập nhật và lịch sử chưa sẵn sàng; vui lòng liên hệ quản trị viên.</p>}
      <div className="timeline-tabs" role="tablist" aria-label="Nội dung tiến độ hồ sơ" ref={tabBar} onKeyDown={tabKeys}>{tabs.map(([key, label]) => <button key={key} id={`${tabId}-${key}`} data-tab={key} role="tab" type="button" aria-selected={activeTab === key} aria-controls={`${tabId}-panel-${key}`} tabIndex={activeTab === key ? 0 : -1} onClick={() => navigate(key, null, false)}>{label}</button>)}</div>
      <div role="tabpanel" id={`${tabId}-panel-progress`} aria-labelledby={`${tabId}-progress`} hidden={activeTab !== 'progress'} tabIndex={0}>
        <div className="timeline-workspace">
          <div className="timeline-journey"><div className="timeline-section-heading"><h3>Các giai đoạn xử lý</h3><span>{data.items.length} giai đoạn chính</span></div>
            <ol className="timeline-list">{data.items.map((node) => <Stage key={node.ma_giai_doan} node={node} number={String(node.thu_tu).padStart(2, '0')} stageViews={stageViews} onViewChange={changeStageView} onNavigate={navigate} />)}</ol>
          </div>
          <CurrentWork data={data} onNavigate={navigate} />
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
      <div role="tabpanel" id={`${tabId}-panel-sources`} aria-labelledby={`${tabId}-sources`} hidden={activeTab !== 'sources'} tabIndex={0}>
        <div className="timeline-tab-heading"><h3>Giấy tờ & trường</h3><p>Thông tin liên quan để đối chiếu với tiến độ hồ sơ.</p></div><Sources data={data} user={user} hoSoId={hoSoId} />
      </div>
    </>}
  </section>
}

function Overview({ data }) {
  const count = stageCounts(data.items)
  return <div className="timeline-overview">
    <div className="timeline-identity"><div><span className="timeline-file-code">{data.ho_so.ma_ho_so}</span><h3>{data.ho_so.ho_ten}</h3></div><div className="timeline-file-state"><span>Trạng thái hồ sơ</span><strong>{trangThaiHoSo[data.ho_so.trang_thai]}</strong>{!data.quyen.can_cap_nhat && <small>Chỉ xem</small>}</div></div>
    <div className="timeline-metrics"><div><strong>{data.tong_hop.so_giai_doan_hoan_thanh}<small> / {data.tong_hop.so_giai_doan_ap_dung ?? data.items.length}</small></strong><span>Giai đoạn hoàn thành</span></div><div><strong>{count.PROCESSING}</strong><span>Đang thực hiện</span></div><div><strong>{count.NEEDS_SUPPLEMENT}</strong><span>Cần bổ sung</span></div><div><strong>{count.NOT_STARTED}</strong><span>Chưa bắt đầu</span></div></div>
    <div className="timeline-ratio">{hasPercent(data.tong_hop.phan_tram) ? <><strong>Tiến độ tổng: {percent(data.tong_hop.phan_tram)}</strong><progress className="timeline-progress" max="100" value={data.tong_hop.phan_tram} aria-label="Tiến độ tổng" /></> : <p>Chưa đủ cơ sở tính tỷ lệ tổng. Theo dõi trạng thái thực tế của từng giai đoạn bên dưới.</p>}
      <details><summary>Cách đọc tiến độ</summary><p>Tính theo {data.items.length} giai đoạn chính, không đếm lại bước con. {data.tong_hop.so_giai_doan_khong_ap_dung} giai đoạn không áp dụng được loại khỏi tỷ lệ. Đã khởi tạo {data.tong_hop.so_ban_ghi_da_khoi_tao}/18 bước.{data.tong_hop.so_giai_doan_ap_dung == null && ' Chưa đủ dữ liệu để xác định số giai đoạn áp dụng.'} Trạng thái đóng hồ sơ không có nghĩa đã hoàn thành tiến độ.</p></details>
    </div>
  </div>
}

function CurrentWork({ data, onNavigate }) {
  const active = data.items.filter((node) => ['PROCESSING', 'NEEDS_SUPPLEMENT'].includes(node.trang_thai_hieu_luc))
  return <aside className="timeline-current" aria-label="Công việc hiện tại"><p className="timeline-eyebrow">CÔNG VIỆC HIỆN TẠI</p>
    {active.length ? active.map((node) => <div className="timeline-current-item" key={node.ma_giai_doan}><span className={`timeline-status timeline-${node.trang_thai_hieu_luc}`}>{states[node.trang_thai_hieu_luc]}</span><h3>{node.ten_giai_doan}</h3>{node.ngay_bat_dau && <p>Bắt đầu: {date(node.ngay_bat_dau)}</p>}{node.ma_giai_doan !== 'CHUAN_BI_XU_LY_GIAY_TO' && node.noi_dung_cong_khai && <p className="timeline-note">{node.noi_dung_cong_khai}</p>}{node.can_cap_nhat && !node.quy_trinh_buoc03 && <button type="button" className="btn btn-primary btn-sm" onClick={() => onNavigate('edit', node.ma_giai_doan)}>Cập nhật giai đoạn</button>}</div>) : <p>Chưa có giai đoạn đang thực hiện hoặc cần bổ sung.</p>}
    <div className="timeline-current-note"><strong>Thông tin liên quan</strong><p>{data.giay_to.so_hoan_thanh}/{data.giay_to.so_ap_dung} giấy tờ áp dụng đã duyệt</p><button type="button" className="timeline-text-button" onClick={() => onNavigate('sources')}>Xem giấy tờ & trường <span aria-hidden="true">→</span></button></div>
  </aside>
}

function StagePicker({ id, label, nodes, value, onChange }) {
  return <div className="timeline-picker"><label className="form-label" htmlFor={id}>{label}</label><select className="form-select" id={id} value={value} onChange={(event) => onChange(event.target.value)}><option value="">Chọn giai đoạn</option>{nodes.map((node) => <option key={node.ma_giai_doan} value={node.ma_giai_doan}>{node.ten_giai_doan} · {states[node.trang_thai_hieu_luc] || 'Chưa đủ dữ liệu'}</option>)}</select></div>
}

function Sources({ data, user, hoSoId }) {
  const base = user.role === 'STAFF' ? '/staff' : '/hoc-sinh'
  return <div className="timeline-sources">
        <section className="timeline-source"><h3>Giấy tờ hồ sơ</h3><p>{data.giay_to.so_hoan_thanh}/{data.giay_to.so_ap_dung} giấy tờ áp dụng đã duyệt · {data.giay_to.so_mien} được miễn</p>
          <p>{data.buoc_03?.hoan_thanh ? 'Bước 03 đã hoàn thành hợp lệ.' : 'Xem danh sách và các việc cần hoàn tất tại mục Giấy tờ hồ sơ.'}</p>
          {!data.giay_to.items.length ? <p>Chưa có danh sách giấy tờ.</p> : <details><summary>Xem {data.giay_to.items.length} đầu mục giấy tờ</summary><ul className="timeline-source-list">{data.giay_to.items.map((doc) => <li key={doc.id}><strong>{doc.ten_loai || 'Giấy tờ'}</strong> — {documents[doc.trang_thai] || 'Cần rà soát'}{doc.trang_thai === 'NEEDS_SUPPLEMENT' && <p className="timeline-note">Cần bổ sung: {doc.noi_dung_yeu_cau_bo_sung || 'Liên hệ nhân viên phụ trách để được hướng dẫn.'}</p>}{doc.trang_thai === 'NOT_REQUIRED' && doc.ly_do_khong_yeu_cau && <p className="timeline-note">Lý do miễn: {doc.ly_do_khong_yeu_cau}</p>}</li>)}</ul></details>}
          {user.role === 'ADMIN' ? <a href="#giay-to-ho-so">Xem mục Giấy tờ hồ sơ</a> : <Link to={`${base}/ho-so/${hoSoId}/giay-to`}>Xem mục Giấy tờ hồ sơ{user.role === 'STAFF' ? '' : ''}</Link>}
        </section>
        <section className="timeline-source"><h3>Đăng ký trường</h3><p className="small text-muted">Kết quả từng trường không tự thay đổi tiến độ tổng thể, giấy tờ, invoice hoặc visa.</p>
          {data.dang_ky_truong.can_ra_soat_lien_ket_cu && <p className="alert alert-warning">Liên kết trường cũ cần được rà soát; chưa xác nhận trường chính thức.</p>}
          {!data.dang_ky_truong.dang_ky_chinh_thuc_id && <p>Chưa có trường chính thức được xác nhận.</p>}
          {!data.dang_ky_truong.items.length ? <p>Chưa có đăng ký trường.</p> : data.dang_ky_truong.items.map((row) => <details className="timeline-registration" key={row.id}><summary>{row.ten_truong} — {registrations[row.trang_thai] || row.trang_thai}{data.dang_ky_truong.dang_ky_chinh_thuc_id === row.id && <span className="badge text-bg-success ms-2">Trường chính thức</span>}</summary>
            <p>{row.ten_chuong_trinh} · {row.he_du_hoc} · Kỳ {row.thang_nhap_hoc}/{row.nam_tuyen_sinh}</p><dl><dt>Ngày nộp thực tế</dt><dd>{date(row.ngay_nop)}</dd><dt>Lịch phỏng vấn</dt><dd>{date(row.ngay_phong_van)}</dd><dt>Ngày kết quả</dt><dd>{date(row.ngay_ket_qua)}</dd></dl>
            {row.noi_dung_ket_qua && <p className="timeline-note">{row.noi_dung_ket_qua}</p>}{row.trang_thai === 'DAU' && !row.ngay_phong_van && <p>Đã đậu tuyển sinh; chưa có thông tin lịch phỏng vấn.</p>}
          </details>)}
          <Link to={data.buoc_02?.san_sang ? '#buoc-02' : user.role === 'ADMIN' ? '#dang-ky-truong' : `${base}/ho-so/${hoSoId}/dang-ky-truong`}>{data.buoc_02?.san_sang ? 'Mở lựa chọn trường · Bước 02' : 'Xem mục Đăng ký trường'}</Link>
        </section>
      </div>
}

export function Stage({ node, number, stageViews, onViewChange, onNavigate, workspace, documentsPath }) {
  const view = stageViews[node.ma_giai_doan]
  const state = node.trang_thai_hieu_luc || 'UNKNOWN'
  const editing = workspace?.editingCode === node.ma_giai_doan
  if (node.buoc02_san_sang && ['TU_VAN_CHON_TRUONG','NOP_HO_SO_TRUONG'].includes(node.ma_giai_doan)) return <SchoolStage node={node} number={number} view={view} onViewChange={onViewChange} onNavigate={onNavigate} workspace={workspace} />
  if (node.ma_giai_doan === 'CHUAN_BI_XU_LY_GIAY_TO') return <li className={`timeline-stage timeline-stage-${state}`}><details open={view?.open} onToggle={event => { if (event.target === event.currentTarget) onViewChange(node.ma_giai_doan, 'open', event.currentTarget.open) }}><summary><span className="timeline-number">{number}</span><span className="timeline-name">Chuẩn bị hồ sơ</span><span className={`timeline-status timeline-${state}`}>{states[node.trang_thai_hieu_luc] || 'Chưa thực hiện'}</span></summary><ol className="timeline-list timeline-children">{[...node.buoc_con].sort((a,b) => step03Order.indexOf(a.ma_giai_doan)-step03Order.indexOf(b.ma_giai_doan)).map(child => <li className="b03-stage-line" key={child.ma_giai_doan}><strong>{step03Names[child.ma_giai_doan] || child.ten_giai_doan}</strong><span>{states[child.trang_thai_hieu_luc] || 'Chưa thực hiện'}</span></li>)}</ol><p className="px-3">{workspace ? <a href="#giay-to-ho-so">Mở giấy tờ để xử lý</a> : <Link to={documentsPath || "../giay-to"} relative="path">Mở giấy tờ để xử lý</Link>}</p></details></li>
  return <li className={`timeline-stage timeline-stage-${state}`}><details open={view?.open ?? Boolean(workspace && state === 'PROCESSING')} onToggle={(event) => {
    // A child step's toggle must not change the parent step's open state.
    if (event.target === event.currentTarget) onViewChange(node.ma_giai_doan, 'open', event.currentTarget.open)
  }}><summary><span className="timeline-number" aria-label={`Bước ${number}`}>{state === 'COMPLETED' ? <span aria-hidden="true">✓</span> : number}</span><span className="timeline-name">{node.ten_giai_doan}{!!node.buoc_con.length && <small>{node.buoc_con.length} bước chi tiết</small>}</span><span className={`timeline-status timeline-${node.trang_thai_hieu_luc || 'UNKNOWN'}`}>{states[node.trang_thai_hieu_luc] || 'Chưa đủ dữ liệu'}</span></summary>
    <div className="timeline-detail">
      {node.noi_dung_cong_khai && <p className="timeline-note"><strong>{node.trang_thai_hieu_luc === 'NEEDS_SUPPLEMENT' ? 'Việc cần bổ sung: ' : 'Thông tin: '}</strong>{node.noi_dung_cong_khai}</p>}
      {node.cach_xac_dinh === 'THU_CONG' ? <>
        <dl className="timeline-dates"><div><dt>Bắt đầu</dt><dd>{date(node.ngay_bat_dau)}</dd></div><div><dt>Hoàn thành</dt><dd>{date(node.ngay_hoan_thanh)}</dd></div><div><dt>Cập nhật tiến độ</dt><dd>{date(node.cap_nhat_luc)}</dd></div></dl>
        {node.ghi_chu && <p className="timeline-note"><strong>Ghi chú nội bộ: </strong>{node.ghi_chu}</p>}{node.ly_do_khong_ap_dung && <p className="timeline-note"><strong>Lý do không áp dụng (nội bộ): </strong>{node.ly_do_khong_ap_dung}</p>}
      </> : <><p>{node.cach_xac_dinh === 'TU_GIAY_TO' ? 'Tính từ Giấy tờ hồ sơ.' : 'Tính từ năm bước con.'} Tỷ lệ: {percent(node.phan_tram)}</p>{node.phan_tram == null && node.phan_tram_tam_tinh != null && <p>Tỷ lệ giấy tờ tạm tính: {percent(node.phan_tram_tam_tinh)}. Chưa xác nhận hoàn thành.</p>}</>}
      {['TU_VAN_CHON_TRUONG', 'NOP_HO_SO_TRUONG', 'PHONG_VAN_TRUONG'].includes(node.ma_giai_doan) && <p className="small text-muted">Lịch nộp/phỏng vấn, kết quả và trường chính thức nằm ở mục {workspace ? 'Đăng ký trường' : 'Giấy tờ & trường'}; không tự thay trạng thái bước này.</p>}
      {node.canh_bao.map((warning) => <p className="text-warning-emphasis" key={warning.ma}>{warning.noi_dung}</p>)}
      <div className="timeline-actions">{node.can_cap_nhat && !node.quy_trinh_buoc03 && !editing && <button type="button" className="btn btn-primary btn-sm" onClick={() => onNavigate('edit', node.ma_giai_doan)}>Cập nhật</button>}</div>
      {editing && node.can_cap_nhat && !node.quy_trinh_buoc03 && <CapNhatTienDoForm hoSoId={workspace.hoSoId} node={node} onSaved={workspace.onSaved} onReload={workspace.onReload} onClose={() => onNavigate('edit', '')} />}
      {!!node.buoc_con.length && <ol className="timeline-list timeline-children">{node.buoc_con.map((child) => <Stage key={child.ma_giai_doan} node={child} number={`${number}.${child.thu_tu}`} stageViews={stageViews} onViewChange={onViewChange} onNavigate={onNavigate} workspace={workspace} documentsPath={documentsPath} />)}</ol>}
    </div>
  </details></li>
}


const step03Order = ['CHUAN_BI_GIAY_TO','DICH_THUAT_HO_SO','XIN_TEM_VANG','XIN_TEM_TIM','HOAN_THIEN_HO_SO']
const step03Names = { CHUAN_BI_GIAY_TO:'Chuẩn bị giấy tờ',DICH_THUAT_HO_SO:'Dịch thuật công chứng',XIN_TEM_VANG:'Xin tem vàng',XIN_TEM_TIM:'Xin tem tím',HOAN_THIEN_HO_SO:'Hoàn thiện hồ sơ' }

function SchoolStage({ node, number, view, onViewChange, onNavigate, workspace }) {
  const { hash, key: locationKey } = useLocation()
  const choice = node.ma_giai_doan === 'TU_VAN_CHON_TRUONG'
  const id = choice ? 'buoc-02' : 'buoc-04'
  const [visited,setVisited] = useState(false)
  const [override,setOverride] = useState(null)
  const linked = hash === `#${id}` || (choice && hash === '#dang-ky-truong')
  const open = override?.key === locationKey ? override.open : linked || (view?.open ?? false)
  const ref = useRef(null)
  useEffect(() => { if (linked) ref.current?.scrollIntoView({block:'start'}) }, [linked,locationKey])
  return <li className={`timeline-stage timeline-stage-${node.trang_thai_hieu_luc}`} id={id} ref={ref}><details open={open} onToggle={e=>{if(e.target!==e.currentTarget)return;setOverride({key:locationKey,open:e.currentTarget.open});onViewChange(node.ma_giai_doan,'open',e.currentTarget.open);if(e.currentTarget.open)setVisited(true)}}><summary><span className="timeline-number">{number}</span><span className="timeline-name">{choice?'Lựa chọn trường đăng ký':'Nộp hồ sơ cho trường'}</span><span className={`timeline-status timeline-${node.trang_thai_hieu_luc}`}>{states[node.trang_thai_hieu_luc] || 'Chưa xác định'}</span></summary>
    {(visited || open) && (choice ? <Buoc02Panel key={node.ho_so_id} hoSoId={node.ho_so_id}/> : <div className="p-3"><Link to="#buoc-02">Xem lựa chọn tại Bước 02</Link>{node.canh_bao.filter(w=>w.ma!=='CHO_BUOC03').map(w=><p className="alert alert-warning" key={w.ma}>{w.noi_dung}</p>)}<DangKyTruongPanel embedded workflow hoSoId={node.ho_so_id} onOfficialChanged={workspace?.onOfficialChanged}/>{node.can_cap_nhat && <div className="mt-3"><button type="button" className="btn btn-outline-primary" onClick={()=>onNavigate('edit',node.ma_giai_doan)}>Cập nhật tiến độ Bước 04</button>{workspace?.editingCode === node.ma_giai_doan && <CapNhatTienDoForm hoSoId={node.ho_so_id} node={node} onSaved={workspace.onSaved} onReload={workspace.onReload} onClose={()=>onNavigate('edit','')}/>}</div>}</div>)}
  </details></li>
}
