import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import { watchHoSoSources } from '../../api/hoSoEvents.js'
import { useAuth } from '../../components/AuthContext.js'
import { trangThaiHoSo } from '../admin/hoSo.js'
import CapNhatTienDoForm from './CapNhatTienDoForm.jsx'
import LichSuTienDo from './LichSuTienDo.jsx'
import { date, states } from './tienDo.js'
import './timeline.css'

const documents = { NOT_SUBMITTED: 'Chưa nộp', SUBMITTED: 'Đã nộp', PROCESSING: 'Đang xử lý', COMPLETED: 'Đã duyệt', NEEDS_SUPPLEMENT: 'Cần bổ sung', NOT_REQUIRED: 'Được miễn' }
const registrations = { CHUAN_BI: 'Đang chuẩn bị', DA_NOP: 'Đã nộp', CHO_PHONG_VAN: 'Chờ phỏng vấn', DAU: 'Đậu tuyển sinh', TRUOT: 'Trượt', RUT: 'Đã rút' }
const percent = (value) => value == null ? 'Chưa xác định' : `${value.toLocaleString('vi-VN', { maximumFractionDigits: 2 })}%`

export default function TienDoHoSoPanel({ hoSoId }) {
  return <Timeline key={hoSoId} hoSoId={hoSoId} />
}

