import { useEffect, useState } from 'react'
import api from '../../api/client.js'
import './content.css'

const titles = { GIOI_THIEU: 'Giới thiệu HP', LIEN_HE: 'Liên hệ HP' }

export default function PublicPageContent({ code }) {
  const [state, setState] = useState({ status: 'loading', data: null })
  useEffect(() => { const c = new AbortController(); api.get(`/public/noi-dung/${code}`, { signal: c.signal }).then(({ data }) => setState({ status: 'ready', data: data.data })).catch((e) => { if (!c.signal.aborted) setState({ status: e.response?.status === 404 ? 'empty' : 'error', data: null }) }); return () => c.abort() }, [code])
  if (state.status === 'loading') return <section className="container public-content-page"><p role="status">Đang tải nội dung…</p></section>
  if (state.status === 'empty') return <section className="container public-content-page"><h1>{titles[code]}</h1><p className="text-muted">Nội dung đang được cập nhật.</p></section>
  if (state.status === 'error') return <section className="container public-content-page"><h1>{titles[code]}</h1><p role="alert">Chưa tải được nội dung. Vui lòng thử lại sau.</p></section>
  const paragraphs = state.data.noi_dung.split(/\r?\n(?:[ \t]*\r?\n)+/).filter((part) => part.trim())
  return <article className="container public-content-page"><p className="eyebrow">HP · THÔNG TIN CÔNG KHAI</p><h1>{state.data.tieu_de}</h1>{state.data.tom_tat && <p className="public-content-lead">{state.data.tom_tat}</p>}<div className="public-content-body">{paragraphs.map((paragraph, index) => <p key={index}>{paragraph}</p>)}</div></article>
}
