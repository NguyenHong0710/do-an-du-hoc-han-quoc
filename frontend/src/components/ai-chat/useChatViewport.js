import { useEffect, useState } from 'react'

// Account for mobile keyboards and the existing fixed school comparison bar.
// Only reads their geometry; never changes another module's DOM or styles.
export default function useChatViewport() {
  const [style, setStyle] = useState({})
  useEffect(() => {
    const viewport = window.visualViewport
    let bar, frame
    const update = () => {
      const height = viewport?.height ?? window.innerHeight
      const bottom = (viewport?.offsetTop ?? 0) + height
      const rect = bar?.getBoundingClientRect()
      const reserved = rect?.height && rect.top < bottom ? Math.max(0, bottom - rect.top) : 0
      const next = {
        '--hp-ai-viewport-height': height + 'px',
        '--hp-ai-keyboard-offset': Math.max(0, window.innerHeight - bottom) + 'px',
        '--hp-ai-reserved-space': reserved + 'px',
      }
      setStyle(previous => Object.keys(next).every(key => next[key] === previous[key]) ? previous : next)
    }
    const schedule = () => { cancelAnimationFrame(frame); frame = requestAnimationFrame(update) }
    const resize = new ResizeObserver(schedule)
    const watchBar = () => {
      const next = document.querySelector('.school-compare-bar')
      if (next === bar) return
      if (bar) resize.unobserve(bar)
      bar = next
      if (bar) resize.observe(bar)
      schedule()
    }
    const mutations = new MutationObserver(watchBar)
    mutations.observe(document.getElementById('main-content') || document.body, { childList: true, subtree: true })
    watchBar(); update()
    window.addEventListener('resize', schedule)
    viewport?.addEventListener('resize', schedule)
    viewport?.addEventListener('scroll', schedule)
    return () => {
      cancelAnimationFrame(frame); resize.disconnect(); mutations.disconnect()
      window.removeEventListener('resize', schedule)
      viewport?.removeEventListener('resize', schedule)
      viewport?.removeEventListener('scroll', schedule)
    }
  }, [])
  return style
}
