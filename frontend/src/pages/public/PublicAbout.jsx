import { useEffect, useState } from 'react'
import api from '../../api/client.js'
import AboutContent from './AboutContent.jsx'

export default function PublicAbout() {
  const [state, setState] = useState({ status: 'loading', data: null })
  useEffect(() => {
    const controller = new AbortController()
    api.get('/public/noi-dung/GIOI_THIEU', { signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setState({ status: 'ready', data: data.data })
    }).catch(error => { if (!controller.signal.aborted) setState({ status: error.response?.status === 404 ? 'empty' : 'error', data: null }) })
    return () => controller.abort()
  }, [])
  if (state.status === 'ready') return <AboutContent data={state.data} />
  return <section className="container public-content-page">{state.status === 'loading' ? <p role="status">Đang tải nội dung…</p> : <><h1>Giới thiệu HP</h1><p role={state.status === 'error' ? 'alert' : undefined}>{state.status === 'empty' ? 'Nội dung đang được cập nhật.' : 'Chưa tải được nội dung. Vui lòng thử lại sau.'}</p></>}</section>
}
