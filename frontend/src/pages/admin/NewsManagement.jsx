import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import { ContentSubnav } from './ContentPageEditor.jsx'
import ContentPagination from './ContentPagination.jsx'
import { vietnamDate, utcFromVietnam } from './contentDates.js'
import './content.css'

const statuses = { NHAP: 'Nháp', CONG_KHAI: 'Công khai', AN: 'Ẩn' }
const empty = { danh_muc_tin_id: '', tieu_de: '', duong_dan: '', tom_tat: '', noi_dung: '', trang_thai: 'NHAP', xuat_ban_luc: '' }

export default function NewsManagement() {
  const [page, setPage] = useState(1)
  const [pagination, setPagination] = useState(null)

  const [items, setItems] = useState([]); const [categories, setCategories] = useState([]); const [editor, setEditor] = useState(null); const [loading, setLoading] = useState(true); const [error, setError] = useState(''); const [notice, setNotice] = useState(''); const [revision, setRevision] = useState(0)
  useEffect(() => {
    const c = new AbortController()
    let changingPage = false
    Promise.all([api.get('/noi-dung/tin-tuc', { params: { page }, signal: c.signal }), api.get('/noi-dung/danh-muc-tin', { signal: c.signal })]).then(([posts, cats]) => {
      if (c.signal.aborted) return
      if (page > posts.data.data.pagination.last_page) {
        changingPage = true; setPage(posts.data.data.pagination.last_page); return
      }
      setItems(posts.data.data.items); setPagination(posts.data.data.pagination); setCategories(cats.data.data.items)
    }).catch((e) => { if (!c.signal.aborted) setError(e.response?.data?.message || 'Không tải được tin tức.') })
      .finally(() => { if (!c.signal.aborted && !changingPage) setLoading(false) })
    return () => c.abort()
  }, [page, revision])
  function changePage(next) { setLoading(true); setError(''); setPage(next) }
  function reload() { setLoading(true); setError(''); setRevision((v) => v + 1) }

  function saved(message) { setEditor(null); setNotice(message); reload() }
  async function remove(item) { if (!window.confirm(`Xóa bài viết “${item.tieu_de}”?`)) return; try { const { data } = await api.delete(`/noi-dung/tin-tuc/${item.id}`); setNotice(data.message); reload() } catch (e) { setError(e.response?.data?.message || 'Không thể xóa bài viết.') } }
  return <section><div className="admin-page-heading"><div><p className="eyebrow">NỘI DUNG WEBSITE</p><h1>Quản lý tin tức</h1></div><Link className="btn btn-outline-primary btn-sm" to="/admin/noi-dung">Về nội dung website</Link></div><ContentSubnav current="tin-tuc" />{notice && <div className="alert alert-success" role="status">{notice}</div>}{error && <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link btn-sm" type="button" onClick={reload}>Tải lại danh sách</button></div>}<button className="btn btn-primary mb-3" type="button" disabled={Boolean(editor)} onClick={() => setEditor({ post: null })}>Thêm bài viết</button>{editor && <NewsForm key={editor.post?.id ?? 'new'} post={editor.post} categories={categories} onSaved={saved} onCancel={() => setEditor(null)} />}{loading ? <p className="py-4 text-muted" role="status">Đang tải tin tức…</p> : error ? null : items.length ? <div className="content-list">{items.map((item) => <article className="content-list-item" key={item.id}><div><h2>{item.tieu_de}</h2><p>{item.tom_tat || 'Chưa có tóm tắt.'}</p><small className="content-status">{item.danh_muc_tin?.ten_danh_muc || 'Chưa có danh mục'} · {statuses[item.trang_thai]}</small></div><div className="d-flex gap-2"><button className="btn btn-outline-primary btn-sm" type="button" onClick={() => setEditor({ post: item })}>Sửa</button><button className="btn btn-outline-danger btn-sm" type="button" onClick={() => remove(item)}>Xóa</button></div></article>)}</div> : <div className="admin-placeholder"><h2>Chưa có bài viết</h2><p className="text-muted mb-0">Soạn bài viết đầu tiên cho website.</p></div>}{!error && <ContentPagination pagination={pagination} page={page} disabled={loading || Boolean(editor)} onChange={changePage} />}</section>
}

function NewsForm({ post, categories, onSaved, onCancel }) {
  const [values, setValues] = useState(() => ({ ...empty, ...post, danh_muc_tin_id: post?.danh_muc_tin_id || '', xuat_ban_luc: vietnamDate(post?.xuat_ban_luc) })); const [errors, setErrors] = useState({}); const [error, setError] = useState(''); const [busy, setBusy] = useState(false); const ref = useRef(null)
  useEffect(() => ref.current?.focus(), [])
  function change(e) { setValues((v) => ({ ...v, [e.target.name]: e.target.value })) }
  async function submit(e) { e.preventDefault(); setBusy(true); setError(''); setErrors({}); try { const payload = { ...values, danh_muc_tin_id: Number(values.danh_muc_tin_id), tieu_de: values.tieu_de.trim(), duong_dan: values.duong_dan.trim(), tom_tat: (values.tom_tat ?? '').trim() || null, noi_dung: values.noi_dung.trim(), xuat_ban_luc: utcFromVietnam(values.xuat_ban_luc) }; const { data } = post ? await api.put(`/noi-dung/tin-tuc/${post.id}`, payload) : await api.post('/noi-dung/tin-tuc', payload); onSaved(data.message) } catch (failure) { if (failure.response?.status === 422) setErrors(failure.response.data.errors || {}); setError(failure.response?.data?.message || 'Không lưu được bài viết.') } finally { setBusy(false) } }
  const fieldError = (n) => errors[n] && <div className="invalid-feedback d-block">{errors[n][0]}</div>
  return <form className="school-editor mb-4" onSubmit={submit}><h2>{post ? 'Sửa bài viết' : 'Thêm bài viết'}</h2>{error && <div className="alert alert-danger" role="alert">{error}</div>}<fieldset disabled={busy}><div className="row g-3"><div className="col-md-8"><label className="form-label" htmlFor="post-title">Tiêu đề *</label><input ref={ref} id="post-title" className="form-control" name="tieu_de" value={values.tieu_de} onChange={change} required />{fieldError('tieu_de')}</div><div className="col-md-4"><label className="form-label" htmlFor="post-category">Danh mục *</label><select id="post-category" className="form-select" name="danh_muc_tin_id" value={values.danh_muc_tin_id} onChange={change} required><option value="">Chọn danh mục</option>{categories.map((item) => <option key={item.id} value={item.id}>{item.ten_danh_muc}</option>)}</select>{fieldError('danh_muc_tin_id')}</div><div className="col-md-7"><label className="form-label" htmlFor="post-slug">Đường dẫn *</label><input id="post-slug" className="form-control" name="duong_dan" value={values.duong_dan} onChange={change} required />{fieldError('duong_dan')}</div><div className="col-md-5"><label className="form-label" htmlFor="post-status">Trạng thái</label><select id="post-status" className="form-select" name="trang_thai" value={values.trang_thai} onChange={change}>{Object.entries(statuses).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select>{fieldError('trang_thai')}</div><div className="col-12"><label className="form-label" htmlFor="post-summary">Tóm tắt</label><textarea id="post-summary" className="form-control" name="tom_tat" rows={3} value={values.tom_tat || ''} onChange={change} /></div><div className="col-12"><label className="form-label" htmlFor="post-content">Nội dung *</label><textarea id="post-content" className="form-control" name="noi_dung" rows={12} value={values.noi_dung} onChange={change} required />{fieldError('noi_dung')}</div><div className="col-md-5"><label className="form-label" htmlFor="post-published">Thời điểm xuất bản</label><input id="post-published" className="form-control" type="datetime-local" step="1" name="xuat_ban_luc" value={values.xuat_ban_luc} onChange={change} />{fieldError('xuat_ban_luc')}<p className="form-text">Giờ Việt Nam (UTC+7). Bài viết hiển thị khi đến thời điểm xuất bản.</p></div></div><div className="d-flex gap-2 mt-3"><button className="btn btn-primary" type="submit">{busy ? 'Đang lưu…' : 'Lưu bài viết'}</button><button className="btn btn-outline-primary" type="button" onClick={onCancel}>Hủy</button></div></fieldset></form>
}
