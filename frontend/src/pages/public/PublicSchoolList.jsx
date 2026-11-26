import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import api from '../../api/client.js'
import SchoolImage from './SchoolImage.jsx'
import SchoolCompareBar, { SchoolCompareChoice } from './SchoolCompareBar.jsx'
import useSchoolComparison from './useSchoolComparison.js'
import { comparisonLink, comparisonParams } from './compare.js'
import { schoolPath, unknown } from './schools.js'
import './schools.css'
import './school-list.css'

// Presentation only: keep mixed-case names and the source/API data untouched.
function displaySchoolName(name) {
  if (name !== name.toLocaleUpperCase('vi')) return name
  return name.toLocaleLowerCase('vi')
    .replace(/(^|[\s-])\p{L}/gu, letter => letter.toLocaleUpperCase('vi'))
    .replace(/^Đại Học/, 'Đại học').replace(/^Cao Đẳng/, 'Cao đẳng')
}

function SchoolListIcon({ name, className = '' }) {
  const shapes = {
    search: <><circle cx="10.5" cy="10.5" r="6.5" /><path d="m16 16 5 5" /></>,
    pin: <><path d="M19 10c0 5-7 11-7 11S5 15 5 10a7 7 0 1 1 14 0Z" /><circle cx="12" cy="10" r="2.5" /></>,
    reset: <><path d="M3 10a9 9 0 1 1 2 8M3 4v6h6" /></>,
    study: <><path d="m2 8 10-5 10 5-10 5L2 8ZM6 10v7c4 3 8 3 12 0v-7M22 8v8" /></>,
  }
  return <svg className={'school-list-icon ' + className} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">{shapes[name]}</svg>
}

function Filters({ params, regions, onSearch, onReset }) {
  const [region, setRegion] = useState(params.get('khu_vuc_id') || '')
  return <form className="public-school-filters" onSubmit={onSearch} aria-label="Tìm kiếm và lọc trường">
    <label className="school-list-search"><span className="visually-hidden">Tìm kiếm trường</span><SchoolListIcon name="search" /><input className="form-control" name="search" defaultValue={params.get('search') || ''} maxLength={255} placeholder="Tìm kiếm tên trường…" /></label>
    <label className="school-list-region-filter"><span className="visually-hidden">Khu vực</span><SchoolListIcon name="pin" /><select className="form-select" name="khu_vuc_id" value={region} onChange={(event) => setRegion(event.target.value)}>
      <option value="">Tất cả khu vực</option>
      {region && !regions.some((item) => String(item.id) === region) && <option value={region}>Khu vực đã chọn (ID: {region})</option>}
      {regions.map((item) => <option key={item.id} value={item.id}>{item.ten_khu_vuc}</option>)}
    </select></label>
    <button className="btn btn-primary" type="submit"><SchoolListIcon name="search" />Tìm trường</button>
    <button className="btn btn-outline-primary" type="button" onClick={onReset}><SchoolListIcon name="reset" />Đặt lại</button>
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
  return <div className={`public-schools hp-school-list${comparison.ids.length || comparison.warning ? ' has-school-comparison' : ''}`}>
    <header className="public-school-heading"><div className="container">
      <div className="school-list-heading-copy">
        <div className="school-list-title"><SchoolListIcon name="study" /><h1>Khám phá các trường Hàn Quốc</h1></div>
        <p>Tìm hiểu các trường đối tác, chương trình đào tạo và lựa chọn ngôi trường phù hợp với lộ trình du học của bạn.</p>
      </div>
      <div className="school-list-banner-motif" aria-hidden="true"><SchoolListIcon name="study" /></div>
    </div></header>
    <div className="container public-school-content">
      <Filters key={`${query}:${retry}`} params={params} regions={result?.data?.khu_vuc || []} onSearch={search} onReset={() => { setParams(comparisonParams(params)); setRetry((value) => value + 1) }} />
      {loading ? <p className="public-school-state" role="status">Đang tải danh sách trường…</p>
        : result.error ? <div className="public-school-state" role="alert"><p>{result.error}</p><button className="btn btn-outline-primary" onClick={() => { setResult(null); setRetry((value) => value + 1) }}>Thử lại</button></div>
          : <>
            {!data.items.length ? <div className="public-school-state">Chưa có trường phù hợp. Bạn có thể thử từ khóa hoặc khu vực khác.</div>
              : <div className="public-school-grid">{data.items.map((school) => <article className="public-school-card" key={school.id}>
                <div className="school-list-photo">
                  <SchoolImage school={school} />
                  {[1,2,3].includes(school.phan_loai_top) && <span className="public-school-top">Top {school.phan_loai_top}</span>}
                  <span className="public-school-region"><SchoolListIcon name="pin" />{school.khu_vuc?.ten_khu_vuc || unknown}</span>
                </div>
                <div className="public-school-card-body">
                  <h2><Link title={school.ten_truong} to={comparisonLink(`${schoolPath}/${school.id}`, params)}>{displaySchoolName(school.ten_truong)}</Link></h2>
                  <div className="school-list-names">
                    {school.ten_tieng_han && <p lang="ko" title={school.ten_tieng_han}>{school.ten_tieng_han}</p>}
                    {school.ten_tieng_anh && <p lang="en" className="public-school-english" title={school.ten_tieng_anh}>{school.ten_tieng_anh}</p>}
                  </div>
                  <div className="school-list-card-actions">
                    <SchoolCompareChoice school={school} comparison={comparison} />
                    <Link className="school-list-detail" to={comparisonLink(`${schoolPath}/${school.id}`, params)} aria-label={`Xem chi tiết ${school.ten_truong}`}>Xem chi tiết <span aria-hidden="true">→</span></Link>
                  </div>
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
