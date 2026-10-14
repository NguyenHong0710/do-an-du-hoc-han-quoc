import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import api from '../../api/client.js'
import { feeCycles, importantProgramChanged, intakeMonths, loadIndustries, monthAfterSystemChange, programBasePath, programPayload, programStatuses, programValues } from './programs.js'
import './schools.css'
import './programs.css'

export default function ProgramEditor() {
  const { truongId, id } = useParams()
  return <ProgramLoader key={`${truongId}-${id || 'new'}`} schoolId={truongId} id={id} />
}

function ProgramLoader({ schoolId, id }) {
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [revision, setRevision] = useState(0)
  const path = `${programBasePath}/${schoolId}/chuong-trinh`
  useEffect(() => {
    const controller = new AbortController()
    Promise.all([
      api.get(`/truong/${schoolId}`, { signal: controller.signal }),
      api.get('/he-du-hoc', { signal: controller.signal }),
      loadIndustries(controller.signal, true),
      id ? api.get(`/chuong-trinh-truong/${id}`, { signal: controller.signal }) : Promise.resolve(null),
    ]).then(([school, systems, industries, response]) => {
      if (controller.signal.aborted) return
      const program = response?.data.data || null
      if (program && Number(program.truong_id) !== Number(schoolId)) {
        setError('Chương trình không thuộc trường đang quản lý. Vui lòng quay lại danh sách.')
        return
      }
      // Retain selected legacy industries even though the selectable catalog is active-only.
      const merged = new Map((program?.nganh_hoc || []).map((industry) => [industry.id, industry]))
      industries.forEach((industry) => merged.set(industry.id, industry))
      setData({ school: school.data.data, systems: systems.data.data.items, industries: [...merged.values()], program })
    }).catch((failure) => {
      if (failure.code !== 'ERR_CANCELED') setError(failure.response?.status === 404 ? 'Không tìm thấy trường hoặc chương trình.' : 'Không tải được đầy đủ chương trình và danh mục. Vui lòng thử lại trước khi lưu.')
    })
    return () => controller.abort()
  }, [schoolId, id, revision])
  return <section className="school-admin program-admin">
    <Link to={path} className="program-back">← Danh sách chương trình</Link>
    <div className="admin-page-heading"><p className="eyebrow">TRƯỜNG & CHƯƠNG TRÌNH</p><h1>{id ? 'Sửa chương trình tuyển sinh' : 'Thêm chương trình tuyển sinh'}</h1>{data && <p className="program-school-name">{data.school.ten_truong}</p>}<p className="text-muted">Các trường có dấu * là bắt buộc. Thông tin chưa xác định có thể để trống.</p></div>
    {error ? <div className="alert alert-danger" role="alert">{error} <button type="button" className="btn btn-link btn-sm" onClick={() => { setError(''); setRevision((value) => value + 1) }}>Thử lại</button></div>
      : !data ? <p role="status">Đang tải thông tin và danh mục…</p>
        : !id && data.school.trang_thai === 'AN' ? <div className="alert alert-warning">Trường đang ẩn nên không thể tạo chương trình mới. <Link to={path}>Về danh sách</Link></div>
          : <ProgramForm {...data} path={path} />}
  </section>
}

