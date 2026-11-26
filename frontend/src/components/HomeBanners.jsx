import { useEffect, useRef, useState } from 'react'
import api from '../api/client.js'
import bannerTwo from '../assets/banners/hp-banner-2.png'
import bannerThree from '../assets/banners/hp-banner-3.png'
import './home-banners.css'

const INTERVAL = 5000

// Replace only these existing uploads on the homepage. Keep API ordering,
// visibility, schedule and links; a future image replacement in Admin wins.
const homepageImages = new Map([
  ['banners/NafOZGyMvjyCcjJGZEgsk2KRr43aPP2N4nuppgIk.png', bannerTwo],
  ['banners/Q06E0Vzn0rTiYUvZGBLTacukhfUA0YoxdKiZIkOd.png', bannerThree],
])

function BannerCarousel({ banners }) {
  const [index, setIndex] = useState(0)
  const [hovered, setHovered] = useState(false)
  const [focused, setFocused] = useState(false)
  const [touching, setTouching] = useState(false)
  const [hidden, setHidden] = useState(document.hidden)
  const [paused, setPaused] = useState(false)
  const [reducedMotion, setReducedMotion] = useState(false)
  const gesture = useRef(null)
  const suppressClick = useRef(false)
  const count = banners.length
  const stopped = hovered || focused || touching || hidden || paused || reducedMotion

  useEffect(() => {
    const onVisibility = () => setHidden(document.hidden)
    const media = window.matchMedia('(prefers-reduced-motion: reduce)')
    const onMotion = () => setReducedMotion(media.matches)
    onMotion()
    document.addEventListener('visibilitychange', onVisibility)
    media.addEventListener('change', onMotion)
    return () => {
      document.removeEventListener('visibilitychange', onVisibility)
      media.removeEventListener('change', onMotion)
    }
  }, [])

  useEffect(() => {
    if (count < 2 || stopped) return
    const timer = window.setTimeout(() => setIndex(current => (current + 1) % count), INTERVAL)
    return () => window.clearTimeout(timer)
  }, [count, index, stopped])

  function move(step) {
    setIndex(current => (current + step + count) % count)
  }

  function touchStart(event) {
    suppressClick.current = false
    if (event.touches.length !== 1) {
      gesture.current = null
      return
    }
    const touch = event.touches[0]
    gesture.current = { x: touch.clientX, y: touch.clientY }
    setTouching(true)
  }

  function touchEnd(event) {
    const start = gesture.current
    gesture.current = null
    setTouching(false)
    if (!start || !event.changedTouches.length) return
    const touch = event.changedTouches[0]
    const dx = touch.clientX - start.x
    const dy = touch.clientY - start.y
    if (Math.abs(dx) >= 40 && Math.abs(dx) > Math.abs(dy) * 1.3) {
      suppressClick.current = true
      move(dx < 0 ? 1 : -1)
    }
  }

  return <section className="home-banners container" aria-label="Thông tin nổi bật từ HP" aria-roledescription="trình chiếu"
    onPointerEnter={event => { if (event.pointerType === 'mouse') setHovered(true) }} onPointerLeave={() => setHovered(false)}
    onFocusCapture={event => setFocused(event.target.matches(':focus-visible'))} onBlurCapture={event => { if (!event.currentTarget.contains(event.relatedTarget)) setFocused(false) }}
    onKeyDown={event => {
      if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
        event.preventDefault()
        move(event.key === 'ArrowLeft' ? -1 : 1)
      }
    }}>
    <div className="home-banner-viewport" onTouchStart={touchStart} onTouchEnd={touchEnd}
      onTouchCancel={() => { gesture.current = null; setTouching(false) }}
      onClickCapture={event => { if (suppressClick.current) { event.preventDefault(); event.stopPropagation(); suppressClick.current = false } }}>
      <div className="home-banner-track" style={{ transform: `translate3d(-${index * 100}%, 0, 0)` }}>
        {banners.map((banner, position) => {
          const image = <img src={banner.hinh_anh_url} alt={banner.tieu_de || `Banner HP ${position + 1}`} width="1640" height="624" draggable="false" fetchPriority={position === 0 ? 'high' : 'auto'} />
          return <figure className="home-banner" key={banner.id} role="group" aria-roledescription="trang chiếu"
            aria-label={`${position + 1} / ${count}`} aria-hidden={position !== index} inert={position !== index}>
            <div className="home-banner-media">{banner.lien_ket ? <a href={banner.lien_ket} tabIndex={position === index ? 0 : -1}>{image}</a> : image}</div>
            {banner.tieu_de && <figcaption className="visually-hidden">{banner.tieu_de}</figcaption>}
          </figure>
        })}
      </div>
    {count > 1 && <div className="home-banner-controls" aria-label="Điều hướng banner">
      <button className="home-banner-arrow home-banner-prev" type="button" aria-label="Banner trước" onClick={() => move(-1)}><span aria-hidden="true">←</span></button>
      <div className="home-banner-dots">{banners.map((banner, position) => <button key={banner.id} type="button" className="home-banner-dot"
        aria-label={`Đến banner ${position + 1}`} aria-current={position === index ? 'true' : undefined} onClick={() => setIndex(position)}><span /></button>)}</div>
      <button className="home-banner-arrow home-banner-next" type="button" aria-label="Banner tiếp theo" onClick={() => move(1)}><span aria-hidden="true">→</span></button>
      {!reducedMotion && <button className="home-banner-pause" type="button" aria-label={paused ? 'Bật tự chuyển banner' : 'Tạm dừng tự chuyển banner'} aria-pressed={paused} onClick={() => setPaused(current => !current)}><span aria-hidden="true">{paused ? '▶' : 'Ⅱ'}</span></button>}
    </div>}
    </div>
    <span className="visually-hidden" aria-live={stopped ? 'polite' : 'off'} aria-atomic="true">Banner {index + 1} / {count}</span>
  </section>
}

export default function HomeBanners() {
  const [banners, setBanners] = useState([])
  const [status, setStatus] = useState('loading')

  useEffect(() => {
    const controller = new AbortController()
    api.get('/public/banner', { signal: controller.signal }).then(({ data }) => {
      if (controller.signal.aborted) return
      setBanners(data.data.items.map(banner => ({ ...banner, hinh_anh_url: homepageImages.get(banner.hinh_anh) || banner.hinh_anh_url })))
      setStatus('ready')
    }).catch(error => {
      if (error.code !== 'ERR_CANCELED') setStatus('error')
    })
    return () => controller.abort()
  }, [])

  if (status !== 'ready') return <div className="home-banners container" role="status"><div className="home-banner-placeholder">{status === 'loading' ? 'Đang tải Banner…' : 'Chưa tải được Banner. Bạn vẫn có thể khám phá trang chủ bên dưới.'}</div></div>
  if (!banners.length) return null
  return <BannerCarousel key={banners.map(banner => banner.id).join('-')} banners={banners} />
}
