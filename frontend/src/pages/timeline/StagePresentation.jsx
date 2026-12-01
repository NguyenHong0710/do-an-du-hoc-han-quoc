import { useState } from 'react'
import { useAdminStageUI } from './StagePresentationContext.js'

// Shared dossier progress presentation, including its portaled history dialog.
const paths = {
  lock: 'M6 10V7a6 6 0 0 1 12 0v3 M4 10h16v12H4z M12 15v3',
  upload: 'M12 16V3 M7 8l5-5 5 5 M4 16v5h16v-5',
  clock: 'M12 8v5l3 2 M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0',
  check: 'M5 12l4 4L19 6',
  close: 'M6 6l12 12 M18 6 6 18',
  up: 'M12 20V4 M5 11l7-7 7 7',
  down: 'M12 4v16 M5 13l7 7 7-7',
  trash: 'M3 6h18 M9 6V3h6v3 M5 6l1 15h12l1-15 M10 10v7 M14 10v7',
  document: 'M5 3h10l4 4v14H5z M14 3v5h5 M8 12h8 M8 16h6',
  edit: 'm15 5 4 4 M4 20l5-1L20 8a2.8 2.8 0 0 0-4-4L5 15l-1 5Z',
  stamp: 'M8 3h8v5l-2 3v3h5v4H5v-4h5v-3L8 8z M5 21h14',
}
export function StageIcon({ name = 'document' }) {
  return <svg className="hp-stage-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={paths[name] || paths.document}/></svg>
}

export function StageFormFrame({ disabled, message, children }) {
  const admin = useAdminStageUI()
  const [preview, setPreview] = useState(false)
  if (!admin) return children
  return <div className={'hp-stage-form-frame' + (disabled ? ' is-unavailable' : '')}>
    {disabled && <p className="hp-stage-condition"><StageIcon name="lock"/><span>{message || 'Chưa đủ điều kiện thao tác. Hoàn thành các bước trước và kiểm tra trạng thái hồ sơ.'}</span></p>}
    <details className="hp-stage-preview" open={!disabled || preview} onToggle={event => { if (event.target === event.currentTarget && disabled) setPreview(event.currentTarget.open) }}>
      <summary hidden={!disabled}>Xem trước biểu mẫu</summary>
      {children}
    </details>
  </div>
}

export function StageNumber({ number, state }) {
  return <span className="timeline-number" aria-label={'Bước ' + number}>{state === 'COMPLETED' ? <StageIcon name="check"/> : number}</span>
}
