import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import api from '../../api/client.js'
import SchoolImage from './SchoolImage.jsx'
import SchoolCompareBar, { SchoolCompareChoice } from './SchoolCompareBar.jsx'
import useSchoolComparison from './useSchoolComparison.js'
import { comparisonLink, comparisonParams } from './compare.js'
import { schoolPath, unknown } from './schools.js'
import './schools.css'

function Filters({ params, regions, onSearch, onReset }) {
  const [region, setRegion] = useState(params.get('khu_vuc_id') || '')
  return <form className="public-school-filters" onSubmit={onSearch} aria-label="Tìm kiếm và lọc trường">
    <label>Tìm kiếm trường<input className="form-control" name="search" defaultValue={params.get('search') || ''} maxLength={255} placeholder="Nhập tên trường..." /></label>
    <label>Khu vực<select className="form-select" name="khu_vuc_id" value={region} onChange={(event) => setRegion(event.target.value)}>
      <option value="">Tất cả khu vực</option>
      {region && !regions.some((item) => String(item.id) === region) && <option value={region}>Khu vực đã chọn (ID: {region})</option>}
      {regions.map((item) => <option key={item.id} value={item.id}>{item.ten_khu_vuc}</option>)}
    </select></label>
    <button className="btn btn-primary" type="submit">Tìm trường</button>
    <button className="btn btn-outline-primary" type="button" onClick={onReset}>Đặt lại</button>
  </form>
}

export default function PublicSchoolList() {
  const [params, setParams] = useSearchParams()
  const comparison = useSchoolComparison()
  const query = new URLSearchParams([...params].filter(([key]) => ['search', 'khu_vuc_id', 'page', 'per_page'].includes(key))).toString()
  const [result, setResult] = useState(null)
  const [retry, setRetry] = useState(0)

  useEffect(() => {
    const controller = new AbortController()
    api.get(`/public/truong?${query}`, { signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setResult({ query, data: data.data })
    }).catch((error) => {
      if (!controller.signal.aborted) setResult({ query, error: error.response?.status === 422 ? 'Bộ lọc không hợp lệ. Vui lòng đặt lại bộ lọc.' : 'Không tải được danh sách trường. Vui lòng thử lại.' })
    })
    return () => controller.abort()
  }, [query, retry])

  function search(event) {
    event.preventDefault()
    const values = new FormData(event.currentTarget)
    const next = comparisonParams(params)
    for (const name of ['search', 'khu_vuc_id']) {
      const value = values.get(name).trim()
      if (value) next.set(name, value)
    }
    setParams(next)
  }

  function pageLink(page) {
    const next = new URLSearchParams(params)
    next.set('page', page)
    return `${schoolPath}?${next}`
  }

  const loading = !result || result.query !== query
  const data = !loading && result.data
  const pagination = data?.pagination
  return <div className={`public-schools${comparison.ids.length || comparison.warning ? ' has-school-comparison' : ''}`}>
    <header className="public-school-heading"><div className="container">
      <p className="eyebrow">KHÁM PHÁ MÔI TRƯỜNG HỌC TẬP</p>
      <h1>Trường Hàn Quốc</h1>
      <p>Tìm hiểu các trường và chương trình tuyển sinh để chuẩn bị cho hành trình du học của bạn.</p>
    </div></header>
    <div className="container public-school-content">
      <Filters key={`${query}:${retry}`} params={params} regions={result?.data?.khu_vuc || []} onSearch={search} onReset={() => { setParams(comparisonParams(params)); setRetry((value) => value + 1) }} />
      {loading ? <p className="public-school-state" role="status">Đang tải danh sách trường…</p>
        : result.error ? <div className="public-school-state" role="alert"><p>{result.error}</p><button className="btn btn-outline-primary" onClick={() => { setResult(null); setRetry((value) => value + 1) }}>Thử lại</button></div>
          : <>
            <p className="text-muted" role="status">{pagination.total} trường phù hợp</p>
            {!data.items.length ? <div className="public-school-state">Chưa có trường phù hợp. Bạn có thể thử từ khóa hoặc khu vực khác.</div>
              : <div className="public-school-grid">{data.items.map((school) => <article className="public-school-card" key={school.id}>
                <SchoolImage school={school} />
                <div className="public-school-card-body">
                  <p className="public-school-region">{school.khu_vuc?.ten_khu_vuc || unknown}</p>
                  <h2><Link to={comparisonLink(`${schoolPath}/${school.id}`, params)}>{school.ten_truong}</Link></h2>
                  {school.ten_tieng_han && <p lang="ko">{school.ten_tieng_han}</p>}
                  {school.ten_tieng_anh && <p className="public-school-english">{school.ten_tieng_anh}</p>}
                  <p className="public-school-address-preview">{school.dia_chi || 'Địa chỉ đang được cập nhật'}</p>
                  <Link className="btn btn-outline-primary" to={comparisonLink(`${schoolPath}/${school.id}`, params)} aria-label={`Xem chi tiết ${school.ten_truong}`}>Xem chi tiết <span aria-hidden="true">→</span></Link>
                  <SchoolCompareChoice school={school} comparison={comparison} />
                </div>
              </article>)}</div>}
            {pagination.last_page > 1 && <nav className="public-school-pagination" aria-label="Phân trang trường">
              {pagination.current_page > 1 && <Link className="btn btn-outline-primary" to={pageLink(pagination.current_page - 1)}>Trang trước</Link>}
              <span>Trang {pagination.current_page} / {pagination.last_page}</span>
              {pagination.current_page < pagination.last_page && <Link className="btn btn-outline-primary" to={pageLink(pagination.current_page + 1)}>Trang sau</Link>}
            </nav>}
          </>}
    </div>
    <SchoolCompareBar comparison={comparison} />
  </div>
}
