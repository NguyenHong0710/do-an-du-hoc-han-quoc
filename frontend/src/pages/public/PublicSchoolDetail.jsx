import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import api from '../../api/client.js'
import SchoolImage from './SchoolImage.jsx'
import SchoolCompareBar, { SchoolCompareChoice } from './SchoolCompareBar.jsx'
import useSchoolComparison from './useSchoolComparison.js'
import { comparisonLink } from './compare.js'
import { formatDate, formatTopik, formatTuition, schoolPath } from './schools.js'
import './schools.css'
import './school-detail.css'

// Only normalize the displayed title; Admin text and comparison data stay intact.
function displaySchoolName(name) {
  if (!name || name !== name.toLocaleUpperCase('vi')) return name
  return name.toLocaleLowerCase('vi')
    .replace(/(^|[\s-])\p{L}/gu, letter => letter.toLocaleUpperCase('vi'))
    .replace(/^Đại Học/, 'Đại học').replace(/^Cao Đẳng/, 'Cao đẳng')
}

function DetailIcon({ name }) {
  const shapes = {
    pin: <><path d="M19 10c0 5-7 11-7 11S5 15 5 10a7 7 0 1 1 14 0Z" /><circle cx="12" cy="10" r="2.5" /></>,
    globe: <><circle cx="12" cy="12" r="9" /><ellipse cx="12" cy="12" rx="4" ry="9" /><path d="M3 12h18" /></>,
    study: <><path d="m2 8 10-5 10 5-10 5L2 8ZM6 10v7c4 3 8 3 12 0v-7M22 8v8" /></>,
    building: <><path d="M5 21V3h14v18M2 21h20M9 7h1m4 0h1M9 11h1m4 0h1M10 21v-6h4v6" /></>,
    bed: <><path d="M3 18V6m18 12v-7H3m0 5h18M3 21v-3m18 3v-3M7 11V7h5v4m2 0V7h5v4" /></>,
    calendar: <><rect x="3" y="5" width="18" height="16" rx="2" /><path d="M7 3v4m10-4v4M3 11h18M7 15h2m4 0h2m-8 3h2" /></>,
    check: <><path d="m8 12 3 3 5-6" /><circle cx="12" cy="12" r="9" /></>,
    fee: <><ellipse cx="12" cy="5" rx="8" ry="3" /><path d="M4 5v12c0 4 16 4 16 0V5M4 11c0 4 16 4 16 0" /></>,
    arrow: <path d="M5 12h14m-6-6 6 6-6 6" />,
    chevron: <path d="m6 9 6 6 6-6" />,
    external: <><path d="M14 3h7v7m0-7L10 14M10 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-5" /></>,
  }
  return <svg className="school-detail-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">{shapes[name]}</svg>
}

function Program({ program }) {
  const system = program.he_du_hoc
  const industries = program.nganh_hoc || []
  const hasGpa = program.gpa_toi_thieu != null || program.thang_diem_gpa != null
  const hasConditions = hasGpa || program.topik_toi_thieu != null || program.khoang_trong_toi_da != null || program.dieu_kien_khac?.trim()
  const hasTuition = program.hoc_phi_tu != null || program.hoc_phi_den != null
  const hasDates = program.ngay_mo_don || program.han_nop_ho_so
  const hasDetails = program.ten_chuong_trinh?.trim() || industries.length > 0 || program.dieu_kien_khac?.trim() || program.thong_tin_hoc_bong?.trim() || hasDates
  const summary = <>
    <span className="school-program-identity"><DetailIcon name="study" /><span>{system?.ma_he && <strong>{system.ma_he}</strong>}{system?.ten_he && <span>{system.ten_he}</span>}</span></span>
    {(program.thang_nhap_hoc != null || program.nam_tuyen_sinh != null) && <span className="school-program-cell">
      <span className="school-program-label"><DetailIcon name="calendar" />Kỳ tuyển sinh</span>
      <span>{program.thang_nhap_hoc != null ? `Tháng ${String(program.thang_nhap_hoc).padStart(2, '0')}${program.nam_tuyen_sinh != null ? `/${program.nam_tuyen_sinh}` : ''}` : `Năm ${program.nam_tuyen_sinh}`}</span>
    </span>}
    {hasConditions && <span className="school-program-cell school-program-conditions">
      <span className="school-program-label"><DetailIcon name="check" />Điều kiện tuyển sinh</span>
      {hasGpa && <span>{program.gpa_toi_thieu != null ? <>GPA tối thiểu: <b>{Number(program.gpa_toi_thieu)}{program.thang_diem_gpa != null ? ` / ${Number(program.thang_diem_gpa)}` : ''}</b></> : <>Thang GPA: <b>{Number(program.thang_diem_gpa)}</b></>}</span>}
      {program.topik_toi_thieu != null && <span>{formatTopik(program.topik_toi_thieu)}</span>}
      {program.khoang_trong_toi_da != null && <span>Năm trống tối đa: <b>{program.khoang_trong_toi_da} năm</b></span>}
      {program.dieu_kien_khac?.trim() && <span className="school-program-condition-preview">{program.dieu_kien_khac}</span>}
    </span>}
    {hasTuition && <span className="school-program-cell school-program-fee"><span className="school-program-label"><DetailIcon name="fee" />Học phí</span><strong>{formatTuition(program)}</strong></span>}
    {hasDetails && <span className="school-program-toggle"><DetailIcon name="chevron" /><span className="visually-hidden">Thông tin đầy đủ: {system?.ma_he || program.ten_chuong_trinh}</span></span>}
  </>
  return <article className="school-detail-program" data-program-id={program.id}>
    {hasDetails ? <details>
      <summary className="school-program-summary">{summary}</summary>
      <div className="school-program-expanded">
        {program.ten_chuong_trinh?.trim() && <p className="school-program-admin-name">{program.ten_chuong_trinh}</p>}
        {program.dieu_kien_khac?.trim() && <section><h4>Điều kiện khác</h4><p className="school-detail-prose">{program.dieu_kien_khac}</p></section>}
        {industries.length > 0 && <section><h4>Ngành học</h4><ul className="school-program-industries">{industries.map((industry) => <li key={industry.id}>{industry.ten_nganh}{industry.ma_nganh ? ` (${industry.ma_nganh})` : ''}</li>)}</ul></section>}
        {program.thong_tin_hoc_bong?.trim() && <section><h4>Học bổng</h4><p className="school-detail-prose">{program.thong_tin_hoc_bong}</p></section>}
        {hasDates && <section><h4>Thời gian tiếp nhận hồ sơ</h4><dl className="school-program-dates">
          {program.ngay_mo_don && <div><dt>Mở nhận hồ sơ</dt><dd>{formatDate(program.ngay_mo_don)}</dd></div>}
          {program.han_nop_ho_so && <div><dt>Hạn nộp hồ sơ</dt><dd>{formatDate(program.han_nop_ho_so)}</dd></div>}
        </dl></section>}
      </div>
    </details> : <div className="school-program-summary">{summary}</div>}
  </article>
}

