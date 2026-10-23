import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import { ContentSubnav } from './ContentPageEditor.jsx'
import ContentPagination from './ContentPagination.jsx'
import './content.css'

const statusLabels = { NHAP: 'Nháp', CONG_KHAI: 'Công khai', AN: 'Ẩn' }
const empty = { ten_dich_vu: '', duong_dan: '', tom_tat: '', noi_dung: '', thu_tu: 0, trang_thai: 'NHAP' }

export default function ServiceManagement() {
  const [page, setPage] = useState(1)
  const [pagination, setPagination] = useState(null)

  const [items, setItems] = useState([]); const [editor, setEditor] = useState(null); const [loading, setLoading] = useState(true); const [error, setError] = useState(''); const [notice, setNotice] = useState(''); const [revision, setRevision] = useState(0)
  useEffect(() => {
    const c = new AbortController()
    let changingPage = false
    api.get('/noi-dung/dich-vu', { params: { page }, signal: c.signal }).then(({ data }) => {
      if (c.signal.aborted) return
      if (page > data.data.pagination.last_page) {
        changingPage = true; setPage(data.data.pagination.last_page); return
      }
      setItems(data.data.items); setPagination(data.data.pagination)
    }).catch((e) => { if (!c.signal.aborted) setError(e.response?.data?.message || 'Không tải được dịch vụ.') })
      .finally(() => { if (!c.signal.aborted && !changingPage) setLoading(false) })
    return () => c.abort()
  }, [page, revision])
  function changePage(next) { setLoading(true); setError(''); setPage(next) }
  function reload() { setLoading(true); setError(''); setRevision((v) => v + 1) }

  function saved(message) { setEditor(null); setNotice(message); reload() }
  async function remove(item) { if (!window.confirm(`Xóa dịch vụ “${item.ten_dich_vu}”?`)) return; try { const { data } = await api.delete(`/noi-dung/dich-vu/${item.id}`); setNotice(data.message); reload() } catch (e) { setError(e.response?.data?.message || 'Không thể xóa dịch vụ.') } }
  return <section><div className="admin-page-heading"><div><p className="eyebrow">NỘI DUNG WEBSITE</p><h1>Quản lý dịch vụ</h1></div><Link className="btn btn-outline-primary btn-sm" to="/admin/noi-dung">Về nội dung website</Link></div><ContentSubnav current="dich-vu" />{notice && <div className="alert alert-success" role="status">{notice}</div>}{error && <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link btn-sm" type="button" onClick={reload}>Tải lại danh sách</button></div>}<button className="btn btn-primary mb-3" type="button" disabled={Boolean(editor)} onClick={() => setEditor({ service: null })}>Thêm dịch vụ</button>{editor && <ServiceForm key={editor.service?.id ?? 'new'} service={editor.service} onSaved={saved} onCancel={() => setEditor(null)} />}{loading ? <p className="py-4 text-muted" role="status">Đang tải dịch vụ…</p> : error ? null : items.length ? <div className="content-list">{items.map((item) => <article className="content-list-item" key={item.id}><div><h2>{item.ten_dich_vu}</h2><p>{item.tom_tat || 'Chưa có tóm tắt.'}</p><small className="content-status">/{item.duong_dan} · {statusLabels[item.trang_thai]}</small></div><div className="d-flex gap-2"><button className="btn btn-outline-primary btn-sm" type="button" onClick={() => setEditor({ service: item })}>Sửa</button><button className="btn btn-outline-danger btn-sm" type="button" onClick={() => remove(item)}>Xóa</button></div></article>)}</div> : <div className="admin-placeholder"><h2>Chưa có dịch vụ</h2><p className="text-muted mb-0">Thêm nội dung dịch vụ để hiển thị trên website.</p></div>}{!error && <ContentPagination pagination={pagination} page={page} disabled={loading || Boolean(editor)} onChange={changePage} />}</section>
}

function ServiceForm({ service, onSaved, onCancel }) {
  const [values, setValues] = useState(() => ({ ...empty, ...service })); const [errors, setErrors] = useState({}); const [error, setError] = useState(''); const [busy, setBusy] = useState(false); const ref = useRef(null)
  useEffect(() => ref.current?.focus(), [])
  function change(e) { setValues((v) => ({ ...v, [e.target.name]: e.target.value })) }
  async function submit(e) { e.preventDefault(); setBusy(true); setError(''); setErrors({}); try { const payload = { ...values, ten_dich_vu: values.ten_dich_vu.trim(), duong_dan: values.duong_dan.trim(), tom_tat: (values.tom_tat ?? '').trim() || null, noi_dung: values.noi_dung.trim() }; const { data } = service ? await api.put(`/noi-dung/dich-vu/${service.id}`, payload) : await api.post('/noi-dung/dich-vu', payload); onSaved(data.message) } catch (failure) { if (failure.response?.status === 422) setErrors(failure.response.data.errors || {}); setError(failure.response?.data?.message || 'Không lưu được dịch vụ.') } finally { setBusy(false) } }
  const fieldError = (n) => errors[n] && <div className="invalid-feedback d-block">{errors[n][0]}</div>
  return <form className="school-editor mb-4" onSubmit={submit}><h2>{service ? 'Sửa dịch vụ' : 'Thêm dịch vụ'}</h2>{error && <div className="alert alert-danger" role="alert">{error}</div>}<fieldset disabled={busy}><div className="row g-3"><div className="col-md-7"><label className="form-label" htmlFor="service-name">Tên dịch vụ *</label><input ref={ref} id="service-name" className="form-control" name="ten_dich_vu" value={values.ten_dich_vu} onChange={change} required />{fieldError('ten_dich_vu')}</div><div className="col-md-5"><label className="form-label" htmlFor="service-slug">Đường dẫn *</label><input id="service-slug" className="form-control" name="duong_dan" value={values.duong_dan} onChange={change} placeholder="tu-van-ho-so" required />{fieldError('duong_dan')}</div><div className="col-12"><label className="form-label" htmlFor="service-summary">Tóm tắt</label><textarea id="service-summary" className="form-control" name="tom_tat" rows={3} value={values.tom_tat || ''} onChange={change} />{fieldError('tom_tat')}</div><div className="col-12"><label className="form-label" htmlFor="service-content">Nội dung *</label><textarea id="service-content" className="form-control" name="noi_dung" rows={10} value={values.noi_dung} onChange={change} required />{fieldError('noi_dung')}</div><div className="col-md-4"><label className="form-label" htmlFor="service-order">Thứ tự</label><input id="service-order" className="form-control" type="number" min="0" name="thu_tu" value={values.thu_tu} onChange={change} /></div><div className="col-md-4"><label className="form-label" htmlFor="service-status">Trạng thái</label><select id="service-status" className="form-select" name="trang_thai" value={values.trang_thai} onChange={change}>{Object.entries(statusLabels).map(([v, l]) => <option value={v} key={v}>{l}</option>)}</select></div></div><div className="d-flex gap-2 mt-3"><button className="btn btn-primary" type="submit">{busy ? 'Đang lưu…' : 'Lưu dịch vụ'}</button><button className="btn btn-outline-primary" type="button" onClick={onCancel}>Hủy</button></div></fieldset></form>
}
