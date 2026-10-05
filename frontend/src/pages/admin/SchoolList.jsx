import { useEffect, useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import api from '../../api/client.js'
import './schools.css'

const basePath = '/admin/truong-chuong-trinh'
const statuses = { NHAP: 'Nháp', CONG_KHAI: 'Công khai', AN: 'Ẩn' }
const emptyFilters = { search: '', khu_vuc_id: '', trang_thai: '' }

export default function SchoolList() {
  const { state } = useLocation()
  const [filters, setFilters] = useState(emptyFilters)
  const [query, setQuery] = useState({ ...emptyFilters, page: 1 })
  const [revision, setRevision] = useState(0)
  const [result, setResult] = useState(null)
  const [regions, setRegions] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => {
    const controller = new AbortController()
    Promise.all([
      api.get('/truong', { params: query, signal: controller.signal }),
      api.get('/khu-vuc', { signal: controller.signal }),
    ]).then(([schools, areas]) => {
      if (controller.signal.aborted) return
      setResult(schools.data.data)
      setRegions(areas.data.data.items)
    }).catch((failure) => {
      if (failure.code !== 'ERR_CANCELED') setError(failure.response?.data?.message || 'Không tải được danh sách trường. Vui lòng thử lại.')
    }).finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [query, revision])

  function load(nextQuery) {
    setError('')
    setLoading(true)
    setQuery(nextQuery)
  }

  function retry() {
    setError('')
    setLoading(true)
    setRevision((current) => current + 1)
  }

  function filter(event) {
    setFilters((current) => ({ ...current, [event.target.name]: event.target.value }))
  }

  const pagination = result?.pagination
  return <section className="school-admin">
    <div className="admin-page-heading school-heading">
      <div><p className="eyebrow">TRƯỜNG & CHƯƠNG TRÌNH</p><h1>Danh sách trường</h1><p className="text-muted mb-0">Quản lý thông tin, hình ảnh và trạng thái công bố của trường.</p></div>
      <div className="d-flex flex-wrap align-items-center gap-2"><Link to={`${basePath}/nganh-hoc`} className="btn btn-outline-primary btn-sm">Quản lý ngành học</Link><Link to={`${basePath}/khu-vuc`} className="btn btn-outline-primary btn-sm">Quản lý khu vực</Link><Link to={`${basePath}/them`} className="btn btn-primary">Thêm trường</Link></div>
    </div>
    {state?.notice && <div className="alert alert-success" role="status">{state.notice}</div>}
    <form className="school-filters" onSubmit={(event) => { event.preventDefault(); load({ ...filters, search: filters.search.trim(), page: 1 }) }}>
      <div><label className="form-label" htmlFor="school-search">Tìm kiếm</label><input id="school-search" className="form-control" name="search" value={filters.search} onChange={filter} maxLength={255} placeholder="Mã, tên trường hoặc tên tiếng Hàn" type="search" /></div>
      <div><label className="form-label" htmlFor="school-region-filter">Khu vực</label><select id="school-region-filter" className="form-select" name="khu_vuc_id" value={filters.khu_vuc_id} onChange={filter}><option value="">Tất cả khu vực</option>{regions.map((region) => <option key={region.id} value={region.id}>{region.ten_khu_vuc}{region.trang_thai === 'NGUNG_HOAT_DONG' ? ' (ngừng hoạt động)' : ''}</option>)}</select></div>
      <div><label className="form-label" htmlFor="school-status-filter">Trạng thái</label><select id="school-status-filter" className="form-select" name="trang_thai" value={filters.trang_thai} onChange={filter}><option value="">Tất cả trạng thái</option>{Object.entries(statuses).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></div>
      <div className="school-filter-actions"><button className="btn btn-primary" disabled={loading}>Tìm / Lọc</button><button type="button" className="btn btn-outline-primary" disabled={loading} onClick={() => { setFilters(emptyFilters); load({ ...emptyFilters, page: 1 }) }}>Đặt lại</button></div>
    </form>
    {error ? <div className="alert alert-danger" role="alert">{error} <button type="button" className="btn btn-link btn-sm" onClick={retry}>Thử lại</button></div>
      : loading ? <p className="py-4 text-muted" role="status">Đang tải danh sách trường…</p>
        : result?.items.length ? <>
          <p className="text-muted small" role="status">{pagination.total} trường · Trang {pagination.current_page} / {pagination.last_page}</p>
          <div className="school-list">{result.items.map((school) => <article className="school-card" key={school.id}>
            {school.hinh_anh_url ? <img className="school-thumbnail" src={school.hinh_anh_url} alt={`Ảnh ${school.ten_truong}`} /> : <div className="school-image-empty">Chưa có ảnh</div>}
            <div className="school-card-info"><p className="school-code">{school.ma_truong}</p><h2>{school.ten_truong}</h2>{school.ten_tieng_han && <p className="school-korean" lang="ko">{school.ten_tieng_han}</p>}<p className="text-muted mb-0">Khu vực: {school.khu_vuc?.ten_khu_vuc || 'Chưa có thông tin'}</p></div>
            <div className="school-card-actions"><span className={`school-status school-status-${school.trang_thai.toLowerCase()}`}>{statuses[school.trang_thai]}</span><Link className="btn btn-outline-primary btn-sm" to={`${basePath}/${school.id}/chuong-trinh`}>Chương trình<span className="visually-hidden"> {school.ten_truong}</span></Link><Link className="btn btn-outline-primary btn-sm" to={`${basePath}/${school.id}/sua`}>Sửa<span className="visually-hidden"> {school.ten_truong}</span></Link></div>
          </article>)}</div>
          {pagination.last_page > 1 && <nav className="school-pagination" aria-label="Phân trang trường"><button type="button" className="btn btn-outline-primary btn-sm" disabled={query.page <= 1} onClick={() => load({ ...query, page: query.page - 1 })}>Trang trước</button><span>{pagination.current_page} / {pagination.last_page}</span><button type="button" className="btn btn-outline-primary btn-sm" disabled={query.page >= pagination.last_page} onClick={() => load({ ...query, page: query.page + 1 })}>Trang sau</button></nav>}
        </> : <div className="admin-placeholder"><h2>{query.search || query.khu_vuc_id || query.trang_thai ? 'Không có trường phù hợp' : 'Chưa có trường'}</h2><p className="text-muted mb-0">Thử thay đổi bộ lọc hoặc chọn “Thêm trường” để nhập thông tin.</p></div>}
  </section>
}