function Timeline({ hoSoId }) {
  const { user } = useAuth()
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [revision, setRevision] = useState(0)
  const [notice, setNotice] = useState('')
  // Keep view state outside the tree: reloading replaces its data and forms.
  const [stageViews, setStageViews] = useState({})
  useEffect(() => watchHoSoSources(hoSoId, () => {
    setData(null); setError(''); setRevision((value) => value + 1)
    setNotice('Đã yêu cầu tải lại dữ liệu mới nhất. Form chưa lưu được đóng; hãy kiểm tra dữ liệu trước khi cập nhật.')
  }), [hoSoId])
  function changeStageView(code, field, value) {
    setStageViews((views) => Boolean(views[code]?.[field]) === value ? views : {
      ...views, [code]: { ...views[code], [field]: value },
    })
  }
  useEffect(() => {
    const controller = new AbortController()
    api.get(`/ho-so-du-hoc/${hoSoId}/tien-do`, { signal: controller.signal }).then(({ data: response }) => {
      if (!controller.signal.aborted) setData(response.data)
    }).catch((failure) => {
      if (!controller.signal.aborted) setError(failure.response?.status === 404 ? 'Không tìm thấy hồ sơ trong phạm vi được xem.' : 'Không tải được tiến độ. Vui lòng thử lại.')
    })
    return () => controller.abort()
  }, [hoSoId, revision])
  function reload() { setData(null); setError(''); setRevision((v) => v + 1) }
  function saved(message) { setNotice(message); reload() }
  const base = user.role === 'STAFF' ? '/staff' : '/hoc-sinh'
  return <section className="timeline-panel" aria-label="Tiến độ hồ sơ">
    <div className="timeline-heading"><div><h2>Tiến độ hồ sơ</h2><p className="text-muted mb-0">Theo dõi các công việc thực tế của hồ sơ{data && !data.quyen.can_cap_nhat ? ' · Chỉ xem' : ''}</p></div><button type="button" className="btn btn-outline-primary" onClick={reload}>Tải lại tiến độ</button></div>
    {notice && <p className="alert alert-success" role="status">{notice}</p>}
    {error ? <p className="alert alert-danger" role="alert">{error}</p> : !data ? <p role="status">Đang tải tiến độ…</p> : <>
      <p>{data.ho_so.ma_ho_so} · {data.ho_so.ho_ten} · {trangThaiHoSo[data.ho_so.trang_thai]}</p>
      <div className="timeline-overview">
        <div><strong>Hoàn thành {data.tong_hop.so_giai_doan_hoan_thanh}/{data.tong_hop.so_giai_doan_ap_dung ?? 13} giai đoạn{data.tong_hop.so_giai_doan_ap_dung == null ? ' chuẩn (chưa đủ dữ liệu)' : ' áp dụng'}</strong><p className="mb-0">{data.tong_hop.so_giai_doan_khong_ap_dung} không áp dụng · Đã khởi tạo {data.tong_hop.so_ban_ghi_da_khoi_tao}/18 bước</p></div>
        <div><strong>Tiến độ tổng: {percent(data.tong_hop.phan_tram)}</strong>{data.tong_hop.phan_tram != null && <progress className="timeline-progress" max="100" value={data.tong_hop.phan_tram} aria-label="Tiến độ tổng" />}</div>
      </div>
      <p className="small text-muted">Tính theo 13 giai đoạn chính, không đếm lại bước con. Trạng thái đóng hồ sơ không có nghĩa đã hoàn thành tiến độ.</p>
      {!!data.canh_bao.length && <div className="alert alert-warning" role="status"><strong>Thông tin cần rà soát</strong><ul className="mb-0">{data.canh_bao.map((warning) => <li key={warning.ma + (warning.giai_doan || '')}>{warning.noi_dung}{warning.giai_doan && ` (${data.items.flatMap((node) => [node, ...node.buoc_con]).find((node) => node.ma_giai_doan === warning.giai_doan)?.ten_giai_doan || 'Bước tiến độ'})`}</li>)}</ul></div>}
      {!data.quyen.t2_san_sang && user.role !== 'STUDENT' && <p className="alert alert-info">Timeline đang ở chế độ chỉ xem. Chức năng cập nhật và lịch sử chưa sẵn sàng; vui lòng liên hệ quản trị viên.</p>}
      <ol className="timeline-list">{data.items.map((node) => <Stage key={node.ma_giai_doan} node={node} number={String(node.thu_tu)} hoSoId={hoSoId} onSaved={saved} onReload={reload} stageViews={stageViews} onViewChange={changeStageView} />)}</ol>
      <div className="timeline-sources">
        <section className="timeline-source"><h3>Giấy tờ hồ sơ</h3><p>{data.giay_to.so_hoan_thanh}/{data.giay_to.so_ap_dung} giấy tờ áp dụng đã duyệt · {data.giay_to.so_mien} được miễn</p>
          <p>{data.giay_to.da_xac_nhan ? (data.giay_to.so_ap_dung === 0 ? 'Đã rà soát — toàn bộ giấy tờ được miễn' : 'Đã hoàn tất rà soát') : 'Chưa hoàn tất rà soát hoặc cần rà soát lại'} · Tỷ lệ giấy tờ {data.giay_to.da_xac_nhan ? '' : 'tạm tính: '}{percent(data.giay_to.phan_tram_tam_tinh)}</p>
          {data.giay_to.so_ap_dung === 0 && data.giay_to.tong_so > 0 && <p>Tất cả giấy tờ được miễn. Bước chuẩn bị giấy tờ không áp dụng.</p>}
          {!data.giay_to.items.length ? <p>Chưa có danh sách giấy tờ.</p> : <details><summary>Xem {data.giay_to.items.length} đầu mục giấy tờ</summary><ul className="timeline-source-list">{data.giay_to.items.map((doc) => <li key={doc.id}><strong>{doc.ten_loai || 'Giấy tờ'}</strong> — {documents[doc.trang_thai] || 'Cần rà soát'}{doc.trang_thai === 'NEEDS_SUPPLEMENT' && <p className="timeline-note">Cần bổ sung: {doc.noi_dung_yeu_cau_bo_sung || 'Liên hệ nhân viên phụ trách để được hướng dẫn.'}</p>}{doc.trang_thai === 'NOT_REQUIRED' && doc.ly_do_khong_yeu_cau && <p className="timeline-note">Lý do miễn: {doc.ly_do_khong_yeu_cau}</p>}</li>)}</ul></details>}
          {user.role === 'ADMIN' ? <a href="#giay-to-ho-so">Xem mục Giấy tờ hồ sơ / rà soát giấy tờ</a> : <Link to={`${base}/ho-so/${hoSoId}/giay-to`}>Xem mục Giấy tờ hồ sơ{user.role === 'STAFF' ? ' / rà soát giấy tờ' : ''}</Link>}
        </section>
        <section className="timeline-source"><h3>Đăng ký trường</h3><p className="small text-muted">Kết quả từng trường không tự thay đổi tiến độ tổng thể, giấy tờ, invoice hoặc visa.</p>
          {data.dang_ky_truong.can_ra_soat_lien_ket_cu && <p className="alert alert-warning">Liên kết trường cũ cần được rà soát; chưa xác nhận trường chính thức.</p>}
          {!data.dang_ky_truong.dang_ky_chinh_thuc_id && <p>Chưa có trường chính thức được xác nhận.</p>}
          {!data.dang_ky_truong.items.length ? <p>Chưa có đăng ký trường.</p> : data.dang_ky_truong.items.map((row) => <details className="timeline-registration" key={row.id}><summary>{row.ten_truong} — {registrations[row.trang_thai] || row.trang_thai}{data.dang_ky_truong.dang_ky_chinh_thuc_id === row.id && <span className="badge text-bg-success ms-2">Trường chính thức</span>}</summary>
            <p>{row.ten_chuong_trinh} · {row.he_du_hoc} · Kỳ {row.thang_nhap_hoc}/{row.nam_tuyen_sinh}</p><dl><dt>Ngày nộp thực tế</dt><dd>{date(row.ngay_nop)}</dd><dt>Lịch phỏng vấn</dt><dd>{date(row.ngay_phong_van)}</dd><dt>Ngày kết quả</dt><dd>{date(row.ngay_ket_qua)}</dd></dl>
            {row.noi_dung_ket_qua && <p className="timeline-note">{row.noi_dung_ket_qua}</p>}{row.trang_thai === 'DAU' && !row.ngay_phong_van && <p>Đã đậu tuyển sinh; chưa có thông tin lịch phỏng vấn.</p>}
          </details>)}
          {user.role === 'ADMIN' ? <a href="#dang-ky-truong">Xem mục Đăng ký trường</a> : <Link to={`${base}/ho-so/${hoSoId}/dang-ky-truong`}>Xem mục Đăng ký trường</Link>}
        </section>
      </div>
    </>}
  </section>
}

