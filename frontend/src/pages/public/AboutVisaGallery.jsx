import { useCallback, useEffect, useId, useRef, useState } from 'react'
import './about-visa.css'

function VisaPhoto({ image }) {
  const [failed, setFailed] = useState(false)
  return <figure className="about-visa-photo">
    {failed ? <div className="about-visa-image-error" role="img" aria-label={image.mo_ta}>Ảnh chưa tải được</div> : <img src={image.url} alt={image.mo_ta || 'Học viên HP đậu visa'} loading="lazy" onError={() => setFailed(true)} />}
    {image.chu_thich && <figcaption>{image.chu_thich}</figcaption>}
  </figure>
}

export default function AboutVisaGallery({ block }) {
  const track = useRef(null)
  const headingId = useId(), trackId = useId()
  const photos = (block.cac_the || []).filter(card => card.anh?.url)
  const [position, setPosition] = useState({ first: 0, visible: 4 })
  const [hovered, setHovered] = useState(false)
  const [focused, setFocused] = useState(false)
  const [dragging, setDragging] = useState(false)
  const [reducedMotion, setReducedMotion] = useState(() => matchMedia('(prefers-reduced-motion: reduce)').matches)
  const pauseUntil = useRef(0)
  const pendingFrame = useRef(null)
  const count = photos.length
  const canMove = count > position.visible
  const paused = hovered || focused || dragging || reducedMotion
  function pauseInteraction() { pauseUntil.current = Date.now() + 8000 }
  useEffect(() => {
    const preference = matchMedia('(prefers-reduced-motion: reduce)')
    const update = () => setReducedMotion(preference.matches)
    preference.addEventListener('change', update)
    return () => preference.removeEventListener('change', update)
  }, [])
  useEffect(() => {
    const release = () => { setDragging(false) }
    window.addEventListener('pointerup', release)
    window.addEventListener('pointercancel', release)
    return () => {
      window.removeEventListener('pointerup', release)
      window.removeEventListener('pointercancel', release)
      cancelAnimationFrame(pendingFrame.current)
    }
  }, [])
  useEffect(() => {
    const element = track.current
    if (!element || !count) return
    let settleTimer
    const stepSize = () => element.firstElementChild.getBoundingClientRect().width + (parseFloat(getComputedStyle(element).columnGap) || 0)
    const measure = () => {
      const step = stepSize()
      const visible = Math.max(1, Math.round((element.clientWidth + (parseFloat(getComputedStyle(element).columnGap) || 0)) / step))
      setPosition({ first: Math.round(element.scrollLeft / step) % count, visible })
    }
    // Trailing copies keep the last-to-first transition moving left.
    // Reset to identical originals only once the animation has settled.
    const settle = () => {
      const step = stepSize()
      if (element.scrollLeft >= count * step - 2) element.scrollTo({ left: 0, behavior: 'instant' })
      measure()
    }
    const scroll = () => {
      measure()
      clearTimeout(settleTimer)
      settleTimer = setTimeout(settle, 160)
    }
    const observer = new ResizeObserver(() => { measure(); settle() })
    observer.observe(element)
    element.addEventListener('scroll', scroll, { passive: true })
    measure()
    return () => { clearTimeout(settleTimer); observer.disconnect(); element.removeEventListener('scroll', scroll) }
  }, [count])
  const move = useCallback(delta => {
    const element = track.current
    if (!element?.firstElementChild || count <= position.visible) return
    cancelAnimationFrame(pendingFrame.current)
    const step = element.firstElementChild.getBoundingClientRect().width + (parseFloat(getComputedStyle(element).columnGap) || 0)
    const current = Math.round(element.scrollLeft / step) % count
    const target = current + delta
    if (reducedMotion) {
      element.scrollTo({ left: ((target + count) % count) * step, behavior: 'instant' })
    } else if (target < 0) {
      element.scrollTo({ left: count * step, behavior: 'instant' })
      pendingFrame.current = requestAnimationFrame(() => element.scrollTo({ left: (count - 1) * step, behavior: 'smooth' }))
    } else {
      if (element.scrollLeft >= count * step - 2) element.scrollTo({ left: 0, behavior: 'instant' })
      element.scrollTo({ left: target * step, behavior: 'smooth' })
    }
  }, [count, position.visible, reducedMotion])
  useEffect(() => {
    if (!canMove || paused) return
    const timer = setInterval(() => {
      if (!document.hidden && Date.now() >= pauseUntil.current) move(1)
    }, 4000)
    return () => clearInterval(timer)
  }, [canMove, paused, move])
  function manualMove(delta) { pauseInteraction(); move(delta) }
  return <section className="about-b-visa" aria-labelledby={headingId} aria-roledescription="thư viện ảnh"
    onPointerEnter={event => { if (event.pointerType === 'mouse') setHovered(true) }} onPointerLeave={() => setHovered(false)}
    onPointerDown={() => { pauseInteraction(); setDragging(true) }} onWheel={pauseInteraction}
    onFocusCapture={() => setFocused(true)} onBlurCapture={event => { if (!event.currentTarget.contains(event.relatedTarget)) setFocused(false) }}
    onKeyDownCapture={pauseInteraction}>
    <div className="about-visa-heading"><span className="about-visa-eyebrow">HÀNH TRÌNH HP</span><h2 id={headingId}>{block.tieu_de}</h2><span className="about-visa-underline" aria-hidden="true" />{block.noi_dung && <p>{block.noi_dung}</p>}</div>
    {photos.length ? <>
      <div className="about-visa-track" id={trackId} ref={track} tabIndex={0} role="group" aria-label="Ảnh học viên đậu visa, dùng phím mũi tên hoặc vuốt để xem" onKeyDown={event => {
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') { event.preventDefault(); manualMove(event.key === 'ArrowRight' ? 1 : -1) }
      }}>
        {photos.map((card, index) => <div className="about-visa-slide" key={card.id} role="group" aria-label={`Ảnh ${index + 1} / ${photos.length}`}><VisaPhoto key={card.anh.url} image={card.anh} /></div>)}
        {canMove && photos.slice(0, position.visible).map(card => <div className="about-visa-clone" key={'loop-' + card.id} aria-hidden="true"><VisaPhoto key={card.anh.url} image={card.anh} /></div>)}
      </div>
      <div className="about-visa-controls">
        <button type="button" aria-label="Ảnh visa trước" aria-controls={trackId} disabled={!canMove} onClick={() => manualMove(-1)}>←</button>
        <span className="visually-hidden" role="status" aria-live={paused ? 'polite' : 'off'}>{position.first + 1}–{((position.first + Math.min(count, position.visible) - 1) % count) + 1} / {photos.length} ảnh</span>
        <button type="button" aria-label="Ảnh visa tiếp theo" aria-controls={trackId} disabled={!canMove} onClick={() => manualMove(1)}>→</button>
      </div>
    </> : <div className="about-visa-empty">
      <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3" /><circle cx="8" cy="8" r="2" /><path d="m3 18 6-6 4 4 3-4 5 6" /></svg>
      <strong>Những khoảnh khắc đáng tự hào đang được cập nhật</strong>
      <p>HP sẽ sớm chia sẻ hình ảnh chúc mừng các học viên đậu visa tại đây.</p>
    </div>}
  </section>
}
