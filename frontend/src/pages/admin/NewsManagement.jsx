import ManagementPageTitle from '../../components/ManagementPageTitle.jsx'
import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import { ContentSubnav } from './ContentPageEditor.jsx'
import ContentPagination from './ContentPagination.jsx'
import NewsForm from './NewsForm.jsx'
import { newsText } from '../public/newsContent.js'
import './content.css'
import './news-editor.css'

const statuses = { NHAP: 'Nháp', CONG_KHAI: 'Công khai', AN: 'Ẩn' }

export default function NewsManagement() {
  const [page, setPage] = useState(1)
  const [filters, setFilters] = useState({ search: '', trang_thai: '' })
  const [search, setSearch] = useState('')
  function openPost(post) { setEditor({post}); setNotice('') }
  function filter(name, value) { setLoading(true); setError(''); setPage(1); setFilters(v => ({ ...v, [name]: value })) }
  const [pagination, setPagination] = useState(null)

  const [items, setItems] = useState([]); const [editor, setEditor] = useState(null); const [loading, setLoading] = useState(true); const [error, setError] = useState(''); const [notice, setNotice] = useState(''); const [revision, setRevision] = useState(0)
  useEffect(() => {
    const c = new AbortController()
    let changingPage = false
    api.get('/noi-dung/tin-tuc', { params: { page, ...Object.fromEntries(Object.entries(filters).filter(([,value]) => value !== '')) }, signal: c.signal }).then((posts) => {
      if (c.signal.aborted) return
      if (page > posts.data.data.pagination.last_page) {
        changingPage = true; setPage(posts.data.data.pagination.last_page); return
      }
      setItems(posts.data.data.items); setPagination(posts.data.data.pagination)
    }).catch((e) => { if (!c.signal.aborted) setError(e.response?.data?.message || 'Không tải được tin tức.') })
      .finally(() => { if (!c.signal.aborted && !changingPage) setLoading(false) })
    return () => c.abort()
  }, [page, revision, filters])
  function changePage(next) { setLoading(true); setError(''); setPage(next) }
  function reload() { setLoading(true); setError(''); setRevision((v) => v + 1) }

  function saved(message) { setEditor(null); setNotice(message); reload() }
  async function remove(item) { if (!window.confirm(`Xóa bài viết “${item.tieu_de}”?`)) return; try { const { data } = await api.delete(`/noi-dung/tin-tuc/${item.id}`); setNotice(data.message); reload() } catch (e) { setError(e.response?.data?.message || 'Không thể xóa bài viết.') } }
  async function hide(item) { try { const { data } = await api.put('/noi-dung/tin-tuc/'+item.id,{trang_thai:'AN'}); setNotice(data.message); reload() } catch(e) { setError(e.response?.data?.message || 'Không thể ẩn bài viết.') } }
  return <section className="hp-content-admin"><div className="admin-page-heading management-intro"><div><ManagementPageTitle>Quản lý tin tức</ManagementPageTitle></div><Link className="btn btn-outline-primary btn-sm" to="/admin/noi-dung">Về nội dung website</Link></div><ContentSubnav current="tin-tuc" />{notice && <div className="alert alert-success" role="status">{notice}</div>}{error && <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link btn-sm" type="button" onClick={reload}>Tải lại danh sách</button></div>}{editor ? <NewsForm key={editor.post?.id ?? 'new'} post={editor.post} onSaved={saved} onCancel={() => setEditor(null)} /> : <><button className="btn btn-primary mb-3" type="button" disabled={Boolean(editor)} onClick={() => setEditor({ post: null })}>Thêm bài viết</button><div className="hp-news-admin-filters mb-3" role="search"><label>Tìm bài viết<input className="form-control" value={search} maxLength={255} onChange={e => setSearch(e.target.value)} onKeyDown={e=>{if(e.key==='Enter' && !editor){e.preventDefault();filter('search',search.trim())}}} placeholder="Tiêu đề hoặc đường dẫn"/></label><button className="btn btn-outline-primary" type="button" disabled={Boolean(editor)} onClick={()=>filter('search',search.trim())}>Tìm kiếm</button><label>Lọc trạng thái<select aria-label="Lọc trạng thái" className="form-select" value={filters.trang_thai} disabled={Boolean(editor)} onChange={e => filter('trang_thai', e.target.value)}><option value="">Tất cả trạng thái</option>{Object.entries(statuses).map(([v,l]) => <option key={v} value={v}>{l}</option>)}</select></label></div>{loading ? <p className="py-4 text-muted" role="status">Đang tải tin tức…</p> : error ? null : items.length ? <div className="content-list">{items.map((item) => <article className="content-list-item" key={item.id}><div><h2>{item.tieu_de}</h2><p>{item.tom_tat || newsText(item.noi_dung).replace(/\s+/g,' ').slice(0,220)}</p><small className="content-status" data-status={item.trang_thai}>{statuses[item.trang_thai]}</small></div><div className="d-flex flex-wrap gap-2"><button className="btn btn-outline-primary btn-sm" type="button" onClick={() => openPost(item)}>Sửa</button>{item.trang_thai==='CONG_KHAI' && <button className="btn btn-outline-secondary btn-sm" type="button" onClick={() => hide(item)}>Ẩn bài</button>}<button className="btn btn-outline-danger btn-sm" type="button" disabled={Boolean(editor)} onClick={() => remove(item)}>Xóa</button></div></article>)}</div> : <div className="admin-placeholder"><h2>Chưa có bài viết phù hợp</h2><p className="text-muted mb-0">Thay đổi bộ lọc hoặc thêm bài viết mới.</p></div>}{!error && <ContentPagination pagination={pagination} page={page} disabled={loading || Boolean(editor)} onChange={changePage} />}</>}</section>
}
