import { useEffect, useRef, useState } from 'react'
import api from '../../api/client.js'

function localDate(value) {
  if (!value) return ''
  const date = new Date(value)
  return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 19)
}

function utcDate(value) {
  return value ? new Date(value).toISOString().slice(0, 19).replace('T', ' ') : ''
}

export default function BannerForm({ banner, onSaved, onCancel }) {
  const [values, setValues] = useState(() => ({
    tieu_de: banner?.tieu_de || '',
    lien_ket: banner?.lien_ket || '',
    vi_tri: banner?.vi_tri || 'TRANG_CHU',
    thu_tu: banner?.thu_tu ?? 0,
    hien_thi_tu: localDate(banner?.hien_thi_tu),
    hien_thi_den: localDate(banner?.hien_thi_den),
    trang_thai: banner?.trang_thai || 'AN',
  }))
  const [file, setFile] = useState(null)
  const [preview, setPreview] = useState(banner?.hinh_anh_url || '')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [errors, setErrors] = useState({})
  const submitting = useRef(false)
  const titleInput = useRef(null)
  const previewUrl = useRef(null)

  useEffect(() => { titleInput.current?.focus() }, [])
  useEffect(() => () => { if (previewUrl.current) URL.revokeObjectURL(previewUrl.current) }, [])

  function change(event) {
    setValues((current) => ({ ...current, [event.target.name]: event.target.value }))
  }

  function chooseImage(event) {
    const selected = event.target.files?.[0] || null
    if (previewUrl.current) URL.revokeObjectURL(previewUrl.current)
    previewUrl.current = null
    setFile(null)
    setPreview(banner?.hinh_anh_url || '')
    setErrors((current) => ({ ...current, hinh_anh: null }))
    if (!selected) return
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(selected.type) || selected.size > 4 * 1024 * 1024) {
      setErrors((current) => ({ ...current, hinh_anh: ['Chọn ảnh JPG, PNG hoặc WebP không quá 4 MB.'] }))
      event.target.value = ''
      return
    }
    setFile(selected)
    previewUrl.current = URL.createObjectURL(selected)
    setPreview(previewUrl.current)
  }

  async function submit(event) {
    event.preventDefault()
    if (submitting.current) return
    if (!banner && !file) {
      setErrors({ hinh_anh: ['Vui lòng chọn ảnh Banner.'] })
      return
    }
    if (values.hien_thi_tu && values.hien_thi_den && values.hien_thi_den < values.hien_thi_tu) {
      setErrors({ hien_thi_den: ['Thời gian kết thúc không được trước thời gian bắt đầu.'] })
      return
    }
    submitting.current = true
    setBusy(true)
    setError('')
    setErrors({})
    try {
      const payload = new FormData()
      Object.entries(values).forEach(([name, value]) => payload.append(name, name.startsWith('hien_thi_') ? utcDate(value) : value))
      if (file) payload.append('hinh_anh', file)
      // PHP reads multipart uploads through POST; Laravel routes _method=PUT to update.
      if (banner) payload.append('_method', 'PUT')
      const { data } = await api.post(banner ? `/banner/${banner.id}` : '/banner', payload)
      onSaved(data.message)
    } catch (failure) {
      if (failure.response?.status === 422) setErrors(failure.response.data.errors || {})
      setError(failure.response?.status === 413 ? 'Ảnh vượt giới hạn tải lên của máy chủ.' : failure.response?.data?.message || 'Không lưu được Banner. Vui lòng kiểm tra kết nối và thử lại.')
    } finally {
      submitting.current = false
      setBusy(false)
    }
  }

  const fieldError = (name) => errors[name] && <div id={`banner-${name}-error`} className="invalid-feedback d-block" role="alert">{errors[name][0]}</div>
  const inputProps = (name) => ({ id: `banner-${name}`, name, value: values[name], onChange: change, 'aria-invalid': Boolean(errors[name]), 'aria-describedby': errors[name] ? `banner-${name}-error` : undefined })

  return <section className="banner-editor" aria-labelledby="banner-form-title">
    <h2 id="banner-form-title">{banner ? 'Sửa Banner' : 'Thêm Banner'}</h2>
    <p className="text-muted small">Chọn ảnh và nội dung xuất hiện trên trang chủ. Để trống thời gian nếu không giới hạn lịch hiển thị.</p>
    {error && <div className="alert alert-danger" role="alert">{error}</div>}
    <form onSubmit={submit} aria-busy={busy}>
      <fieldset disabled={busy}>
        <div className="row g-3">
          <div className="col-md-7">
            <label className="form-label" htmlFor="banner-tieu_de">Tiêu đề (không bắt buộc)</label>
            <input ref={titleInput} className="form-control" {...inputProps('tieu_de')} maxLength={255} />
            {fieldError('tieu_de')}
          </div>
          <div className="col-md-5">
            <label className="form-label" htmlFor="banner-hinh_anh">Ảnh Banner{banner ? ' (chọn để thay ảnh)' : ''}</label>
            <input id="banner-hinh_anh" type="file" accept="image/jpeg,image/png,image/webp" className="form-control" onChange={chooseImage} required={!banner} aria-invalid={Boolean(errors.hinh_anh)} aria-describedby="banner-image-help banner-hinh_anh-error" />
            <p id="banner-image-help" className="form-text">JPG, PNG, WebP; tối đa 4 MB, mỗi chiều tối đa 6000 px. Nên dùng ảnh ngang. Không chọn ảnh mới khi sửa sẽ giữ ảnh cũ.</p>
            {fieldError('hinh_anh')}
          </div>
          {preview && <div className="col-12"><img className="banner-form-preview" src={preview} alt="Xem trước ảnh Banner" /></div>}
          <div className="col-12">
            <label className="form-label" htmlFor="banner-lien_ket">Liên kết (không bắt buộc)</label>
            <input className="form-control" {...inputProps('lien_ket')} type="url" placeholder="https://..." maxLength={2048} />
            {fieldError('lien_ket')}
          </div>
          <div className="col-md-4">
            <label className="form-label" htmlFor="banner-vi_tri">Vị trí</label>
            <select className="form-select" {...inputProps('vi_tri')}><option value="TRANG_CHU">Trang chủ</option></select>
            {fieldError('vi_tri')}
          </div>
          <div className="col-md-4">
            <label className="form-label" htmlFor="banner-thu_tu">Thứ tự</label>
            <input className="form-control" {...inputProps('thu_tu')} type="number" min="0" max="65535" step="1" required />
            {fieldError('thu_tu')}
          </div>
          <div className="col-md-4">
            <label className="form-label" htmlFor="banner-trang_thai">Trạng thái</label>
            <select className="form-select" {...inputProps('trang_thai')}><option value="AN">Ẩn</option><option value="HIEN">Hiện theo lịch</option></select>
            {fieldError('trang_thai')}
          </div>
          <div className="col-md-6">
            <label className="form-label" htmlFor="banner-hien_thi_tu">Hiển thị từ</label>
            <input className="form-control" {...inputProps('hien_thi_tu')} type="datetime-local" step="1" />
            {fieldError('hien_thi_tu')}
          </div>
          <div className="col-md-6">
            <label className="form-label" htmlFor="banner-hien_thi_den">Hiển thị đến</label>
            <input className="form-control" {...inputProps('hien_thi_den')} type="datetime-local" step="1" />
            {fieldError('hien_thi_den')}
          </div>
        </div>
        <p className="form-text mt-3">Thời gian theo múi giờ trên thiết bị: {Intl.DateTimeFormat().resolvedOptions().timeZone}. Banner chỉ xuất hiện khi chọn Hiện và đang trong lịch hiển thị.</p>
        <div className="d-flex flex-wrap gap-2 mt-4">
          <button className="btn btn-primary" type="submit">{busy ? 'Đang lưu…' : 'Lưu Banner'}</button>
          <button className="btn btn-outline-primary" type="button" onClick={onCancel}>Hủy</button>
        </div>
      </fieldset>
    </form>
  </section>
}
