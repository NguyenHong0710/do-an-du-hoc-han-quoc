import { useEffect, useState } from 'react'
import api from '../../api/client.js'
import './contact.css'

function ContactLine({ text }) {
  const phone = text.replace(/[\s().-]/g, '')
  const isContactValue = /^0\d{9}$/.test(phone)
    || /^[A-Za-z0-9.!#$%&'*+/=?^_`{|}~-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$/.test(text)

  return <p>{isContactValue ? <span className="hp-contact-value">{text}</span> : text}</p>
}

export default function PublicContact() {
  const [state, setState] = useState({ status: 'loading', data: null })

  useEffect(() => {
    const controller = new AbortController()
    api.get('/public/noi-dung/LIEN_HE', { signal: controller.signal })
      .then(({ data }) => {
        if (controller.signal.aborted) return
        if (!data.success || !data.data || typeof data.data.noi_dung !== 'string') {
          setState({ status: 'error', data: null })
          return
        }
        setState({ status: 'ready', data: data.data })
      })
      .catch((error) => {
        if (!controller.signal.aborted) {
          setState({ status: error.response?.status === 404 ? 'empty' : 'error', data: null })
        }
      })
    return () => controller.abort()
  }, [])

  const blocks = state.data?.noi_dung.split(/\r?\n(?:[ \t]*\r?\n)+/)
    .map((block) => block.split(/\r?\n/).map((line) => line.trim()).filter(Boolean))
    .filter((lines) => lines.length) || []

  return <section className="hp-contact" aria-labelledby="hp-contact-title">
    <header className="hp-contact-intro">
      <p className="hp-contact-eyebrow">HP · LIÊN HỆ</p>
      <h1 id="hp-contact-title">{state.data?.tieu_de || 'Liên hệ HP'}</h1>
      {state.data?.tom_tat && <p className="hp-contact-lead">{state.data.tom_tat}</p>}
    </header>
    {state.status === 'loading' && <p role="status">Đang tải thông tin liên hệ…</p>}
    {state.status === 'empty' && <p>Thông tin liên hệ đang được cập nhật.</p>}
    {state.status === 'error' && <p role="alert">Chưa tải được thông tin liên hệ. Vui lòng thử lại sau.</p>}
    {state.status === 'ready' && <div className="hp-contact-grid">
      {blocks.map(([heading, ...lines], index) => <section className="hp-contact-card" key={index}>
        <h2>{heading}</h2>
        {lines.map((text, lineIndex) => <ContactLine key={lineIndex} text={text} />)}
      </section>)}
    </div>}
  </section>
}
