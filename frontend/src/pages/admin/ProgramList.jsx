import { useEffect, useState } from 'react'
import { Link, useLocation, useParams } from 'react-router-dom'
import api from '../../api/client.js'
import { formatTuition, programBasePath, programStatuses } from './programs.js'
import './schools.css'
import './programs.css'

const emptyFilters = { search: '', he_du_hoc_id: '', nam_tuyen_sinh: '', trang_thai: '' }

export default function ProgramList() {
  const { truongId } = useParams()
  return <ProgramSchool key={truongId} schoolId={truongId} />
}

function ProgramSchool({ schoolId }) {
  const [context, setContext] = useState(null)
  const [error, setError] = useState('')
  const [revision, setRevision] = useState(0)
  useEffect(() => {
    const controller = new AbortController()
    Promise.all([
      api.get(`/truong/${schoolId}`, { signal: controller.signal }),
      api.get('/he-du-hoc', { signal: controller.signal }),
    ]).then(([school, systems]) => {
      if (!controller.signal.aborted) setContext({ school: school.data.data, systems: systems.data.data.items })
    }).catch((failure) => {
      if (failure.code !== 'ERR_CANCELED') setError(failure.response?.status === 404 ? 'Không tìm thấy trường.' : 'Không tải được trường hoặc danh mục. Vui lòng thử lại.')
    })
    return () => controller.abort()
  }, [schoolId, revision])
  return <section className="school-admin program-admin">
    <Link to={programBasePath} className="program-back">← Danh sách trường</Link>
    {error ? <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link btn-sm" onClick={() => { setError(''); setRevision((value) => value + 1) }}>Thử lại</button></div>
      : context ? <ProgramTable {...context} /> : <p role="status">Đang tải thông tin trường…</p>}
  </section>
}

