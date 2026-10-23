import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import api from '../../api/client.js'
import SchoolImage from './SchoolImage.jsx'
import SchoolCompareBar, { SchoolCompareChoice } from './SchoolCompareBar.jsx'
import useSchoolComparison from './useSchoolComparison.js'
import { comparisonLink } from './compare.js'
import { formatDate, formatTopik, formatTuition, schoolPath, unknown } from './schools.js'
import './schools.css'

function Program({ program }) {
  const system = program.he_du_hoc
  const industries = program.nganh_hoc
  return <article className="public-program">
    <header><h3>{system ? `${system.ma_he} — ${system.ten_he}` : unknown}</h3><p>Kỳ tháng {String(program.thang_nhap_hoc).padStart(2, '0')}/{program.nam_tuyen_sinh}</p></header>
    <section className="public-program-group">
      <h4>Điều kiện tuyển sinh</h4>
      <dl className="public-program-facts">
        <div><dt>GPA tối thiểu / Thang GPA</dt><dd>{program.gpa_toi_thieu != null && program.thang_diem_gpa != null ? `${Number(program.gpa_toi_thieu)} / ${Number(program.thang_diem_gpa)}` : unknown}</dd></div>
        <div><dt>TOPIK tối thiểu</dt><dd>{formatTopik(program.topik_toi_thieu)}</dd></div>
        {program.khoang_trong_toi_da != null && <div><dt>Năm trống tối đa</dt><dd>{program.khoang_trong_toi_da} năm</dd></div>}
        {program.dieu_kien_khac?.trim() && <div className="public-program-fact-wide"><dt>Điều kiện khác</dt><dd className="public-school-text">{program.dieu_kien_khac}</dd></div>}
      </dl>
    </section>
    {(industries.length > 0 || system?.ma_he !== 'D4-1') && <section className="public-program-group"><h4>Ngành học</h4>
      {industries.length ? <ul className="public-program-industries">{industries.map((industry) => <li key={industry.id}>{industry.ten_nganh} ({industry.ma_nganh})</li>)}</ul> : <p>Thông tin ngành học đang được cập nhật</p>}
    </section>}
    <div className="public-program-finance">
      <section className="public-program-group"><h4>Học phí</h4><p className="public-program-tuition">{formatTuition(program)}</p></section>
      {program.thong_tin_hoc_bong?.trim() && <section className="public-program-group"><h4>Học bổng</h4><p className="public-school-text">{program.thong_tin_hoc_bong}</p></section>}
    </div>
    <section className="public-program-group"><h4>Thời gian tiếp nhận hồ sơ</h4>
      {program.ngay_mo_don || program.han_nop_ho_so ? <dl className="public-program-facts">
        {program.ngay_mo_don && <div><dt>Mở nhận hồ sơ</dt><dd>{formatDate(program.ngay_mo_don)}</dd></div>}
        {program.han_nop_ho_so && <div><dt>Hạn nộp hồ sơ</dt><dd>{formatDate(program.han_nop_ho_so)}</dd></div>}
      </dl> : <p>Đang cập nhật</p>}
    </section>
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
  return <div className={`public-schools${comparison.ids.length || comparison.warning ? ' has-school-comparison' : ''}`}><div className="container public-school-content">
    <Link className="public-school-back" to={comparisonLink(schoolPath, comparison.params)}>← Danh sách trường</Link>
    {loading ? <p className="public-school-state" role="status">Đang tải thông tin trường…</p>
      : result.error ? <div className="public-school-state" role="alert"><h1>{result.notFound ? 'Không tìm thấy trường' : 'Chưa tải được thông tin'}</h1><p>{result.error}</p>{!result.notFound && <button className="btn btn-outline-primary" onClick={() => { setResult(null); setRetry((value) => value + 1) }}>Thử lại</button>}</div>
        : <>
          <header className="public-school-hero">
            <SchoolImage school={school} />
            <div><p className="eyebrow">TRƯỜNG HÀN QUỐC</p><h1>{school.ten_truong}</h1>
              {school.ten_tieng_han && <p lang="ko">{school.ten_tieng_han}</p>}
              {school.ten_tieng_anh && <p className="public-school-english">{school.ten_tieng_anh}</p>}
              <p className="public-school-region">{school.khu_vuc?.ten_khu_vuc || unknown}</p>
              <h2>Địa chỉ / Cơ sở</h2><p className="public-school-text">{school.dia_chi || unknown}</p>
              {school.website && <p className="public-school-website"><a href={school.website} target="_blank" rel="noopener noreferrer">Website chính thức</a></p>}
              <SchoolCompareChoice school={school} comparison={comparison} />
            </div>
          </header>
          {school.gioi_thieu?.trim() && <section className="public-school-section" aria-labelledby="school-intro">
            <h2 id="school-intro">Giới thiệu trường</h2>
            <div className="public-school-introduction">{school.gioi_thieu.split(/\r?\n(?:[ \t]*\r?\n)+/).filter((paragraph) => paragraph.trim()).map((paragraph, index) => <p key={index}>{paragraph}</p>)}</div>
          </section>}
          <section className="public-school-section" aria-labelledby="school-programs"><h2 id="school-programs">Chương trình tuyển sinh</h2>
            {school.chuong_trinh.length ? <div className="public-program-list">{school.chuong_trinh.map((program) => <Program key={program.id} program={program} />)}</div> : <p className="public-school-state">Trường chưa có chương trình tuyển sinh được công khai.</p>}
          </section>
          {school.thong_tin_ky_tuc_xa?.trim() && <section className="public-school-section" aria-labelledby="school-dorm"><h2 id="school-dorm">Ký túc xá</h2><p className="public-school-text">{school.thong_tin_ky_tuc_xa}</p></section>}
        </>}
  </div><SchoolCompareBar comparison={comparison} /></div>
}