export default function PublicSchoolDetail() {
  const { id } = useParams()
  const comparison = useSchoolComparison()
  const [result, setResult] = useState(null)
  const [retry, setRetry] = useState(0)
  useEffect(() => {
    const controller = new AbortController()
    api.get(`/public/truong/${id}`, { signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setResult({ id, school: data.data })
    }).catch((error) => {
      if (!controller.signal.aborted) setResult({ id, error: error.response?.status === 404 ? 'Không tìm thấy trường hoặc trường chưa được công khai.' : 'Không tải được thông tin trường. Vui lòng thử lại.', notFound: error.response?.status === 404 })
    })
    return () => controller.abort()
  }, [id, retry])

  const loading = !result || result.id !== id
  const school = !loading && result.school
  return <div className={`public-schools hp-school-detail${comparison.ids.length || comparison.warning ? ' has-school-comparison' : ''}`}>
    <div className="school-detail-hero-band"><div className="container">
      <Link className="public-school-back" to={comparisonLink(schoolPath, comparison.params)}>← Danh sách trường</Link>
      {loading ? <p className="public-school-state" role="status">Đang tải thông tin trường…</p>
        : result.error ? <div className="public-school-state" role="alert"><h1>{result.notFound ? 'Không tìm thấy trường' : 'Chưa tải được thông tin'}</h1><p>{result.error}</p>{!result.notFound && <button className="btn btn-outline-primary" onClick={() => { setResult(null); setRetry((value) => value + 1) }}>Thử lại</button>}</div>
          : <header className="public-school-hero">
            <div className="school-detail-photo"><SchoolImage key={school.id} school={school} /></div>
            <div className="school-detail-info">
              {school.khu_vuc?.ten_khu_vuc && <p className="school-detail-region"><DetailIcon name="pin" />{school.khu_vuc.ten_khu_vuc}</p>}
              <h1>{displaySchoolName(school.ten_truong)}</h1>{[1,2,3].includes(school.phan_loai_top) && <span className="badge text-bg-primary">Top {school.phan_loai_top}</span>}
              {(school.ten_tieng_han || school.ten_tieng_anh) && <div className="school-detail-names">
                {school.ten_tieng_han && <p lang="ko">{school.ten_tieng_han}</p>}
                {school.ten_tieng_anh && <p lang="en">{school.ten_tieng_anh}</p>}
              </div>}
              {school.dia_chi?.trim() && <div className="school-detail-address"><DetailIcon name="pin" /><div><h2>Địa chỉ / Cơ sở</h2><p className="school-detail-prose">{school.dia_chi}</p></div></div>}
              {school.website && <a className="school-detail-website" href={school.website} target="_blank" rel="noopener noreferrer"><DetailIcon name="globe" />Website chính thức<DetailIcon name="external" /></a>}
              <SchoolCompareChoice school={school} comparison={comparison} />
            </div>
          </header>}
    </div></div>
    {school && <div className="container school-detail-content">
      {school.gioi_thieu?.trim() && <section className="school-detail-panel school-detail-intro" aria-labelledby="school-intro">
        {/* Admin/API currently provide no separate school logo. Do not substitute the campus image. */}
        <h2 id="school-intro"><DetailIcon name="building" />Giới thiệu trường</h2>
        <div className="school-detail-prose">{school.gioi_thieu}</div>
      </section>}
      <section className="school-detail-programs" aria-labelledby="school-programs">
        <h2 id="school-programs"><DetailIcon name="study" />Chương trình tuyển sinh</h2>
        {school.chuong_trinh.length ? <div className="school-detail-program-list">{school.chuong_trinh.map((program) => <Program key={program.id} program={program} />)}</div> : <p className="public-school-state">Trường chưa có chương trình tuyển sinh được công khai.</p>}
      </section>
      {school.thong_tin_ky_tuc_xa?.trim() && <section className="school-detail-panel school-detail-dorm" aria-labelledby="school-dorm">
        <h2 id="school-dorm"><DetailIcon name="bed" />Ký túc xá</h2><p className="school-detail-prose">{school.thong_tin_ky_tuc_xa}</p>
      </section>}
      <section className="school-detail-consultation" aria-labelledby="school-consultation">
        <h2 id="school-consultation">Bạn quan tâm đến trường này?</h2>
        <Link to="/lien-he">Đăng ký tư vấn ngay<DetailIcon name="arrow" /></Link>
      </section>
    </div>}
    <SchoolCompareBar comparison={comparison} />
  </div>
}
