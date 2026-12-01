import { useEffect, useId, useLayoutEffect } from 'react'
import ChatIcon from './ChatIcon.jsx'

export const MAX_CHAT_LENGTH = 1000

function fitInput(field) {
  if (!field) return
  field.style.height = 'auto'
  field.style.height = Math.min(field.scrollHeight, 96) + 'px'
}

export default function ChatComposer({ value, onChange, onSubmit, inputRef, busy = false, placeholder = 'Bạn muốn tìm hiểu điều gì?' }) {
  const id = useId()
  useLayoutEffect(() => {
    fitInput(inputRef.current)
  }, [value, inputRef])
  useEffect(() => {
    const field = inputRef.current
    if (!field) return
    let width = -1, frame
    const observer = new ResizeObserver(() => {
      if (field.clientWidth === width) return
      width = field.clientWidth
      cancelAnimationFrame(frame)
      frame = requestAnimationFrame(() => fitInput(field))
    })
    observer.observe(field)
    return () => { cancelAnimationFrame(frame); observer.disconnect() }
  }, [inputRef])
  function submit(event) {
    event.preventDefault()
    if (value.trim() && value.length <= MAX_CHAT_LENGTH && !busy) onSubmit(value.trim())
  }
  return <form className="hp-ai-composer" onSubmit={submit}>
    <label className="hp-ai-sr-only" htmlFor={id}>Câu hỏi của bạn</label>
    <div className="hp-ai-compose-row">
      <textarea ref={inputRef} id={id} value={value} maxLength={MAX_CHAT_LENGTH} rows={1} disabled={busy} aria-describedby={id + '-help'} placeholder={placeholder} onChange={event => onChange(event.target.value)} onKeyDown={event => {
        if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing) { event.preventDefault(); submit(event) }
      }}/>
      <button type="submit" disabled={!value.trim() || value.length > MAX_CHAT_LENGTH || busy} aria-label="Gửi câu hỏi" title="Gửi câu hỏi"><ChatIcon name="send"/></button>
    </div>
    <div className="hp-ai-compose-hint" id={id + '-help'}><span>Enter để gửi · Shift + Enter xuống dòng</span><span>{value.length}/{MAX_CHAT_LENGTH}</span></div>
  </form>
}
