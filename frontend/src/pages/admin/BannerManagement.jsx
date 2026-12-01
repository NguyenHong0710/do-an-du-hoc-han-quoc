import ManagementPageTitle from '../../components/ManagementPageTitle.jsx'
import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import BannerForm from './BannerForm.jsx'
import './banner.css'
import { ContentSubnav } from './ContentPageEditor.jsx'

const formatDate = (value) => value ? new Date(value).toLocaleString('vi-VN') : 'Không giới hạn'

function scheduleNote(banner) {
  if (banner.trang_thai === 'AN') return 'Không hiển thị công khai'
  const now = Date.now()
  if (banner.hien_thi_tu && new Date(banner.hien_thi_tu).getTime() > now) return 'Chưa đến lịch hiển thị'
  if (banner.hien_thi_den && new Date(banner.hien_thi_den).getTime() < now) return 'Đã hết lịch hiển thị'
  return 'Đang trong lịch hiển thị'
}

export default function BannerManagement() {
  const [items, setItems] = useState([])
  const [pagination, setPagination] = useState(null)
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [editor, setEditor] = useState(null)
  const [working, setWorking] = useState(false)
  const workingRef = useRef(false)
  const addButton = useRef(null)

  useEffect(() => {
    const controller = new AbortController()
    api.get('/banner', { params: { page }, signal: controller.signal }).then(({ data }) => {
      if (controller.signal.aborted) return
      setItems(data.data.items)
      setPagination(data.data.pagination)
    }).catch((failure) => {
      if (failure.code !== 'ERR_CANCELED') setError('Không tải được danh sách Banner. Vui lòng thử lại.')
    }).finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [page, revision])

  function reload() {
    setLoading(true)
    setError('')
    setRevision((current) => current + 1)
  }

  function changePage(nextPage) {
    setLoading(true)
    setError('')
    setPage(nextPage)
  }

  async function edit(banner) {
    if (workingRef.current) return
    workingRef.current = true
    setWorking(true)
    setError('')
    setNotice('')
    try {
      const { data } = await api.get(`/banner/${banner.id}`)
      setEditor({ banner: data.data })
    } catch (failure) {
      setError(failure.response?.data?.message || 'Không tải được Banner. Vui lòng thử lại.')
    } finally { workingRef.current = false; setWorking(false) }
  }

  async function toggle(banner) {
    if (workingRef.current) return
    workingRef.current = true
    setWorking(true)
    setError('')
    setNotice('')
    try {
      const { data } = await api.put(`/banner/${banner.id}`, { trang_thai: banner.trang_thai === 'HIEN' ? 'AN' : 'HIEN' })
      setNotice(data.message)
      reload()
    } catch (failure) {
      setError(failure.response?.data?.message || 'Không đổi được trạng thái. Vui lòng thử lại.')
    } finally { workingRef.current = false; setWorking(false) }
  }

  function closeEditor() {
    setEditor(null)
    addButton.current?.focus()
  }

  return <section className="hp-content-admin">
    <div className="admin-page-heading management-intro banner-page-heading">
      <div><ManagementPageTitle>Banner trang chủ</ManagementPageTitle></div>
      <div className="content-heading-actions"><Link className="btn btn-outline-primary" to="/admin/noi-dung">Về nội dung website</Link><Link className="btn btn-outline-primary" to="/">Xem trang chủ</Link></div>
    </div>
    <ContentSubnav current="banner" />
    {notice && <div className="alert alert-success" role="status">{notice}</div>}
    {error && <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link btn-sm" type="button" onClick={reload}>Tải lại</button></div>}
    <div className="banner-toolbar"><p className="mb-0 text-muted">{pagination ? `${pagination.total} Banner` : 'Danh sách Banner'}</p><button ref={addButton} className="btn btn-primary" type="button" disabled={Boolean(editor) || working} onClick={() => { setEditor({ banner: null }); setNotice('') }}>Thêm Banner</button></div>
    {editor && <BannerForm key={editor.banner?.id || 'new'} banner={editor.banner} onCancel={closeEditor} onSaved={(message) => { closeEditor(); setNotice(message); reload() }} />}
    {loading ? <p className="py-4 text-muted" role="status">Đang tải danh sách…</p> : !error && items.length === 0 ? <div className="admin-placeholder"><h2>Chưa có Banner</h2><p className="text-muted mb-0">Chọn “Thêm Banner” để tải ảnh đầu tiên cho trang chủ.</p></div> : <div className="banner-list" aria-busy={working}>
      {items.map((banner) => <article className="banner-card" key={banner.id}>
        <img className="banner-list-preview" src={banner.hinh_anh_url} alt={banner.tieu_de || ''} />
        <div className="banner-card-details">
          <div className="d-flex flex-wrap align-items-start gap-2"><h2 className={banner.tieu_de ? undefined : 'text-muted fw-normal'}>{banner.tieu_de || 'Không có tiêu đề'}</h2><span className={`badge ${banner.trang_thai === 'HIEN' ? 'text-bg-success' : 'text-bg-secondary'}`}>{banner.trang_thai === 'HIEN' ? 'Hiện' : 'Ẩn'}</span></div>
          <p className="text-muted small mb-3">{scheduleNote(banner)}</p>
          <dl className="banner-meta"><div><dt>Vị trí</dt><dd>{banner.vi_tri === 'TRANG_CHU' ? 'Trang chủ' : banner.vi_tri}</dd></div><div><dt>Thứ tự</dt><dd>{banner.thu_tu}</dd></div><div><dt>Hiển thị từ</dt><dd>{formatDate(banner.hien_thi_tu)}</dd></div><div><dt>Hiển thị đến</dt><dd>{formatDate(banner.hien_thi_den)}</dd></div></dl>
          {banner.lien_ket && <p className="banner-link"><a href={banner.lien_ket} target="_blank" rel="noopener noreferrer">{banner.lien_ket}</a></p>}
          <div className="d-flex flex-wrap gap-2"><button className="btn btn-outline-primary btn-sm" type="button" disabled={working || Boolean(editor)} onClick={() => edit(banner)}>Sửa<span className="visually-hidden"> {banner.tieu_de}</span></button><button className="btn btn-outline-primary btn-sm" type="button" disabled={working || Boolean(editor)} onClick={() => toggle(banner)}>{banner.trang_thai === 'HIEN' ? 'Ẩn Banner' : 'Hiện Banner'}<span className="visually-hidden"> {banner.tieu_de}</span></button></div>
        </div>
      </article>)}
    </div>}
    {pagination?.last_page > 1 && <nav className="banner-pagination" aria-label="Phân trang Banner"><button className="btn btn-outline-primary btn-sm" type="button" disabled={loading || page <= 1 || Boolean(editor) || working} onClick={() => changePage(page - 1)}>Trang trước</button><span>Trang {page} / {pagination.last_page}</span><button className="btn btn-outline-primary btn-sm" type="button" disabled={loading || page >= pagination.last_page || Boolean(editor) || working} onClick={() => changePage(page + 1)}>Trang sau</button></nav>}
  </section>
}
