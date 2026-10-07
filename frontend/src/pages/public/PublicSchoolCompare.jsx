import { Link } from 'react-router-dom'
import SchoolImage from './SchoolImage.jsx'
import useSchoolComparison from './useSchoolComparison.js'
import { comparableSystems, comparisonLink, differentIntakes, intakeLabel, positiveId, readProgramIds, resolveProgram } from './compare.js'
import { formatDate, formatTopik, formatTuition, schoolPath, unknown } from './schools.js'
import './schools.css'
import './compare.css'

const textOrUnknown = (value) => value == null || String(value).trim() === '' ? unknown : value
const schoolRows = [
  ['Khu vực', (school) => textOrUnknown(school.khu_vuc?.ten_khu_vuc)],
  ['Địa chỉ / Cơ sở', (school) => textOrUnknown(school.dia_chi)],
  ['Ký túc xá', (school) => textOrUnknown(school.thong_tin_ky_tuc_xa)],
]
const programRows = [
  ['Hệ đào tạo', (p) => `${p.he_du_hoc.ma_he} — ${p.he_du_hoc.ten_he}`],
  ['Kỳ nhập học', intakeLabel],
  ['GPA tối thiểu / Thang GPA', (p) => p.gpa_toi_thieu != null && p.thang_diem_gpa != null ? `${Number(p.gpa_toi_thieu)} / ${Number(p.thang_diem_gpa)}` : unknown],
  ['TOPIK tối thiểu', (p) => formatTopik(p.topik_toi_thieu)],
  ['Năm trống tối đa', (p) => p.khoang_trong_toi_da == null ? unknown : `${p.khoang_trong_toi_da} năm`],
  ['Điều kiện khác', (p) => textOrUnknown(p.dieu_kien_khac)],
  ['Ngành học', (p) => p.he_du_hoc.ma_he === 'D4-1' ? 'Không áp dụng ngành học' : p.nganh_hoc.length
    ? <ul>{p.nganh_hoc.map((industry) => <li key={industry.id}>{industry.ten_nganh} ({industry.ma_nganh})</li>)}</ul>
    : 'Thông tin ngành học đang được cập nhật'],
  ['Học phí', formatTuition],
  ['Học bổng', (p) => textOrUnknown(p.thong_tin_hoc_bong)],
  ['Mở nhận hồ sơ', (p) => formatDate(p.ngay_mo_don)],
  ['Hạn nộp hồ sơ', (p) => formatDate(p.han_nop_ho_so)],
]