function ProgramTable({ school, systems }) {
  const { state } = useLocation()
  const path = `${programBasePath}/${school.id}/chuong-trinh`
  const [filters, setFilters] = useState(emptyFilters)
  const [query, setQuery] = useState({ ...emptyFilters, page: 1 })
  const [revision, setRevision] = useState(0)
  const [result, setResult] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  useEffect(() => {
    const controller = new AbortController()
    api.get('/chuong-trinh-truong', { params: { ...query, truong_id: school.id }, signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) setResult(data.data) })
      .catch((failure) => { if (failure.code !== 'ERR_CANCELED') setError(failure.response?.data?.message || 'Không tải được danh sách chương trình.') })
      .finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [school.id, query, revision])

  function load(next) { setLoading(true); setError(''); setQuery(next) }
  function change(event) { setFilters((current) => ({ ...current, [event.target.name]: event.target.value })) }
  const pagination = result?.pagination
  return <>
    <div className="admin-page-heading school-heading">
      <div><p className="eyebrow">TRƯỜNG & CHƯƠNG TRÌNH</p><h1>Chương trình tuyển sinh</h1><p className="program-school-name">{school.ten_truong}</p></div>
      {school.trang_thai !== 'AN' && <Link to={`${path}/them`} className="btn btn-primary">+ Thêm chương trình</Link>}
    </div>
    {state?.notice && <div className="alert alert-success" role="status">{state.notice}</div>}
    {school.trang_thai === 'AN' && <div className="alert alert-warning">Trường đang ẩn nên không thể thêm chương trình mới. Các chương trình hiện có vẫn được quản lý.</div>}
    <form className="school-filters program-filters" aria-labelledby="program-filter-heading" onSubmit={(event) => { event.preventDefault(); load({ ...filters, search: filters.search.trim(), page: 1 }) }}>
      <h2 id="program-filter-heading">Tìm kiếm & lọc chương trình</h2>
      <div><label htmlFor="program-search" className="form-label">Tìm kiếm chương trình</label><input id="program-search" className="form-control" type="search" name="search" maxLength={255} placeholder="Nhập mã hoặc tên chương trình..." value={filters.search} onChange={change} /></div>
      <div><label htmlFor="program-system-filter" className="form-label">Lọc theo hệ du học</label><select id="program-system-filter" className="form-select" name="he_du_hoc_id" value={filters.he_du_hoc_id} onChange={change}><option value="">Tất cả hệ</option>{systems.filter((system) => system.trang_thai === 'HOAT_DONG').map((system) => <option key={system.id} value={system.id}>{system.ma_he} — {system.ten_he}</option>)}</select></div>
      <div><label htmlFor="program-year-filter" className="form-label">Lọc theo năm tuyển sinh</label><input id="program-year-filter" className="form-control" type="number" name="nam_tuyen_sinh" min={1900} max={9999} value={filters.nam_tuyen_sinh} onChange={change} placeholder="VD: 2027" /></div>
      <div><label htmlFor="program-status-filter" className="form-label">Lọc theo trạng thái</label><select id="program-status-filter" className="form-select" name="trang_thai" value={filters.trang_thai} onChange={change}><option value="">Tất cả trạng thái</option>{Object.entries(programStatuses).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></div>
      <div className="school-filter-actions"><button className="btn btn-primary" disabled={loading}>Tìm / Lọc</button><button type="button" className="btn btn-outline-primary" disabled={loading} onClick={() => { setFilters(emptyFilters); load({ ...emptyFilters, page: 1 }) }}>Đặt lại</button></div>
    </form>
    {error ? <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link btn-sm" onClick={() => { setLoading(true); setError(''); setRevision((value) => value + 1) }}>Thử lại</button></div>
      : loading ? <p className="py-4 text-muted" role="status">Đang tải chương trình…</p>
        : result?.items.length ? <>
          <p className="text-muted small" role="status">{pagination.total} chương trình · Trang {pagination.current_page} / {pagination.last_page}</p>
          <div className="program-table-wrap" tabIndex={0} role="region" aria-label="Danh sách chương trình tuyển sinh"><table className="table program-table"><thead><tr>{['Chương trình', 'Hệ', 'Kỳ nhập học', 'Ngành', 'Học phí', 'Trạng thái', 'Thao tác'].map((label) => <th key={label} scope="col">{label}</th>)}</tr></thead><tbody>
            {result.items.map((program) => <tr key={program.id}>
              <td><strong>{program.ten_chuong_trinh}</strong><small className="d-block text-muted">{program.ma_chuong_trinh}</small></td>
              <td>{program.he_du_hoc.ma_he}</td><td>{String(program.thang_nhap_hoc).padStart(2, '0')}/{program.nam_tuyen_sinh}</td>
              <td>{program.he_du_hoc.ma_he === 'D4-1' ? 'Không áp dụng' : !program.nganh_hoc.length ? 'Chưa xác định' : <>{program.nganh_hoc.slice(0, 2).map((industry) => <div key={industry.id}>{industry.ten_nganh}</div>)}{program.nganh_hoc.length > 2 && <small className="text-muted">+ {program.nganh_hoc.length - 2} ngành</small>}</>}</td>
              <td>{formatTuition(program)}</td><td><span className={`school-status school-status-${program.trang_thai.toLowerCase()}`}>{programStatuses[program.trang_thai]}</span></td>
              <td><Link className="btn btn-outline-primary btn-sm" to={`${path}/${program.id}/sua`}>Sửa<span className="visually-hidden"> {program.ten_chuong_trinh}</span></Link></td>
            </tr>)}
          </tbody></table></div>
          {pagination.last_page > 1 && <nav className="school-pagination" aria-label="Phân trang chương trình"><button className="btn btn-outline-primary btn-sm" disabled={query.page <= 1} onClick={() => load({ ...query, page: query.page - 1 })}>Trang trước</button><span>{pagination.current_page} / {pagination.last_page}</span><button className="btn btn-outline-primary btn-sm" disabled={query.page >= pagination.last_page} onClick={() => load({ ...query, page: query.page + 1 })}>Trang sau</button></nav>}
        </> : <div className="admin-placeholder"><h2>{Object.keys(emptyFilters).some((key) => query[key] !== '') ? 'Không có chương trình phù hợp' : 'Chưa có chương trình'}</h2><p className="text-muted mb-0">Thử thay đổi bộ lọc hoặc thêm chương trình trường thực tế tuyển sinh.</p></div>}
  </>
}
