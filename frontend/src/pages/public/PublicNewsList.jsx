import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import './content.css'

export default function PublicNewsList() {
  const [state, setState] = useState({ status: 'loading', items: [] }); const [category, setCategory] = useState('')
  useEffect(() => { const c = new AbortController(); api.get('/public/tin-tuc', { params: category ? { danh_muc: category } : {}, signal: c.signal }).then(({ data }) => setState({ status: 'ready', items: data.data.items })).catch(() => { if (!c.signal.aborted) setState({ status: 'error', items: [] }) }); return () => c.abort() }, [category])
  const [categories, setCategories] = useState([])
  useEffect(() => { api.get('/public/danh-muc-tin').then(({ data }) => setCategories(data.data.items)).catch(() => setCategories([])) }, [])
  return <section className="container public-content-page"><p className="eyebrow">HP · GÓC THÔNG TIN</p><h1>Tin tức và thông tin du học</h1>{categories.length > 0 && <div className="public-content-filter"><label htmlFor="news-category">Danh mục</label><select id="news-category" className="form-select" value={category} onChange={(e) => setCategory(e.target.value)}><option value="">Tất cả danh mục</option>{categories.map((item) => <option key={item.id} value={item.duong_dan}>{item.ten_danh_muc}</option>)}</select></div>}{state.status === 'loading' ? <p role="status">Đang tải tin tức…</p> : state.status === 'error' ? <p role="alert">Chưa tải được tin tức. Vui lòng thử lại sau.</p> : !state.items.length ? <p className="text-muted">Chưa có bài viết công khai.</p> : <div className="public-content-grid">{state.items.map((item) => <article className="public-content-card" key={item.id}><small>{item.danh_muc_tin?.ten_danh_muc || 'Tin tức'} · {item.xuat_ban_luc ? new Date(item.xuat_ban_luc).toLocaleDateString('vi-VN') : ''}</small><h2><Link to={`/tin-tuc/${item.duong_dan}`}>{item.tieu_de}</Link></h2><p>{item.tom_tat || item.noi_dung.slice(0, 180)}</p><Link className="btn btn-outline-primary btn-sm" to={`/tin-tuc/${item.duong_dan}`}>Đọc bài viết</Link></article>)}</div>}</section>
}
