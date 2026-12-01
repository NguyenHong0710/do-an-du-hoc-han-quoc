import { useEffect, useRef, useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { useAdminStageUI } from './StagePresentationContext.js'
import { StageIcon, StageNumber } from './StagePresentation.jsx'
import CapNhatTienDoForm from './CapNhatTienDoForm.jsx'
import { SchoolJourneyStage } from './SchoolJourneyPanel.jsx'
import { date, states, percent } from './tienDo.js'
import Buoc02Panel from '../registrations/Buoc02Panel.jsx'
import DangKyTruongPanel from '../registrations/DangKyTruongPanel.jsx'

export function Stage({ node, number, stageViews, onViewChange, onNavigate, workspace, documentsPath, documentsLabel = 'Xử lý giấy tờ' }) {
  const adminStageUI = useAdminStageUI()
  const view = stageViews[node.ma_giai_doan]
  const state = node.trang_thai_hieu_luc || 'UNKNOWN'
  const editing = workspace?.editingCode === node.ma_giai_doan
  if (node.quy_trinh_truong) return <SchoolJourneyStage node={node} number={number} view={view} onViewChange={onViewChange} />
  if (node.buoc02_san_sang && ['TU_VAN_CHON_TRUONG','NOP_HO_SO_TRUONG'].includes(node.ma_giai_doan)) return <SchoolStage node={node} number={number} view={view} onViewChange={onViewChange} onNavigate={onNavigate} workspace={workspace} />
  if (node.ma_giai_doan === 'CHUAN_BI_XU_LY_GIAY_TO') return <li className={`timeline-stage timeline-stage-${state}`}><details open={view?.open} onToggle={event => { if (event.target === event.currentTarget) onViewChange(node.ma_giai_doan, 'open', event.currentTarget.open) }}><summary><StageNumber number={number} state={state}/><span className="timeline-name">Chuẩn bị hồ sơ</span><span className={`timeline-status timeline-${state}`}>{states[node.trang_thai_hieu_luc] || 'Chưa thực hiện'}</span></summary><ol className="timeline-list timeline-children">{[...node.buoc_con].sort((a,b) => step03Order.indexOf(a.ma_giai_doan)-step03Order.indexOf(b.ma_giai_doan)).map(child => <li className={"b03-stage-line" + (adminStageUI ? " hp-child-" + (child.trang_thai_hieu_luc || "UNKNOWN") : "")} key={child.ma_giai_doan}><strong>{adminStageUI && <StageIcon name={{ CHUAN_BI_GIAY_TO: 'document', DICH_THUAT_HO_SO: 'edit', XIN_TEM_VANG: 'stamp', XIN_TEM_TIM: 'stamp', HOAN_THIEN_HO_SO: 'check' }[child.ma_giai_doan]}/>} {step03Names[child.ma_giai_doan] || child.ten_giai_doan}</strong><span>{states[child.trang_thai_hieu_luc] || 'Chưa thực hiện'}</span></li>)}</ol><p className="px-3">{documentsPath ? <Link to={documentsPath} className={adminStageUI ? 'btn btn-primary hp-stage-documents' : undefined}>{adminStageUI && <StageIcon name="document"/>}{documentsLabel}</Link> : workspace ? <a href="#giay-to-ho-so" className={adminStageUI ? 'btn btn-primary hp-stage-documents' : undefined}>{adminStageUI && <StageIcon name="document"/>}{adminStageUI ? 'Xử lý giấy tờ' : 'Mở giấy tờ để xử lý'}</a> : <Link to={documentsPath || "../giay-to"} relative="path">Mở giấy tờ để xử lý</Link>}</p></details></li>
  return <li className={`timeline-stage timeline-stage-${state}`}><details open={view?.open ?? Boolean(workspace && workspace.autoOpenProcessing !== false && state === 'PROCESSING')} onToggle={(event) => {
    // A child step's toggle must not change the parent step's open state.
    if (event.target === event.currentTarget) onViewChange(node.ma_giai_doan, 'open', event.currentTarget.open)
  }}><summary><StageNumber number={number} state={state}/><span className="timeline-name">{node.ten_giai_doan}{!!node.buoc_con.length && <small>{node.buoc_con.length} bước chi tiết</small>}</span><span className={`timeline-status timeline-${node.trang_thai_hieu_luc || 'UNKNOWN'}`}>{node.ma_giai_doan === 'TIEP_NHAN_HO_SO' && state === 'COMPLETED' ? 'Đã tiếp nhận hồ sơ' : states[node.trang_thai_hieu_luc] || 'Chưa đủ dữ liệu'}</span></summary>
    <div className="timeline-detail">
      {adminStageUI && node.ma_giai_doan === 'TIEP_NHAN_HO_SO' && node.cach_xac_dinh !== 'THU_CONG' && <dl className="timeline-dates hp-reception-facts"><div><dt>Trạng thái tiếp nhận</dt><dd>{states[node.trang_thai_hieu_luc] || 'Chưa đủ dữ liệu'}</dd></div><div><dt>Thời gian tiếp nhận</dt><dd>{date(node.ngay_hoan_thanh)}</dd></div><div><dt>Cập nhật gần nhất</dt><dd>{date(node.cap_nhat_luc)}</dd></div></dl>}
      {node.noi_dung_cong_khai && <p className="timeline-note"><strong>{node.trang_thai_hieu_luc === 'NEEDS_SUPPLEMENT' ? 'Việc cần bổ sung: ' : 'Thông tin: '}</strong>{node.noi_dung_cong_khai}</p>}
      {node.cach_xac_dinh === 'THU_CONG' ? <>
        <dl className="timeline-dates"><div><dt>Bắt đầu</dt><dd>{date(node.ngay_bat_dau)}</dd></div><div><dt>Hoàn thành</dt><dd>{date(node.ngay_hoan_thanh)}</dd></div><div><dt>Cập nhật tiến độ</dt><dd>{date(node.cap_nhat_luc)}</dd></div></dl>
        {node.ghi_chu && <p className="timeline-note"><strong>Ghi chú nội bộ: </strong>{node.ghi_chu}</p>}{node.ly_do_khong_ap_dung && <p className="timeline-note"><strong>Lý do không áp dụng (nội bộ): </strong>{node.ly_do_khong_ap_dung}</p>}
      </> : <><p>{node.cach_xac_dinh === 'TU_THANH_TOAN' ? 'Đã hoàn tất ký hợp đồng và xác nhận thanh toán đợt 1.' : node.cach_xac_dinh === 'TU_GIAY_TO' ? 'Tính từ Giấy tờ hồ sơ.' : 'Tính từ năm bước con.'} Tỷ lệ: {percent(node.phan_tram)}</p>{node.phan_tram == null && node.phan_tram_tam_tinh != null && <p>Tỷ lệ giấy tờ tạm tính: {percent(node.phan_tram_tam_tinh)}. Chưa xác nhận hoàn thành.</p>}</>}
      {['TU_VAN_CHON_TRUONG', 'NOP_HO_SO_TRUONG', 'PHONG_VAN_TRUONG'].includes(node.ma_giai_doan) && <p className="small text-muted">Lịch nộp/phỏng vấn, kết quả và trường chính thức nằm ở mục Đăng ký trường; không tự thay trạng thái bước này.</p>}
      {node.canh_bao.map((warning) => <p className="text-warning-emphasis" key={warning.ma}>{warning.noi_dung}</p>)}
      <div className="timeline-actions">{node.can_cap_nhat && !node.quy_trinh_buoc03 && !editing && <button type="button" className="btn btn-primary btn-sm" onClick={() => onNavigate('edit', node.ma_giai_doan)}>Cập nhật</button>}</div>
      {editing && node.can_cap_nhat && !node.quy_trinh_buoc03 && <CapNhatTienDoForm hoSoId={workspace.hoSoId} node={node} onSaved={workspace.onSaved} onReload={workspace.onReload} onClose={() => onNavigate('edit', '')} />}
      {!!node.buoc_con.length && <ol className="timeline-list timeline-children">{node.buoc_con.map((child) => <Stage key={child.ma_giai_doan} node={child} number={`${number}.${child.thu_tu}`} stageViews={stageViews} onViewChange={onViewChange} onNavigate={onNavigate} workspace={workspace} documentsPath={documentsPath} documentsLabel={documentsLabel} />)}</ol>}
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
  return <li className={`timeline-stage timeline-stage-${node.trang_thai_hieu_luc}`} id={id} ref={ref}><details open={open} onToggle={e=>{if(e.target!==e.currentTarget)return;setOverride({key:locationKey,open:e.currentTarget.open});onViewChange(node.ma_giai_doan,'open',e.currentTarget.open);if(e.currentTarget.open)setVisited(true)}}><summary><StageNumber number={number} state={node.trang_thai_hieu_luc}/><span className="timeline-name">{choice?'Lựa chọn trường đăng ký':'Nộp hồ sơ cho trường'}</span><span className={`timeline-status timeline-${node.trang_thai_hieu_luc}`}>{states[node.trang_thai_hieu_luc] || 'Chưa xác định'}</span></summary>
    {(visited || open) && (choice ? <Buoc02Panel key={node.ho_so_id} hoSoId={node.ho_so_id}/> : <div className="p-3"><Link to="#buoc-02">Xem lựa chọn tại Bước 02</Link>{node.canh_bao.filter(w=>w.ma!=='CHO_BUOC03').map(w=><p className="alert alert-warning" key={w.ma}>{w.noi_dung}</p>)}<DangKyTruongPanel embedded workflow hoSoId={node.ho_so_id} onOfficialChanged={workspace?.onOfficialChanged}/>{node.can_cap_nhat && <div className="mt-3"><button type="button" className="btn btn-outline-primary" onClick={()=>onNavigate('edit',node.ma_giai_doan)}>Cập nhật tiến độ Bước 04</button>{workspace?.editingCode === node.ma_giai_doan && <CapNhatTienDoForm hoSoId={node.ho_so_id} node={node} onSaved={workspace.onSaved} onReload={workspace.onReload} onClose={()=>onNavigate('edit','')}/>}</div>}</div>)}
  </details></li>
}
