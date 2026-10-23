import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import api from '../../api/client.js'
import './schools.css'

const basePath = '/admin/truong-chuong-trinh'

export default function SchoolEditor() {
  const { id } = useParams()
  return <SchoolLoader key={id || 'new'} id={id} />
}

function SchoolLoader({ id }) {
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [revision, setRevision] = useState(0)

  useEffect(() => {
    const controller = new AbortController()
    Promise.all([
      api.get('/khu-vuc', { signal: controller.signal }),
      id ? api.get(`/truong/${id}`, { signal: controller.signal }) : Promise.resolve(null),
    ]).then(([regions, school]) => {
      if (!controller.signal.aborted) setData({ regions: regions.data.data.items, school: school?.data.data || null })
    }).catch((failure) => {
      if (failure.code !== 'ERR_CANCELED') setError(failure.response?.status === 404 ? 'Không tìm thấy trường.' : 'Không tải được thông tin trường hoặc khu vực. Vui lòng thử lại.')
    })
    return () => controller.abort()
  }, [id, revision])

  return <section className="school-admin">
    <div className="admin-page-heading"><p className="eyebrow">TRƯỜNG & CHƯƠNG TRÌNH</p><h1>{id ? 'Sửa trường' : 'Thêm trường'}</h1><p className="text-muted">Các trường có dấu * là bắt buộc. Ảnh có thể bổ sung sau.</p></div>
    {error ? <div className="alert alert-danger" role="alert">{error} <button type="button" className="btn btn-link btn-sm" onClick={() => { setError(''); setRevision((current) => current + 1) }}>Thử lại</button> <Link to={basePath}>Về danh sách</Link></div>
      : data ? <SchoolForm school={data.school} regions={data.regions} /> : <p className="text-muted" role="status">Đang tải thông tin…</p>}
  </section>
}

