import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import api from '../../api/client.js'
import './content.css'

export default function PublicNewsDetail() {
  const { slug } = useParams(); const [state, setState] = useState({ status: 'loading', item: null })
  useEffect(() => { const c = new AbortController(); api.get(`/public/tin-tuc/${slug}`, { signal: c.signal }).then(({ data }) => setState({ status: 'ready', item: data.data })).catch((e) => { if (!c.signal.aborted) setState({ status: e.response?.status === 404 ? 'empty' : 'error', item: null }) }); return () => c.abort() }, [slug])
  if (state.status === 'loading') return <section className="container public-content-page"><p role="status">Đang tải bài viết…</p></section>
  if (state.status !== 'ready') return <section className="container public-content-page"><h1>Không tìm thấy bài viết</h1><p className="text-muted">Bài viết chưa được công khai hoặc không tồn tại.</p><Link className="btn btn-outline-primary" to="/tin-tuc">Về danh sách tin tức</Link></section>
  const paragraphs = state.item.noi_dung.split(/\r?\n(?:[ \t]*\r?\n)+/).filter((part) => part.trim())
  return <article className="container public-content-page"><Link className="public-content-back" to="/tin-tuc">← Danh sách tin tức</Link><p className="eyebrow">{state.item.danh_muc_tin?.ten_danh_muc || 'TIN TỨC'}</p><h1>{state.item.tieu_de}</h1>{state.item.tom_tat && <p className="public-content-lead">{state.item.tom_tat}</p>}<div className="public-content-body">{paragraphs.map((paragraph, index) => <p key={index}>{paragraph}</p>)}</div></article>
}
