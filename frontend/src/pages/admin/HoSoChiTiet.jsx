import { useEffect, useRef, useState } from 'react'
import { Link, useLocation, useParams } from 'react-router-dom'
import api from '../../api/client.js'
import { chuyenTrangThai, hoSoApi, hoSoPath, ngayHoSo, trangThaiHoSo } from './hoSo.js'
import './ho-so.css'
import DangKyTruongPanel from '../registrations/DangKyTruongPanel.jsx'
import GiayToHoSoPanel from '../documents/GiayToHoSoPanel.jsx'
import TienDoHoSoPanel from '../timeline/TienDoHoSoPanel.jsx'

export default function HoSoChiTiet() {
  const { id } = useParams()
  return <Detail key={id} id={id} />
}

function Detail({ id }) {
  const { state } = useLocation()
  const [file, setFile] = useState(null)
  const [error, setError] = useState('')
  const [revision, setRevision] = useState(0)
  const [notice, setNotice] = useState(state?.notice || '')
  const [notesLoading, setNotesLoading] = useState(false)
  const [notesError, setNotesError] = useState('')
  const notesRequest = useRef(null)
  useEffect(() => () => notesRequest.current?.abort(), [])
  async function refreshNotes() {
    notesRequest.current?.abort()
    const controller = new AbortController()
    notesRequest.current = controller
    setNotesLoading(true); setNotesError('')
    try {
      const { data } = await api.get(`${hoSoApi}/${id}`, { signal: controller.signal })
      if (!controller.signal.aborted) setFile((current) => current ? { ...current, ghi_chu_ho_so: data.data.ghi_chu_ho_so } : current)
    } catch (failure) {
      if (!controller.signal.aborted) setNotesError(failure.response?.status === 403 || failure.response?.status === 404
        ? 'Không còn quyền xem ghi chú hồ sơ.' : 'Đã xác nhận rà soát, nhưng chưa tải được ghi chú mới. Hãy thử tải lại ghi chú.')
    } finally {
      if (!controller.signal.aborted) setNotesLoading(false)
    }
  }
  useEffect(() => {
    const controller = new AbortController()
    api.get(`${hoSoApi}/${id}`, { signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setFile(data.data)
    }).catch((failure) => { if (!controller.signal.aborted) setError(failure.response?.status === 404 ? 'Không tìm thấy hồ sơ.' : 'Không tải được hồ sơ.') })
    return () => controller.abort()
  }, [id, revision])
  function reload() { setFile(null); setError(''); setRevision((current) => current + 1) }
  return <section className="ho-so-admin">
    <div className="admin-page-heading ho-so-heading"><div><p className="eyebrow">HỒ SƠ DU HỌC</p><h1>{file?.ma_ho_so || 'Chi tiết hồ sơ'}</h1></div><div className="ho-so-actions">{file && file.trang_thai !== 'DA_HUY' && <Link className="btn btn-primary" to={`${hoSoPath}/${id}/sua`}>Chỉnh sửa</Link>}<Link className="btn btn-outline-primary" to={hoSoPath}>Danh sách</Link></div></div>
    {notice && <div className="alert alert-success" role="status">{notice}</div>}
    {error ? <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link" onClick={reload}>Thử lại</button></div>
      : !file ? <p role="status">Đang tải hồ sơ…</p> : <>
        <section className="ho-so-panel"><h2>Thông tin hồ sơ</h2><dl className="ho-so-grid">
          <div><dt>Học sinh</dt><dd><Link to={`/admin/hoc-sinh/${file.hoc_sinh_id}`}>{file.hoc_sinh.ho_ten}</Link><small className="d-block text-muted">{file.hoc_sinh.email}</small></dd></div>
          <div><dt>Nhân viên phụ trách</dt><dd>{file.nhan_vien ? `${file.nhan_vien.ho_ten} — ${file.nhan_vien.ma_nhan_vien}` : 'Chưa phân công'}</dd></div>
          <div><dt>Ngày bắt đầu</dt><dd>{ngayHoSo(file.ngay_bat_dau)}</dd></div><div><dt>Trạng thái</dt><dd>{trangThaiHoSo[file.trang_thai]}</dd></div>
          <div><dt>Chương trình</dt><dd>{file.chuong_trinh_truong?.ten_chuong_trinh || 'Chưa chọn chương trình'}</dd></div>
          <div><dt>Dữ liệu hồ sơ</dt><dd>{file.so_giay_to} yêu cầu giấy tờ · Đã khởi tạo {file.so_buoc_tien_do} bước tiến độ</dd></div>
          <div className="ho-so-wide"><dt>Ghi chú tổng quát</dt><dd>{file.ghi_chu || 'Chưa có ghi chú'}</dd></div>
        </dl><p className="small text-muted mt-3 mb-0">Trạng thái hành chính không phải tiến độ xử lý. Đã đóng không có nghĩa là đã hoàn thành toàn bộ giấy tờ.</p></section>
        {(file.so_buoc_tien_do !== 18 || !file.so_giay_to) && <div className="alert alert-warning">Hồ sơ cũ chưa đủ dữ liệu khởi tạo. Phần A không tự bổ sung hoặc kế thừa dữ liệu vào hồ sơ cũ.</div>}
        {!file.nhan_vien?.du_dieu_kien && <div className="alert alert-warning">Nhân viên phụ trách hiện tại không đủ điều kiện hoặc chưa được phân công. Hãy chọn nhân viên đang làm việc, tài khoản hoạt động trước khi mở lại.</div>}
        <StatusForm key={`${revision}-${file.trang_thai}`} file={file} onSaved={(updated) => { setFile(updated); setNotice(`Đã chuyển hồ sơ sang “${trangThaiHoSo[updated.trang_thai]}”.`) }} reload={reload} />
        <DangKyTruongPanel key={`${file.id}-${file.trang_thai}-${file.nhan_vien_id}`} hoSoId={file.id} onOfficialChanged={() => setRevision((current) => current + 1)} />
        <TienDoHoSoPanel key={`tien-do-${file.id}-${file.trang_thai}-${file.nhan_vien_id}`} hoSoId={file.id} />
        <GiayToHoSoPanel key={`giay-to-${file.id}-${file.trang_thai}-${file.nhan_vien_id}`} hoSoId={file.id} onReviewConfirmed={refreshNotes} />
        <section className="ho-so-panel" aria-label="Ghi chú hồ sơ" aria-busy={notesLoading}><h2>Ghi chú hồ sơ</h2>
          {notesLoading && <p role="status">Đang tải ghi chú mới…</p>}
          {notesError && <p role="alert">{notesError} <button type="button" className="btn btn-link" onClick={refreshNotes}>Tải lại ghi chú</button></p>}
          {file.ghi_chu_ho_so.length ? file.ghi_chu_ho_so.map((note) => <article className="ho-so-note" key={note.id}><p>{note.noi_dung}</p><small className="text-muted">{note.nguoi_tao} · {new Date(note.created_at).toLocaleString('vi-VN')} · {note.cho_hoc_sinh_xem ? 'Cho học sinh xem' : 'Nội bộ'}</small></article>) : <p className="text-muted">Chưa có ghi chú. Lý do thay đổi trạng thái được lưu tại đây.</p>}</section>
      </>}
  </section>
}

