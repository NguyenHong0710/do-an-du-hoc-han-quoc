import { useAdminDocumentUI } from './DocumentPresentationContext.js'
import { cloneElement, useCallback, useEffect, useId, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import './document-detail.css'

// A native modal dialog provides an inert background and keyboard focus containment.
export default function DocumentDrawer({ title, onClose, onReload, sourceChanged, compact = false, children }) {
  const admin = useAdminDocumentUI()
  const dialog = useRef(null)
  const [footerTarget, setFooterTarget] = useState(null)
  const [dirty, setDirty] = useState(false)
  const [saving, setSaving] = useState(false)
  const [invalidated, setStale] = useState(false)
  const stale = invalidated || sourceChanged
  const titleId = useId()
  const setBusy = useCallback(value => setSaving(value), [])
  function guard(action) {
    if (saving) return
    if (dirty && !window.confirm('Có dữ liệu chưa lưu. Bạn có muốn bỏ thay đổi để tiếp tục?')) return
    setDirty(false)
    action(dirty)
  }
  function trapFocus(event) {
    if (event.key !== 'Tab') return
    const focusable = [...dialog.current.querySelectorAll('button, a[href], input, select, textarea, summary, iframe, [tabindex]')]
      .filter(element => element.tabIndex >= 0 && !element.matches(':disabled') && element.getClientRects().length > 0)
    const first = focusable[0], last = focusable.at(-1)
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus() }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus() }
  }
  useEffect(() => {
    const element = dialog.current
    const opener = document.activeElement
    const overflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    element.showModal()
    element.querySelector('[data-drawer-close]')?.focus()
    return () => {
      element.close()
      document.body.style.overflow = overflow
      if (opener?.isConnected) opener.focus({ preventScroll: true })
    }
  }, [])
  useEffect(() => {
    const unload = event => {
      if (dirty || saving) { event.preventDefault(); event.returnValue = '' }
    }
    window.addEventListener('beforeunload', unload)
    return () => window.removeEventListener('beforeunload', unload)
  }, [dirty, saving])
  const controls = { footerTarget, guard, setBusy, stale, blockWrites: () => setStale(true), markDirty: () => setDirty(true), clearDirty: () => setDirty(false), reload: () => guard(onReload) }
  return createPortal(<dialog ref={dialog} className={'document-drawer' + (admin ? ' hp-document-dialog' : '') + (compact ? ' document-drawer-compact' : '')} aria-labelledby={titleId}
    onKeyDown={trapFocus} onCancel={event => { event.preventDefault(); guard(onClose) }}>
    <header className="document-drawer-heading"><div><h2 id={titleId}>{title}</h2></div>
      <button type="button" data-drawer-close className="btn btn-outline-secondary" disabled={saving} onClick={() => guard(onClose)} aria-label="Đóng chi tiết">Đóng <span aria-hidden="true">×</span></button>
    </header>
    {stale && <div className="alert alert-warning" role="alert">Dữ liệu hoặc quyền truy cập có thể đã thay đổi. Bản nhập chưa lưu được giữ lại; hãy tải lại trước khi tiếp tục cập nhật. <button type="button" className="btn btn-link" onClick={controls.reload}>Tải lại dữ liệu</button></div>}
    <div className="document-drawer-body" onDropCapture={event => { if(event.target.closest('.scan-input') && !saving) setDirty(true) }} onClickCapture={event => { if(event.target.closest('.scan-file-actions button') && !saving) setDirty(true) }} onChangeCapture={event => { if (event.target.closest('form')) setDirty(true) }}>
      {cloneElement(children, { controls })}
    </div>
    <div className="document-drawer-footer" ref={setFooterTarget}/>
  </dialog>, document.body)
}