export default function PublicSchoolCompare() {
  const comparison = useSchoolComparison()
  const { ids, params, setParams, entries, warning, toggle, retry } = comparison
  const schools = entries.filter((entry) => entry.school).map((entry) => entry.school)
  const systems = comparableSystems(schools)
  const systemId = params.getAll('he').length === 1 ? positiveId(params.get('he')) : null
  const system = systems.find((item) => item.id === systemId)
  const requested = readProgramIds(params, ids)
  const columns = entries.map((entry) => ({ ...entry,
    choice: entry.school && system ? resolveProgram(entry.school, system.id, requested.programs) : null,
  }))
  const loading = entries.some((entry) => entry.loading)
  const hasErrors = entries.some((entry) => entry.error)
  const selectionWarning = requested.warning || params.getAll('he').length > 1
    || (!loading && params.has('he') && !system) || columns.some((column) => column.choice?.invalid)

  function chooseSystem(value) {
    const next = new URLSearchParams(params)
    next.delete('he')
    if (value) next.set('he', value)
    next.delete('programs')
    setParams(next)
  }

  function chooseProgram(schoolId, programId) {
    if (!positiveId(programId)) return
    const next = new URLSearchParams(params)
    const selections = columns.filter((column) => column.id !== schoolId && column.choice?.program)
      .map((column) => `${column.id}:${column.choice.program.id}`)
    selections.push(`${schoolId}:${programId}`)
    next.set('programs', selections.join(','))
    setParams(next)
  }

  const errorCell = (column) => column.loading ? 'Đang tải thông tin trường…' : column.error
  return <div className="public-schools school-compare-page"><div className="container public-school-content">
    <p className="eyebrow">CÙNG TÌM HIỂU LỰA CHỌN PHÙ HỢP</p><h1>So sánh trường</h1>
    <p className="text-muted">Chọn cùng hệ đào tạo và chương trình cụ thể của từng trường để đối chiếu thông tin.</p>
    <div className="school-compare-actions"><Link className="btn btn-outline-primary" to={comparisonLink(schoolPath, params)}>Chọn thêm / đổi trường</Link><span>{ids.length}/3 trường đã chọn</span></div>
    {warning && <p className="alert alert-warning" role="status">URL chứa ID trường sai, trùng hoặc vượt giới hạn. Chỉ giữ tối đa 3 ID khác nhau, đúng định dạng.</p>}
    {selectionWarning && <p className="alert alert-warning" role="status">Lựa chọn hệ/chương trình trong URL không còn hợp lệ. Vui lòng chọn lại; chương trình sai trường, sai hệ hoặc đã ẩn không được dùng để so sánh.</p>}
    {ids.length < 2 && <p className="public-school-state" role="status">Cần chọn ít nhất 2 trường để bắt đầu so sánh. Hãy chọn thêm trường từ danh sách.</p>}
    {ids.length > 0 && <>
      <section className="school-compare-controls" aria-labelledby="compare-system-title"><h2 id="compare-system-title">Chương trình cần so sánh</h2>
        {loading ? <p role="status">Đang tải các chương trình công khai…</p> : <>
          {hasErrors && <p role="alert">Một số trường chưa tải được hoặc không còn công khai. Xem thông báo ở cột tương ứng; kết quả hệ chung chỉ dựa trên các trường đã tải thành công.</p>}
          {systems.length ? <label htmlFor="compare-system">Hệ đào tạo<select id="compare-system" className="form-select" value={system?.id || ''} onChange={(event) => chooseSystem(event.target.value)}>
            <option value="">Chọn hệ đào tạo</option>{systems.map((item) => <option key={item.id} value={item.id}>{item.ma_he} — {item.ten_he} ({item.count}/{ids.length} trường)</option>)}
          </select></label> : ids.length >= 2 && !hasErrors && <p>Các trường đã chọn hiện chưa có hệ đào tạo công khai chung để so sánh. Hãy đổi hoặc chọn thêm trường.</p>}
        </>}
      </section>
      {differentIntakes(columns.map((column) => column.choice?.program)) && <p className="school-compare-note" role="status">Các chương trình đang được so sánh thuộc các kỳ nhập học khác nhau.</p>}
      <p className="text-muted small">Có thể cuộn ngang bảng trên màn hình nhỏ. GPA được giữ nguyên thang điểm; học phí được giữ nguyên tiền tệ và chu kỳ.</p>
      <div className="school-compare-scroll" tabIndex={0} role="region" aria-label="Bảng so sánh trường, có thể cuộn ngang">
        <table className="school-compare-table" style={{ minWidth: `${170 + ids.length * 280}px` }}><caption className="visually-hidden">Thông tin trường và chương trình công khai được chọn</caption>
          <thead><tr><th scope="col">Tiêu chí</th>{columns.map((column) => <th scope="col" key={column.id}>
            {column.school ? <><SchoolImage school={column.school} /><h2>{column.school.ten_truong}</h2>
              {column.school.ten_tieng_han && <p lang="ko">{column.school.ten_tieng_han}</p>}
              <p>{textOrUnknown(column.school.khu_vuc?.ten_khu_vuc)}</p>
              {column.choice?.program && <p className="school-compare-intake">{intakeLabel(column.choice.program)}</p>}
              <Link to={comparisonLink(`${schoolPath}/${column.id}`, params)}>Xem chi tiết</Link>
            </> : <><h2>Trường #{column.id}</h2><p role={column.error ? 'alert' : 'status'}>{errorCell(column)}</p>{column.retryable && <button className="btn btn-outline-primary btn-sm" onClick={retry}>Thử lại</button>}</>}
            <button className="btn btn-link btn-sm" onClick={() => toggle(column.id)} aria-label={`Bỏ ${column.school?.ten_truong || `trường #${column.id}`} khỏi so sánh`}>Bỏ trường</button>
          </th>)}</tr></thead>
          <tbody>
            <tr className="school-compare-group"><th colSpan={ids.length + 1}>Thông tin trường</th></tr>
            {schoolRows.map(([label, render]) => <tr key={label}><th scope="row">{label}</th>{columns.map((column) => <td key={column.id}>{column.school ? render(column.school) : errorCell(column)}</td>)}</tr>)}
            {system && <>
              <tr className="school-compare-group"><th colSpan={ids.length + 1}>Chương trình tuyển sinh · {system.ma_he}</th></tr>
              <tr><th scope="row">Chọn chương trình / Kỳ</th>{columns.map((column) => <td key={column.id}>
                {!column.school ? errorCell(column) : !column.choice.options.length ? `Chưa có chương trình công khai thuộc hệ ${system.ma_he}` : <>
                  <label className="visually-hidden" htmlFor={`compare-program-${column.id}`}>Chương trình của {column.school.ten_truong}</label>
                  <select className="form-select" id={`compare-program-${column.id}`} value={column.choice.program?.id || ''} onChange={(event) => chooseProgram(column.id, event.target.value)}>
                    <option value="" disabled>Chọn chương trình / kỳ</option>{column.choice.options.map((program) => <option key={program.id} value={program.id}>{intakeLabel(program)}</option>)}
                  </select>{column.choice.invalid && <p className="small mt-2">Chương trình đã chọn không còn hợp lệ. Vui lòng chọn lại.</p>}
                </>}
              </td>)}</tr>
              {programRows.map(([label, render]) => <tr key={label}><th scope="row">{label}</th>{columns.map((column) => <td key={column.id}>
                {!column.school ? errorCell(column) : !column.choice.options.length ? `Chưa có chương trình công khai thuộc hệ ${system.ma_he}` : column.choice.program ? render(column.choice.program) : 'Chưa chọn chương trình / kỳ'}
              </td>)}</tr>)}
            </>}
          </tbody>
        </table>
      </div>
    </>}
  </div></div>
}