function StatusForm({ file, onSaved, reload }) {
  const options = chuyenTrangThai[file.trang_thai]
  const [next, setNext] = useState('')
  const [reason, setReason] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [conflict, setConflict] = useState(false)
  const submitting = useRef(false)
  const reasonRequired = ['TAM_DUNG', 'DA_DONG', 'DA_HUY'].includes(next)
  async function save(event) {
    event.preventDefault()
    if (submitting.current || conflict) return
    if (reasonRequired && !reason.trim()) {
      setError('Vui lòng nhập lý do tạm dừng, đóng hoặc hủy hồ sơ.')
      return
    }
    if (!window.confirm(`Chuyển hồ sơ ${file.ma_ho_so} sang “${trangThaiHoSo[next]}”?${next === 'DA_HUY' ? ' Hồ sơ đã hủy không thể mở lại.' : ''}`)) return
    submitting.current = true
    setBusy(true)
    setError('')
    try {
      const { data } = await api.patch(`${hoSoApi}/${file.id}/trang-thai`, { trang_thai: next, trang_thai_hien_tai: file.trang_thai, ly_do: reason.trim() || null })
      onSaved(data.data)
    } catch (failure) {
      setConflict(failure.response?.status === 409)
      const details = failure.response?.data
      setError(Object.values(details?.errors || {}).flat().join(' ') || details?.message || 'Không xác nhận được kết quả cập nhật. Hãy tải lại hồ sơ.')
    } finally { submitting.current = false; setBusy(false) }
  }
  return <section className="ho-so-panel"><h2>Quản lý trạng thái</h2>
    {error && <div className="alert alert-danger" role="alert">{error}</div>}
    {!options.length ? <p>Hồ sơ đã hủy chỉ được tra cứu, không thể mở lại.</p> : <form onSubmit={save}>
      <label className="form-label" htmlFor="ho-so-next">Chuyển sang</label><select id="ho-so-next" className="form-select" value={next} required disabled={busy || conflict} onChange={(event) => setNext(event.target.value)}><option value="">Chọn trạng thái</option>{options.map((key) => <option key={key} value={key}>{trangThaiHoSo[key]}</option>)}</select>
      {next && <div className="mt-3"><label className="form-label" htmlFor="ho-so-reason">{reasonRequired ? 'Lý do thay đổi trạng thái *' : 'Lý do mở lại (không bắt buộc)'}</label><textarea id="ho-so-reason" className="form-control" rows={3} maxLength={4000} required={reasonRequired} disabled={busy || conflict} value={reason} onChange={(event) => setReason(event.target.value)} /></div>}
      <div className="ho-so-actions mt-3"><button className="btn btn-primary" disabled={busy || conflict || !next}>{busy ? 'Đang cập nhật…' : 'Cập nhật trạng thái'}</button><button type="button" className="btn btn-outline-primary" disabled={busy} onClick={reload}>Tải lại hồ sơ</button></div>
    </form>}
  </section>
}
