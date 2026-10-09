import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import api from '../../api/client.js'
import { hoSoApi, hoSoPath, ngayHoSo, trangThaiHoSo } from './hoSo.js'
import './ho-so.css'

export default function HoSoDanhSach() {
  const [params, setParams] = useSearchParams()
  const query = { search: params.get('search') || '', trang_thai: params.get('trang_thai') || '', page: Math.max(1, Number(params.get('page')) || 1) }
  const [revision, setRevision] = useState(0)
  return <DanhSach key={JSON.stringify([query, revision])} query={query} setParams={setParams} reload={() => setRevision((current) => current + 1)} />
}

function DanhSach({ query, setParams, reload }) {
  const [filters, setFilters] = useState(query)
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  useEffect(() => {
    const controller = new AbortController()
    api.get(hoSoApi, { params: query, signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setResult(data.data)
    }).catch((failure) => { if (!controller.signal.aborted) setError(failure.response?.data?.message || 'Không tải được danh sách hồ sơ.') })
    return () => controller.abort()
  }, [query])
  function load(next) { setParams(Object.fromEntries(Object.entries(next).filter(([, value]) => value !== ''))) }
  return <section className="ho-so-admin">
    <div className="admin-page-heading ho-so-heading"><div><p className="eyebrow">HỒ SƠ DU HỌC</p><h1>Quản lý hồ sơ du học</h1><p className="text-muted">Tiếp nhận học sinh, phân công nhân viên và theo dõi trạng thái hồ sơ.</p></div><Link className="btn btn-primary" to={`${hoSoPath}/them`}>Tạo hồ sơ</Link></div>
    <form className="ho-so-filters" onSubmit={(event) => { event.preventDefault(); load({ ...filters, search: filters.search.trim(), page: 1 }) }}>
      <div><label className="form-label" htmlFor="ho-so-search">Tìm hồ sơ</label><input id="ho-so-search" className="form-control" type="search" maxLength={255} value={filters.search} placeholder="Mã hồ sơ, tên hoặc email học sinh" onChange={(event) => setFilters({ ...filters, search: event.target.value })} /></div>
      <div><label className="form-label" htmlFor="ho-so-status">Trạng thái</label><select id="ho-so-status" className="form-select" value={filters.trang_thai} onChange={(event) => setFilters({ ...filters, trang_thai: event.target.value })}><option value="">Tất cả trạng thái</option>{Object.entries(trangThaiHoSo).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select></div>
      <div className="ho-so-actions"><button className="btn btn-primary">Tìm / Lọc</button><button type="button" className="btn btn-outline-primary" onClick={() => load({ search: '', trang_thai: '', page: 1 })}>Đặt lại</button><button type="button" className="btn btn-outline-primary" onClick={reload}>Làm mới</button></div>
    </form>
    {error ? <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link" onClick={reload}>Thử lại</button></div>
      : !result ? <p role="status">Đang tải hồ sơ…</p> : !result.items.length ? <div className="ho-so-panel">Không có hồ sơ phù hợp. Hãy đổi bộ lọc hoặc tạo hồ sơ mới cho học sinh có sẵn.</div> : <>
        <p className="text-muted small">{result.pagination.total} hồ sơ</p>
        <div className="ho-so-table-wrap" tabIndex={0} role="region" aria-label="Danh sách hồ sơ, có thể cuộn ngang"><table className="table ho-so-table">
          <thead><tr>{['Mã hồ sơ', 'Học sinh', 'Nhân viên phụ trách', 'Ngày bắt đầu', 'Trạng thái', 'Thao tác'].map((label) => <th key={label}>{label}</th>)}</tr></thead>
          <tbody>{result.items.map((file) => <tr key={file.id}><td>{file.ma_ho_so}</td><td>{file.hoc_sinh.ho_ten}<small className="d-block text-muted">{file.hoc_sinh.email}</small></td><td>{file.nhan_vien?.ho_ten || 'Chưa phân công'}</td><td>{ngayHoSo(file.ngay_bat_dau)}</td><td>{trangThaiHoSo[file.trang_thai]}</td><td><div className="ho-so-actions"><Link className="btn btn-outline-primary btn-sm" to={`${hoSoPath}/${file.id}`}>Chi tiết</Link>{file.trang_thai !== 'DA_HUY' && <Link className="btn btn-outline-primary btn-sm" to={`${hoSoPath}/${file.id}/sua`}>Sửa</Link>}</div></td></tr>)}</tbody>
        </table></div>
      </>}
    {result && (result.pagination.last_page > 1 || query.page > 1) && <nav className="ho-so-actions mt-4" aria-label="Phân trang hồ sơ"><button className="btn btn-outline-primary" disabled={query.page <= 1} onClick={() => load({ ...query, page: query.page - 1 })}>Trang trước</button><span>Trang {result.pagination.current_page}/{result.pagination.last_page}</span><button className="btn btn-outline-primary" disabled={query.page >= result.pagination.last_page} onClick={() => load({ ...query, page: query.page + 1 })}>Trang sau</button></nav>}
  </section>
}