function SchoolForm({ school, regions }) {
  const navigate = useNavigate()
  const [values, setValues] = useState(() => ({
    ma_truong: school?.ma_truong || '', ten_truong: school?.ten_truong || '',
    ten_tieng_han: school?.ten_tieng_han || '', ten_tieng_anh: school?.ten_tieng_anh || '',
    website: school?.website || '', khu_vuc_id: school?.khu_vuc_id || '',
    gioi_thieu: school?.gioi_thieu || '', dia_chi: school?.dia_chi || '',
    thong_tin_ky_tuc_xa: school?.thong_tin_ky_tuc_xa || '',
    trang_thai: school?.trang_thai || 'NHAP',
  }))
  const [file, setFile] = useState(null)
  const [preview, setPreview] = useState(school?.hinh_anh_url || '')
  const [imageError, setImageError] = useState('')
  const [errors, setErrors] = useState({})
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const submitting = useRef(false)
  const previewUrl = useRef(null)
  const codeInput = useRef(null)
  const imageInput = useRef(null)
  const selectableRegions = regions.filter((region) => region.trang_thai === 'HOAT_DONG' || region.id === school?.khu_vuc_id)

  useEffect(() => { codeInput.current?.focus() }, [])
  useEffect(() => () => { if (previewUrl.current) URL.revokeObjectURL(previewUrl.current) }, [])

  function change(event) {
    setValues((current) => ({ ...current, [event.target.name]: event.target.value }))
  }

  function chooseImage(event) {
    const selected = event.target.files?.[0] || null
    if (previewUrl.current) URL.revokeObjectURL(previewUrl.current)
    previewUrl.current = null
    setFile(null)
    setPreview(school?.hinh_anh_url || '')
    setImageError('')
    setErrors((current) => ({ ...current, hinh_anh: undefined }))
    if (!selected) return
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(selected.type) || selected.size > 4 * 1024 * 1024) {
      setImageError('Chọn ảnh JPG, PNG hoặc WebP không quá 4 MB. Vui lòng chọn lại ảnh hoặc bỏ chọn tệp.')
      return
    }
    setFile(selected)
    previewUrl.current = URL.createObjectURL(selected)
    setPreview(previewUrl.current)
  }

  function clearImage() {
    imageInput.current.value = ''
    chooseImage({ target: imageInput.current })
  }

  async function submit(event) {
    event.preventDefault()
    if (submitting.current || imageError) return
    submitting.current = true
    setBusy(true)
    setError('')
    setErrors({})
    try {
      const payload = new FormData()
      Object.entries(values).forEach(([name, value]) => payload.append(name, value))
      if (file) payload.append('hinh_anh', file)
      if (school) payload.append('_method', 'PUT')
      const { data } = await api.post(school ? `/truong/${school.id}` : '/truong', payload)
      navigate(basePath, { replace: true, state: { notice: data.message } })
    } catch (failure) {
      if (failure.response?.status === 422) setErrors(failure.response.data.errors || {})
      setError(failure.response?.status === 413 ? 'Ảnh vượt giới hạn tải lên của máy chủ.' : failure.response?.data?.message || 'Không lưu được trường. Vui lòng kiểm tra kết nối và thử lại.')
    } finally { submitting.current = false; setBusy(false) }
  }

  const fieldError = (name) => errors[name] && <div id={`school-${name}-error`} className="invalid-feedback d-block" role="alert">{errors[name][0]}</div>
  const inputProps = (name) => ({ id: `school-${name}`, name, value: values[name], onChange: change, 'aria-invalid': Boolean(errors[name]), 'aria-describedby': errors[name] ? `school-${name}-error` : undefined })

  return <form className="school-editor" onSubmit={submit} aria-busy={busy}>
    {error && <div className="alert alert-danger" role="alert">{error}</div>}
    {!selectableRegions.length && <div className="alert alert-warning" role="status">Chưa có khu vực hoạt động để chọn. Cần bổ sung danh mục trước khi lưu trường.</div>}
    <fieldset disabled={busy}>
      <div className="row g-3">
        <div className="col-md-4"><label className="form-label" htmlFor="school-ma_truong">Mã trường *</label><input ref={codeInput} className="form-control" {...inputProps('ma_truong')} maxLength={30} required />{fieldError('ma_truong')}</div>
        <div className="col-md-8"><label className="form-label" htmlFor="school-ten_truong">Tên trường *</label><input className="form-control" {...inputProps('ten_truong')} maxLength={255} required />{fieldError('ten_truong')}</div>
        <div className="col-md-6"><label className="form-label" htmlFor="school-ten_tieng_han">Tên tiếng Hàn</label><input className="form-control" {...inputProps('ten_tieng_han')} maxLength={255} />{fieldError('ten_tieng_han')}</div>
        <div className="col-md-6"><label className="form-label" htmlFor="school-ten_tieng_anh">Tên tiếng Anh</label><input className="form-control" {...inputProps('ten_tieng_anh')} maxLength={255} />{fieldError('ten_tieng_anh')}</div>
        <div className="col-md-6"><label className="form-label" htmlFor="school-khu_vuc_id">Khu vực *</label><select className="form-select" {...inputProps('khu_vuc_id')} required><option value="">Chọn khu vực</option>{selectableRegions.map((region) => <option key={region.id} value={region.id}>{region.ten_khu_vuc}{region.trang_thai === 'NGUNG_HOAT_DONG' ? ' (ngừng hoạt động — giá trị hiện tại)' : ''}</option>)}</select>{fieldError('khu_vuc_id')}</div>
        <div className="col-md-8"><label className="form-label" htmlFor="school-image">Ảnh trường (không bắt buộc)</label><input ref={imageInput} id="school-image" className="form-control" type="file" accept="image/jpeg,image/png,image/webp" onChange={chooseImage} aria-invalid={Boolean(imageError || errors.hinh_anh)} aria-describedby={`school-image-help${imageError ? ' school-image-error' : ''}${errors.hinh_anh ? ' school-hinh_anh-error' : ''}`} /><p className="form-text" id="school-image-help">JPG, PNG, WebP; tối đa 4 MB, mỗi chiều tối đa 6000 px. Không chọn ảnh mới khi sửa sẽ giữ ảnh cũ.</p>{imageError && <p className="text-danger small" id="school-image-error" role="alert">{imageError}</p>}{fieldError('hinh_anh')}{(file || imageError) && <button type="button" className="btn btn-outline-primary btn-sm mb-3" onClick={clearImage}>Bỏ ảnh vừa chọn</button>}{preview && <img className="school-form-preview" src={preview} alt="Xem trước ảnh trường" />}</div>
        <div className="col-md-4"><label className="form-label" htmlFor="school-trang_thai">Trạng thái *</label><select className="form-select" {...inputProps('trang_thai')} required><option value="NHAP">Nháp</option><option value="CONG_KHAI">Công khai</option><option value="AN">Ẩn</option></select>{fieldError('trang_thai')}</div>
        <div className="col-12"><label className="form-label" htmlFor="school-dia_chi">Địa chỉ / Cơ sở</label><textarea className="form-control" {...inputProps('dia_chi')} rows={4} maxLength={5000} placeholder="Nhập địa chỉ cơ sở chính hoặc mỗi cơ sở một dòng" />{fieldError('dia_chi')}</div>
        <div className="col-12"><label className="form-label" htmlFor="school-website">Website chính thức</label><input className="form-control" type="url" {...inputProps('website')} maxLength={2048} placeholder="https://..." />{fieldError('website')}</div>
        <div className="col-12"><label className="form-label" htmlFor="school-gioi_thieu">Giới thiệu trường</label><textarea className="form-control" {...inputProps('gioi_thieu')} rows={10} maxLength={100000} aria-describedby={`school-intro-help${errors.gioi_thieu ? ' school-gioi_thieu-error' : ''}`} /><p className="form-text" id="school-intro-help">Nhập văn bản giới thiệu tổng quan: lịch sử, vị trí, quy mô, môi trường học tập, thế mạnh và đặc điểm nổi bật. Có thể xuống dòng và để một dòng trống giữa các đoạn; không dùng HTML. GPA, TOPIK, năm trống, ngành, học phí, học bổng và lịch tuyển sinh được quản lý riêng trong Chương trình tuyển sinh.</p>{fieldError('gioi_thieu')}</div>
        <div className="col-12"><label className="form-label" htmlFor="school-thong_tin_ky_tuc_xa">Thông tin ký túc xá</label><textarea className="form-control" {...inputProps('thong_tin_ky_tuc_xa')} rows={4} maxLength={16000} />{fieldError('thong_tin_ky_tuc_xa')}</div>
      </div>
      <div className="d-flex flex-wrap gap-2 mt-4"><button className="btn btn-primary" type="submit" disabled={!selectableRegions.length || Boolean(imageError)}>{busy ? 'Đang lưu…' : 'Lưu trường'}</button><button className="btn btn-outline-primary" type="button" onClick={() => navigate(basePath)}>Hủy / Về danh sách</button></div>
    </fieldset>
  </form>
}