function ProgramForm({ school, program, systems, industries, path }) {
  const navigate = useNavigate()
  const [values, setValues] = useState(() => programValues(program))
  const [industrySearch, setIndustrySearch] = useState('')
  const [errors, setErrors] = useState({})
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const submitting = useRef(false)
  const errorSummary = useRef(null)
  const locked = Boolean(program?.co_ho_so || program?.co_dang_ky)
  const system = systems.find((item) => String(item.id) === String(values.he_du_hoc_id))
  const languageProgram = system?.ma_he === 'D4-1'
  const months = intakeMonths(system?.ma_he)
  const retainedLegacyMonth = program && String(system?.id) === String(program.he_du_hoc_id)
    && Number(values.thang_nhap_hoc) === Number(program.thang_nhap_hoc)
    && !months.includes(Number(program.thang_nhap_hoc))
  const hasFee = values.hoc_phi_tu !== '' || values.hoc_phi_den !== ''
  const payload = programPayload(values, school.id)
  const requiresReconfirmation = Boolean(program?.da_xac_minh_day_du && importantProgramChanged(program, payload))
  const selectableSystems = systems.filter((item) => item.trang_thai === 'HOAT_DONG' || item.id === program?.he_du_hoc_id)
  const search = industrySearch.trim().toLocaleLowerCase('vi')
  const visibleIndustries = industries.filter((item) => `${item.ma_nganh} ${item.ten_nganh}`.toLocaleLowerCase('vi').includes(search))

  useEffect(() => { if (error) errorSummary.current?.focus() }, [error, errors])

  function change(event) {
    const { name, value } = event.target
    if (name === 'he_du_hoc_id') {
      const nextSystem = systems.find((item) => String(item.id) === value)
      const clearsIndustries = nextSystem?.ma_he === 'D4-1' && values.nganh_hoc_ids.length > 0
      if (clearsIndustries && !window.confirm('Đổi sang D4-1 sẽ bỏ toàn bộ ngành đang chọn khi lưu. Bạn có muốn tiếp tục?')) return
      setValues((current) => ({ ...current, he_du_hoc_id: value,
        thang_nhap_hoc: monthAfterSystemChange(current.thang_nhap_hoc, nextSystem?.ma_he),
        ...(clearsIndustries ? { nganh_hoc_ids: [] } : {}),
      }))
    } else {
      setValues((current) => ({ ...current, [name]: value }))
    }
  }

  function toggleIndustry(id, checked) {
    setValues((current) => ({ ...current, nganh_hoc_ids: checked ? [...current.nganh_hoc_ids, id] : current.nganh_hoc_ids.filter((selected) => selected !== id) }))
  }

  async function submit(event) {
    event.preventDefault()
    if (submitting.current) return
    if (requiresReconfirmation && !window.confirm('Chương trình đã được xác minh nhưng điều kiện tuyển sinh vừa thay đổi. Lưu thay đổi sẽ hủy trạng thái xác minh để chờ kiểm tra lại. Bạn có muốn tiếp tục?')) return
    submitting.current = true
    setBusy(true)
    setErrors({})
    setError('')
    try {
      const submitted = programPayload(values, school.id, requiresReconfirmation ? 'unverify' : '')
      const { data } = program ? await api.put(`/chuong-trinh-truong/${program.id}`, submitted) : await api.post('/chuong-trinh-truong', submitted)
      navigate(path, { replace: true, state: { notice: data.message } })
    } catch (failure) {
      if (failure.response?.status === 422) setErrors(failure.response.data.errors || {})
      setError(failure.response?.data?.message || 'Không lưu được chương trình. Vui lòng kiểm tra kết nối và thử lại.')
    } finally { submitting.current = false; setBusy(false) }
  }

  const inputProps = (name) => ({ id: `program-${name}`, name, value: values[name], onChange: change,
    'aria-invalid': Boolean(errors[name]), 'aria-describedby': errors[name] ? `program-${name}-error` : undefined })
  const fieldError = (name) => errors[name] && <div id={`program-${name}-error`} className="invalid-feedback d-block" role="alert">{errors[name][0]}</div>
  const input = (name, label, props = {}, wide = false) => <div className={wide ? 'col-12' : 'col-md-6'} key={name}><label className="form-label" htmlFor={`program-${name}`}>{label}{props.required ? ' *' : ''}</label><input className="form-control" {...inputProps(name)} {...props} />{fieldError(name)}</div>
  const textarea = (name, label) => <div className="col-12"><label className="form-label" htmlFor={`program-${name}`}>{label}</label><textarea className="form-control" {...inputProps(name)} rows={3} maxLength={16000} />{fieldError(name)}</div>
  const select = (name, label, options, props = {}) => <div className="col-md-6"><label className="form-label" htmlFor={`program-${name}`}>{label}{props.required ? ' *' : ''}</label><select className="form-select" {...inputProps(name)} {...props}>{options}</select>{fieldError(name)}</div>

  return <form className="program-editor" onSubmit={submit} aria-busy={busy}>
    {error && <div ref={errorSummary} tabIndex={-1} className="alert alert-danger" role="alert">{error}{Object.keys(errors).length > 0 && <ul className="mb-0 mt-2">{Object.entries(errors).map(([name, messages]) => <li key={name}>{messages[0]}</li>)}</ul>}</div>}
    {locked && <div className="alert alert-info">Chương trình đã có hồ sơ hoặc đăng ký trường tham chiếu (kể cả đã rút), nên không thể thay đổi hệ, kỳ tuyển sinh và ngành.</div>}
    {program && school.trang_thai === 'AN' && <div className="alert alert-warning">Trường đang ẩn. Bạn vẫn có thể cập nhật chương trình hiện có.</div>}
    <fieldset disabled={busy}>
      <section className="school-editor program-section" aria-labelledby="program-info-heading"><h2 id="program-info-heading">A. Thông tin chương trình</h2><div className="row g-3">
        <div className="col-12"><label htmlFor="program-school" className="form-label">Trường</label><input id="program-school" className="form-control" value={school.ten_truong} readOnly />{fieldError('truong_id')}</div>
        {select('he_du_hoc_id', 'Hệ du học', <><option value="">Chọn hệ</option>{selectableSystems.map((item) => <option key={item.id} value={item.id}>{item.ma_he} — {item.ten_he}{item.trang_thai !== 'HOAT_DONG' ? ' (ngừng hoạt động — giá trị hiện tại)' : ''}</option>)}</>, { required: true, disabled: locked })}
        {input('nam_tuyen_sinh', 'Năm tuyển sinh', { type: 'number', min: 1900, max: 9999, required: true, disabled: locked })}
        {select('thang_nhap_hoc', 'Tháng nhập học', <><option value="">{system ? 'Chọn tháng' : 'Chọn hệ du học trước'}</option>{retainedLegacyMonth && <option value={program.thang_nhap_hoc}>Tháng {program.thang_nhap_hoc} (giá trị hiện tại)</option>}{months.map((month) => <option key={month} value={month}>Tháng {month}</option>)}</>, { required: true, disabled: locked || !system || months.length === 0 })}
        {retainedLegacyMonth && <p className="col-12 form-text mb-0">Tháng nhập học cũ được giữ nguyên. Khi đổi hệ hoặc tháng, cần chọn theo lịch tuyển sinh hiện hành.</p>}
      </div></section>

      <section className="school-editor program-section" aria-labelledby="program-conditions-heading"><h2 id="program-conditions-heading">B. Điều kiện tuyển sinh</h2><div className="row g-3">
        {input('gpa_toi_thieu', 'GPA tối thiểu', { type: 'number', min: 0, max: 100, step: '0.01', required: values.thang_diem_gpa !== '' })}
        {input('thang_diem_gpa', 'Thang điểm GPA', { type: 'number', min: '0.01', max: 100, step: '0.01', required: values.gpa_toi_thieu !== '' })}
        <p className="col-12 form-text mb-0">Chưa xác định thì để trống cả hai. GPA tối thiểu không vượt quá thang điểm.</p>
        {select('topik_toi_thieu', 'TOPIK tối thiểu', <><option value="">Chưa xác định</option><option value="0">Không yêu cầu</option>{Array.from({ length: 6 }, (_, index) => <option key={index + 1} value={index + 1}>TOPIK {index + 1}</option>)}</>)}
        {input('khoang_trong_toi_da', 'Năm trống tối đa', { type: 'number', min: 0, max: 65535 })}
        {textarea('dieu_kien_khac', 'Điều kiện khác')}
      </div></section>

      <section className="school-editor program-section" aria-labelledby="program-industries-heading"><h2 id="program-industries-heading">C. Ngành tuyển sinh</h2>
        {languageProgram ? <p className="text-muted mb-0">Chương trình hệ tiếng không áp dụng ngành tuyển sinh.</p> : !system ? <p className="text-muted mb-0">Chọn hệ du học trước khi chọn ngành tuyển sinh.</p> : <>
          <p className="form-text">Để trống nếu chưa có hoặc chưa xác định thông tin ngành tuyển sinh.</p>
          <label className="form-label" htmlFor="program-industry-search">Tìm ngành</label><input id="program-industry-search" className="form-control mb-3" type="search" placeholder="Nhập mã hoặc tên ngành..." value={industrySearch} onChange={(event) => setIndustrySearch(event.target.value)} />
          <div className="program-industries">{visibleIndustries.map((industry) => {
            const selected = values.nganh_hoc_ids.includes(industry.id)
            const inactive = industry.trang_thai !== 'HOAT_DONG'
            return <label className="program-industry-option" key={industry.id}><input className="program-industry-checkbox" type="checkbox" checked={selected} disabled={locked || (inactive && !selected)} onChange={(event) => toggleIndustry(industry.id, event.target.checked)} /><span>{industry.ten_nganh} <small className="text-muted">({industry.ma_nganh})</small>{inactive && <small className="d-block text-muted">Ngừng hoạt động</small>}</span></label>
          })}</div>
          {!visibleIndustries.length && <p className="text-muted" role="status">{industries.length ? 'Không có ngành khớp tìm kiếm.' : 'Chưa có ngành hoạt động để chọn. Bạn vẫn có thể lưu khi chưa xác định ngành.'}</p>}
          <p className="form-text mb-0">Đã chọn {values.nganh_hoc_ids.length} ngành.</p>
        </>}{fieldError('nganh_hoc_ids')}
      </section>

      <section className="school-editor program-section" aria-labelledby="program-fees-heading"><h2 id="program-fees-heading">D. Học phí & học bổng</h2><div className="row g-3">
        {input('hoc_phi_tu', 'Học phí từ', { type: 'number', min: 0, max: '9999999999999.99', step: '0.01' })}
        {input('hoc_phi_den', 'Học phí đến', { type: 'number', min: values.hoc_phi_tu === '' ? 0 : values.hoc_phi_tu, max: '9999999999999.99', step: '0.01' })}
        {input('don_vi_tien', 'Đơn vị tiền', { placeholder: 'VD: KRW', maxLength: 3, pattern: '[A-Za-z]{3}', required: hasFee, disabled: !hasFee })}
        {select('chu_ky_hoc_phi', 'Chu kỳ học phí', <><option value="">Chưa xác định</option>{Object.entries(feeCycles).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</>, { required: hasFee, disabled: !hasFee })}
        <p className="col-12 form-text mb-0">Có thể nhập một đầu hoặc cả hai đầu. Số 0 là mức học phí đã biết. Khi để trống cả hai, đơn vị tiền và chu kỳ sẽ không được lưu.</p>
        {textarea('thong_tin_hoc_bong', 'Thông tin học bổng')}
      </div></section>

      <section className="school-editor program-section" aria-labelledby="program-dates-heading"><h2 id="program-dates-heading">E. Thời gian tuyển sinh</h2><div className="row g-3">
        {input('ngay_mo_don', 'Ngày mở đơn', { type: 'date', min: '1000-01-01', max: '9999-12-31' })}
        {input('han_nop_ho_so', 'Hạn nộp hồ sơ', { type: 'date', min: values.ngay_mo_don || '1000-01-01', max: '9999-12-31' })}
      </div></section>

      <section className="school-editor program-section" aria-labelledby="program-status-heading"><h2 id="program-status-heading">F. Trạng thái</h2><div className="row g-3">
        {select('trang_thai', 'Trạng thái', Object.entries(programStatuses).map(([value, label]) => <option key={value} value={value}>{label}</option>), { required: true })}
      </div></section>
      <div className="d-flex flex-wrap gap-2 mt-4"><button type="submit" className="btn btn-primary">{busy ? 'Đang lưu…' : 'Lưu chương trình'}</button><button type="button" className="btn btn-outline-primary" onClick={() => navigate(path)}>Hủy / Về danh sách</button></div>
    </fieldset>
  </form>
}