function Stage({ node, number, hoSoId, onSaved, onReload, stageViews, onViewChange }) {
  const [editing, setEditing] = useState(false)
  const view = stageViews[node.ma_giai_doan]
  const history = Boolean(view?.history)
  return <li className="timeline-stage"><details open={Boolean(view?.open)} onToggle={(event) => {
    // A child step's toggle must not change the parent step's open state.
    if (event.target === event.currentTarget) onViewChange(node.ma_giai_doan, 'open', event.currentTarget.open)
  }}><summary><span className="timeline-number">{number}</span><span className="timeline-name">{node.ten_giai_doan}</span><span className={`timeline-status timeline-${node.trang_thai_hieu_luc || 'UNKNOWN'}`}>{states[node.trang_thai_hieu_luc] || 'Chưa đủ dữ liệu'}</span></summary>
    <div className="timeline-detail">
      {node.noi_dung_cong_khai && <p className="timeline-note"><strong>{node.trang_thai_hieu_luc === 'NEEDS_SUPPLEMENT' ? 'Việc cần bổ sung: ' : 'Thông tin: '}</strong>{node.noi_dung_cong_khai}</p>}
      {node.cach_xac_dinh === 'THU_CONG' ? <>
        <dl className="timeline-dates"><div><dt>Bắt đầu</dt><dd>{date(node.ngay_bat_dau)}</dd></div><div><dt>Hoàn thành</dt><dd>{date(node.ngay_hoan_thanh)}</dd></div><div><dt>Cập nhật tiến độ</dt><dd>{date(node.cap_nhat_luc)}</dd></div></dl>
        {node.ghi_chu && <p className="timeline-note"><strong>Ghi chú nội bộ: </strong>{node.ghi_chu}</p>}{node.ly_do_khong_ap_dung && <p className="timeline-note"><strong>Lý do không áp dụng (nội bộ): </strong>{node.ly_do_khong_ap_dung}</p>}
      </> : <><p>{node.cach_xac_dinh === 'TU_GIAY_TO' ? 'Tính từ Giấy tờ hồ sơ.' : 'Tính từ năm bước con.'} Tỷ lệ: {percent(node.phan_tram)}</p>{node.phan_tram == null && node.phan_tram_tam_tinh != null && <p>Tỷ lệ giấy tờ tạm tính: {percent(node.phan_tram_tam_tinh)}. Chưa xác nhận hoàn thành.</p>}</>}
      {['TU_VAN_CHON_TRUONG', 'NOP_HO_SO_TRUONG', 'PHONG_VAN_TRUONG'].includes(node.ma_giai_doan) && <p className="small text-muted">Lịch nộp/phỏng vấn, kết quả và trường chính thức nằm ở khối Đăng ký trường bên dưới; không tự thay trạng thái bước này.</p>}
      {node.canh_bao.map((warning) => <p className="text-warning-emphasis" key={warning.ma}>{warning.noi_dung}</p>)}
      <div className="timeline-actions">{node.can_cap_nhat && <button type="button" className="btn btn-primary btn-sm" aria-expanded={editing} onClick={() => setEditing(!editing)}>{editing ? 'Ẩn form' : 'Cập nhật'}</button>}{node.can_xem_lich_su && <button type="button" className="btn btn-outline-secondary btn-sm" aria-expanded={history} onClick={() => onViewChange(node.ma_giai_doan, 'history', !history)}>{history ? 'Ẩn lịch sử' : 'Xem lịch sử'}</button>}</div>
      {editing && node.can_cap_nhat && <CapNhatTienDoForm hoSoId={hoSoId} node={node} onSaved={onSaved} onReload={onReload} onClose={() => setEditing(false)} />}
      {history && node.can_xem_lich_su && <LichSuTienDo hoSoId={hoSoId} tienDoId={node.id} />}
      {!!node.buoc_con.length && <ol className="timeline-list timeline-children">{node.buoc_con.map((child) => <Stage key={child.ma_giai_doan} node={child} number={`${number}.${child.thu_tu}`} hoSoId={hoSoId} onSaved={onSaved} onReload={onReload} stageViews={stageViews} onViewChange={onViewChange} />)}</ol>}
    </div>
  </details></li>
}
