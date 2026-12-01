import ManagementPageTitle from '../../components/ManagementPageTitle.jsx'
import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import { ContentSubnav } from './ContentPageEditor.jsx'
import ContentPagination from './ContentPagination.jsx'
import './content.css'
import ServiceForm from './ServiceForm.jsx'
import './service-editor.css'

const statusLabels = { NHAP: 'Nháp', CONG_KHAI: 'Công khai', AN: 'Ẩn' }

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
  return <section className="hp-service-admin hp-content-admin"><div className="admin-page-heading management-intro"><div><ManagementPageTitle>Quản lý dịch vụ</ManagementPageTitle></div><Link className="btn btn-outline-primary btn-sm" to="/admin/noi-dung">Về nội dung website</Link></div><ContentSubnav current="dich-vu" />{notice && <div className="alert alert-success" role="status">{notice}</div>}{error && <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link btn-sm" type="button" onClick={reload}>Tải lại danh sách</button></div>}<button className="btn btn-primary mb-3" type="button" disabled={Boolean(editor)} onClick={() => setEditor({ service: null })}>Thêm dịch vụ</button>{editor && <ServiceForm key={editor.service?.id ?? 'new'} service={editor.service} onSaved={saved} onCancel={() => setEditor(null)} />}{loading ? <p className="py-4 text-muted" role="status">Đang tải dịch vụ…</p> : error ? null : items.length ? <div className="content-list">{items.map((item) => <article className="content-list-item" key={item.id}><div>{item.hinh_anh_url && <img className="service-admin-thumb" src={item.hinh_anh_url} alt="" />}<h2>{item.ten_dich_vu}</h2><p>{item.tom_tat || 'Chưa có tóm tắt.'}</p><div className="content-meta"><span className="content-status" data-status={item.trang_thai}>{statusLabels[item.trang_thai]}</span><small>/{item.duong_dan} · Thứ tự: {item.thu_tu}</small></div></div><div className="service-admin-actions"><button className="btn btn-outline-primary btn-sm" type="button" onClick={() => setEditor({ service: item })}>Sửa</button><button className="btn btn-outline-danger btn-sm" type="button" onClick={() => remove(item)}>Xóa</button></div></article>)}</div> : <div className="admin-placeholder"><h2>Chưa có dịch vụ</h2><p className="text-muted mb-0">Thêm nội dung dịch vụ để hiển thị trên website.</p></div>}{!error && <ContentPagination pagination={pagination} page={page} disabled={loading || Boolean(editor)} onChange={changePage} />}</section>
}
