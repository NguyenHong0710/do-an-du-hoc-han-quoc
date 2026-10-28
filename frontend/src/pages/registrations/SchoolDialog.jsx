import { useEffect, useId, useRef } from 'react'
import { createPortal } from 'react-dom'
import './school-dialog.css'

export default function SchoolDialog({ title, onClose, children, busy = false }) {
  const dialog = useRef(null), dirty = useRef(false), titleId = useId()
  useEffect(() => {
    const element = dialog.current, opener = document.activeElement, overflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    element.showModal()
    return () => { element.close(); document.body.style.overflow = overflow; if (opener?.isConnected) opener.focus({ preventScroll: true }) }
  }, [])
  function close() {
    if(busy)return
    if (dirty.current && !window.confirm('Đóng chi tiết và bỏ nội dung chưa lưu?')) return
    onClose()
  }
  return createPortal(<dialog ref={dialog} className="school-dialog" aria-labelledby={titleId} onCancel={event => { event.preventDefault(); close() }}>
    <header><h2 id={titleId}>{title}</h2><button type="button" className="btn btn-outline-secondary btn-sm" disabled={busy} onClick={close} aria-label="Đóng chi tiết">Đóng ×</button></header>
    <div className="school-dialog-body" onChangeCapture={event => { if (event.target.closest('form')) dirty.current = true }}>{children}</div>
  </dialog>, document.body)
}
