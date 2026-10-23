import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import './content.css'

const labels = { GIOI_THIEU: 'Giới thiệu', LIEN_HE: 'Liên hệ' }

export default function ContentPageEditor({ code }) {
  return <PageEditor key={code} code={code} />
}

function PageEditor({ code }) {
  const [page, setPage] = useState(null)
  const [values, setValues] = useState({ ma_trang: code, tieu_de: '', tom_tat: '', noi_dung: '', trang_thai: 'AN' })
  const [loading, setLoading] = useState(true)
  const [loaded, setLoaded] = useState(false)
  const [revision, setRevision] = useState(0)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [errors, setErrors] = useState({})
  const [notice, setNotice] = useState('')
  const submitting = useRef(false)

  useEffect(() => {
    const controller = new AbortController()
    api.get(`/noi-dung/trang/theo-ma/${code}`, { signal: controller.signal }).then(({ data }) => {
      if (controller.signal.aborted) return
      if (data.success !== true || (data.data !== null && (!data.data?.id || data.data.ma_trang !== code))) {
        throw new Error('Phản hồi nội dung trang không hợp lệ.')
      }
      setPage(data.data)
      setValues(data.data ? { ...data.data, tom_tat: data.data.tom_tat ?? '' } : { ma_trang: code, tieu_de: labels[code], tom_tat: '', noi_dung: '', trang_thai: 'AN' })
      setLoaded(true)
    }).catch(() => {
      if (!controller.signal.aborted) setError('Không tải được nội dung trang. Vui lòng tải lại trước khi chỉnh sửa.')
    }).finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [code, revision])

  function change(event) { setValues((current) => ({ ...current, [event.target.name]: event.target.value })) }

  async function submit(event) {
    event.preventDefault()
    if (!loaded || submitting.current) return
    submitting.current = true; setBusy(true); setError(''); setErrors({}); setNotice('')
    try {
      const payload = { ...values, ma_trang: code, tieu_de: values.tieu_de.trim(), tom_tat: (values.tom_tat ?? '').trim() || null, noi_dung: values.noi_dung.trim() }
      const response = page ? await api.put(`/noi-dung/trang/${page.id}`, payload) : await api.post('/noi-dung/trang', payload)
      setPage(response.data.data); setValues(response.data.data); setNotice(response.data.message)
    } catch (failure) {
      if (failure.response?.status === 422) setErrors(failure.response.data.errors || {})
      setError(failure.response?.status === 422 ? 'Vui lòng kiểm tra các trường được báo lỗi.' : failure.response?.data?.message || 'Không lưu được nội dung trang.')
    } finally { submitting.current = false; setBusy(false) }
  }

  const fieldError = (name) => errors[name] && <div className="invalid-feedback d-block" role="alert">{errors[name][0]}</div>
  return <section>
    <div className="admin-page-heading"><div><p className="eyebrow">NỘI DUNG WEBSITE</p><h1>{labels[code]}</h1><p className="text-muted mb-0">Chỉnh sửa nội dung trang công khai.</p></div><Link className="btn btn-outline-primary btn-sm" to="/admin/noi-dung">Về nội dung website</Link></div>
    <ContentSubnav current={code.toLowerCase().replace('_', '-')} />
    {loading ? <p role="status" className="py-4 text-muted">Đang tải nội dung…</p> : !loaded ? <div className="alert alert-danger" role="alert">{error} <button type="button" className="btn btn-outline-primary btn-sm" onClick={() => { setError(''); setLoading(true); setRevision((v) => v + 1) }}>Tải lại nội dung</button></div> : <form className="school-editor" onSubmit={submit} aria-busy={busy}>
      {notice && <div className="alert alert-success" role="status">{notice}</div>}{error && <div className="alert alert-danger" role="alert">{error}</div>}
      <fieldset disabled={busy}><div className="row g-3">
        <div className="col-md-8"><label className="form-label" htmlFor="page-title">Tiêu đề *</label><input id="page-title" className="form-control" name="tieu_de" value={values.tieu_de} onChange={change} maxLength={255} required />{fieldError('tieu_de')}</div>
        <div className="col-md-4"><label className="form-label" htmlFor="page-status">Trạng thái *</label><select id="page-status" className="form-select" name="trang_thai" value={values.trang_thai} onChange={change} required><option value="AN">Ẩn</option><option value="CONG_KHAI">Công khai</option></select>{fieldError('trang_thai')}</div>
        <div className="col-12"><label className="form-label" htmlFor="page-summary">Tóm tắt</label><textarea id="page-summary" className="form-control" name="tom_tat" value={values.tom_tat || ''} onChange={change} maxLength={16000} rows={3} />{fieldError('tom_tat')}</div>
        <div className="col-12"><label className="form-label" htmlFor="page-content">Nội dung *</label><textarea id="page-content" className="form-control" name="noi_dung" value={values.noi_dung} onChange={change} maxLength={100000} rows={14} required />{fieldError('noi_dung')}<p className="form-text">Nhập văn bản thuần túy, có thể xuống dòng. Không đưa mật khẩu, token hoặc dữ liệu cá nhân vào nội dung công khai.</p></div>
      </div><div className="d-flex flex-wrap gap-2 mt-3"><button className="btn btn-primary" type="submit">{busy ? 'Đang lưu…' : 'Lưu nội dung'}</button></div></fieldset>
    </form>}
  </section>
}

export function ContentSubnav({ current }) {
  return <nav className="content-subnav" aria-label="Quản lý nội dung"><Link className={current === 'gioi-thieu' ? 'btn btn-sm btn-outline-primary active' : 'btn btn-sm btn-outline-primary'} to="/admin/noi-dung/gioi-thieu">Giới thiệu</Link><Link className={current === 'dich-vu' ? 'btn btn-sm btn-outline-primary active' : 'btn btn-sm btn-outline-primary'} to="/admin/noi-dung/dich-vu">Dịch vụ</Link><Link className={current === 'danh-muc-tin' ? 'btn btn-sm btn-outline-primary active' : 'btn btn-sm btn-outline-primary'} to="/admin/noi-dung/danh-muc-tin">Danh mục tin</Link><Link className={current === 'tin-tuc' ? 'btn btn-sm btn-outline-primary active' : 'btn btn-sm btn-outline-primary'} to="/admin/noi-dung/tin-tuc">Tin tức</Link><Link className={current === 'lien-he' ? 'btn btn-sm btn-outline-primary active' : 'btn btn-sm btn-outline-primary'} to="/admin/noi-dung/lien-he">Liên hệ</Link><Link className={current === 'banner' ? 'btn btn-sm btn-outline-primary active' : 'btn btn-sm btn-outline-primary'} to="/admin/noi-dung/banner">Banner</Link></nav>
}
