import { useEffect, useRef, useState } from 'react'
import api from '../../api/client.js'
import ServiceSection from '../public/ServiceSection.jsx'
import { formatServiceSelection } from '../public/serviceContent.js'
import useServiceImages from './useServiceImages.jsx'
import './service-editor.css'

export default function ServiceForm({ service, onSaved, onCancel }) {
  const [values, setValues] = useState(() => ({
    ten_dich_vu: service?.ten_dich_vu || '', duong_dan: service?.duong_dan || '',
    tom_tat: service?.tom_tat || '', noi_dung: service?.noi_dung || '',
    thu_tu: service?.thu_tu ?? 0, trang_thai: service?.trang_thai || 'NHAP',
  }))
  const [errors, setErrors] = useState({})
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [file, setFile] = useState(null)
  const [removeImage, setRemoveImage] = useState(false)
  const [imageError, setImageError] = useState('')
  const [previewImage, setPreviewImage] = useState(service?.hinh_anh_url || '')
  const [showPreview, setShowPreview] = useState(false)
  const titleRef = useRef(null), bodyRef = useRef(null), fileRef = useRef(null)
  const inlineImages = useServiceImages({ value: values.noi_dung, onChange: noi_dung => setValues(v => ({ ...v, noi_dung })), textareaRef: bodyRef, existingUrls: service?.anh_noi_dung, coverFile: file })
  const objectUrl = useRef(null), submitting = useRef(false)
  useEffect(() => { titleRef.current?.focus() }, [])
  useEffect(() => () => { if (objectUrl.current) URL.revokeObjectURL(objectUrl.current) }, [])
  function change(event) { setValues(v => ({ ...v, [event.target.name]: event.target.value })) }
  function releaseImage() {
    if (objectUrl.current) URL.revokeObjectURL(objectUrl.current)
    objectUrl.current = null; setFile(null); setImageError('')
    setErrors(v => ({ ...v, hinh_anh: undefined, xoa_anh: undefined }))
  }
  function resetImage() {
    releaseImage(); setRemoveImage(false); setPreviewImage(service?.hinh_anh_url || '')
    if (fileRef.current) fileRef.current.value = ''
  }
  function chooseImage(event) {
    const selected = event.target.files?.[0]
    resetImage()
    if (!selected) return
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(selected.type) || selected.size > 4 * 1024 * 1024) {
      setImageError('Chọn ảnh JPG, PNG hoặc WebP không quá 4 MB.'); return
    }
    objectUrl.current = URL.createObjectURL(selected)
    setFile(selected); setPreviewImage(objectUrl.current)
  }
  function clearImage() {
    releaseImage(); setRemoveImage(Boolean(service?.hinh_anh)); setPreviewImage('')
    if (fileRef.current) fileRef.current.value = ''
  }
  function format(type) {
    const input = bodyRef.current
    const next = formatServiceSelection(values.noi_dung, input.selectionStart, input.selectionEnd, type)
    setValues(v => ({ ...v, noi_dung: next.value }))
    requestAnimationFrame(() => { input.focus(); input.setSelectionRange(next.start, next.end) })
  }
  async function submit(event) {
    event.preventDefault()
    if (submitting.current || imageError || inlineImages.uploading) return
    if (Object.values(inlineImages.files).reduce((n, f) => n + f.size, file?.size || 0) > 12 * 1024 * 1024) {
      setError('Tổng ảnh mới trong mỗi lần lưu không được vượt quá 12 MB, gồm cả ảnh đại diện.'); return
    }
    submitting.current = true; setBusy(true); setError(''); setErrors({})
    const body = { ...values, ten_dich_vu: values.ten_dich_vu.trim(), duong_dan: values.duong_dan.trim(),
      tom_tat: values.tom_tat.trim() || null, noi_dung: values.noi_dung.trim(), xoa_anh: removeImage }
    const url = '/noi-dung/dich-vu' + (service ? '/' + service.id : '')
    try {
      let response
      if (file || Object.keys(inlineImages.files).length) {
        const payload = new FormData()
        Object.entries(body).forEach(([key, value]) => payload.append(key, typeof value === 'boolean' ? (value ? '1' : '0') : value ?? ''))
        if (file) payload.append('hinh_anh', file)
        Object.entries(inlineImages.files).forEach(([key, image]) => payload.append('tep_anh[' + key + ']', image))
        if (service) payload.append('_method', 'PUT')
        response = await api.post(url, payload)
      } else response = service ? await api.put(url, body) : await api.post(url, body)
      onSaved(response.data.message)
    } catch (failure) {
      if (failure.response?.status === 422) setErrors(failure.response.data.errors || {})
      setError(failure.response?.status === 413 ? 'Ảnh vượt giới hạn tải lên của máy chủ.' : failure.response?.data?.message || 'Không lưu được dịch vụ. Vui lòng thử lại.')
    } finally { submitting.current = false; setBusy(false) }
  }
  const fieldError = name => errors[name] && <div id={'service-error-' + name} className="invalid-feedback d-block" role="alert">{errors[name][0]}</div>
  const input = name => ({ name, value: values[name], onChange: change, 'aria-invalid': Boolean(errors[name]), 'aria-describedby': errors[name] ? 'service-error-' + name : undefined })
  return <form className="school-editor hp-service-editor mb-4" onSubmit={submit}>
    <h2>{service ? 'Sửa dịch vụ' : 'Thêm dịch vụ'}</h2>
    {error && <div className="alert alert-danger" role="alert">{error}</div>}
    <fieldset disabled={busy || inlineImages.uploading}><div className="row g-3">
      <div className="col-md-7"><label className="form-label" htmlFor="service-name">Tên dịch vụ *</label><input ref={titleRef} id="service-name" className="form-control" {...input('ten_dich_vu')} maxLength={255} required />{fieldError('ten_dich_vu')}</div>
      <div className="col-md-5"><label className="form-label" htmlFor="service-slug">Đường dẫn *</label><input id="service-slug" className="form-control" {...input('duong_dan')} maxLength={191} pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="du-hoc-han-quoc" required />{fieldError('duong_dan')}<p className="form-text">Giữ đường dẫn hiện có. Nội dung hiển thị trực tiếp trên trang Dịch vụ.</p></div>
      <div className="col-12"><label className="form-label" htmlFor="service-image">Ảnh đại diện</label><input ref={fileRef} id="service-image" type="file" className="form-control" accept="image/jpeg,image/png,image/webp" onChange={chooseImage} aria-invalid={Boolean(imageError || errors.hinh_anh)} aria-describedby="service-image-help" /><p id="service-image-help" className="form-text">Ảnh thật JPG, PNG hoặc WebP; tối đa 4 MB, mỗi chiều tối đa 6000 px. Không chọn tệp mới sẽ giữ ảnh hiện tại.</p>
        {imageError && <p className="text-danger" role="alert">{imageError}</p>}{fieldError('hinh_anh')}{fieldError('xoa_anh')}
        {previewImage && <img className="service-editor-image" src={previewImage} alt="Xem trước ảnh dịch vụ" />}
        <div className="service-editor-image-actions">
          {previewImage && <button type="button" className="btn btn-outline-danger btn-sm" onClick={clearImage}>Gỡ ảnh đại diện</button>}
          {(file || removeImage || imageError) && <button type="button" className="btn btn-outline-primary btn-sm" onClick={resetImage}>Hoàn tác thay đổi ảnh</button>}
        </div>
        {removeImage && <p className="form-text">Ảnh sẽ được gỡ khỏi dịch vụ khi bạn lưu.</p>}
      </div>
      <div className="col-12"><label className="form-label" htmlFor="service-summary">Tóm tắt</label><textarea id="service-summary" className="form-control" {...input('tom_tat')} rows={3} maxLength={16000} />{fieldError('tom_tat')}</div>
      <div className="col-12"><label className="form-label" htmlFor="service-content">Nội dung *</label>
        <div className="service-editor-toolbar" role="group" aria-label="Định dạng nội dung">{[['heading','Tiêu đề phụ'],['subheading','Tiêu đề nhỏ'],['paragraph','Đoạn văn'],['bullet','Danh sách'],['ordered','Đánh số']].map(([type,label]) => <button key={type} type="button" className="btn btn-outline-primary btn-sm" onClick={() => format(type)}>{label}</button>)}{inlineImages.toolbar}</div>
        <textarea ref={bodyRef} id="service-content" className="form-control" {...input('noi_dung')} aria-describedby="service-content-help service-error-noi_dung" rows={12} maxLength={100000} required />
        <p id="service-content-help" className="form-text">Chọn dòng rồi bấm định dạng. Tiêu đề dùng ## hoặc ###; danh sách dùng dấu - hoặc số 1. Để một dòng trống giữa các đoạn. Nội dung hiển thị đầy đủ trên trang Dịch vụ.</p>{fieldError('noi_dung')}
        {Object.entries(errors).filter(([key]) => key.startsWith('tep_anh')).map(([key, messages]) => <p key={key} className="text-danger" role="alert">{messages[0]}</p>)}
        {inlineImages.editor}
      </div>
      <div className="col-md-4"><label className="form-label" htmlFor="service-order">Thứ tự</label><input id="service-order" className="form-control" type="number" min="0" max="65535" {...input('thu_tu')} required />{fieldError('thu_tu')}<p className="form-text">Số nhỏ hiển thị trước.</p></div>
      <div className="col-md-4"><label className="form-label" htmlFor="service-status">Trạng thái</label><select id="service-status" className="form-select" {...input('trang_thai')}><option value="NHAP">Nháp</option><option value="CONG_KHAI">Công khai</option><option value="AN">Ẩn</option></select>{fieldError('trang_thai')}</div>
    </div>
    <div className="service-editor-actions">
      <button type="submit" className="btn btn-primary" disabled={Boolean(imageError)}>{busy ? 'Đang lưu…' : 'Lưu dịch vụ'}</button>
      <button type="button" className="btn btn-outline-primary" aria-expanded={showPreview} aria-controls="service-preview" onClick={() => setShowPreview(v => !v)}>{showPreview ? 'Đóng xem trước' : 'Xem trước nội dung'}</button>
      <button type="button" className="btn btn-outline-primary" onClick={onCancel}>Hủy</button>
    </div></fieldset>
    {showPreview && <div id="service-preview" className="service-editor-preview"><p className="form-text">Bản xem trước chưa lưu. Ảnh trên trang công khai sẽ xen kẽ theo thứ tự dịch vụ.</p><ServiceSection preview service={{ ...values, id: service?.id, hinh_anh_url: previewImage, anh_noi_dung: inlineImages.imageUrls }} /></div>}
  </form>
}
