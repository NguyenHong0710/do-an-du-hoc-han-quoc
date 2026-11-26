import { useAdminDocumentUI } from './DocumentPresentationContext.js'
import { useEffect, useRef, useState } from 'react'
import api from '../../api/client.js'
import { giayToApi } from './giayTo.js'
import { loiDangKy } from '../registrations/dangKyTruong.js'

export default function DocumentChecklist({ hoSoId, items, enabled, signature, onSaved, children }) {
  const admin = useAdminDocumentUI()
  const [draft, setDraft] = useState(null), [busy, setBusy] = useState(false), [error, setError] = useState(''), [blocked, setBlocked] = useState(false)
  const pending = useRef(false), all = useRef(null)
  const stale = draft && draft.signature !== signature
  const selected = draft?.rows.filter(row => row.yeu_cau_nop).length ?? 0
  useEffect(() => { if (all.current) all.current.indeterminate = selected > 0 && selected < draft.rows.length }, [selected, draft])
  useEffect(() => {
    const unload = event => { if (draft) { event.preventDefault(); event.returnValue = '' } }
    window.addEventListener('beforeunload', unload); return () => window.removeEventListener('beforeunload', unload)
  }, [draft])
  const patch = (id, changes) => setDraft(old => ({ ...old, rows: old.rows.map(row => row.id === id ? { ...row, ...changes } : row) }))
  async function save() {
    if (pending.current || stale || blocked || !enabled) return
    pending.current = true; setBusy(true); setError('')
    try {
      await api.patch(`${giayToApi(hoSoId)}/checklist`, { items: draft.rows })
      setDraft(null); onSaved('Đã lưu danh sách. HP chỉ gửi một thông báo tổng hợp nếu có thay đổi.')
    } catch (failure) { setError(loiDangKy(failure)); setBlocked(failure.response?.status !== 422) }
    finally { pending.current = false; setBusy(false) }
  }
  return <>
    <div className={admin ? "b03-section-heading hp-doc-list-heading" : undefined}>{admin && <h3>Danh sách giấy tờ</h3>}{enabled && !draft && <button type="button" className="btn btn-outline-primary btn-sm" onClick={() => { setError(''); setBlocked(false); setDraft({ signature, rows: items.map(doc => ({ id: doc.id, phien_ban_cap_nhat: doc.phien_ban_cap_nhat, yeu_cau_nop: doc.yeu_cau_nop === true })) }) }}>Chọn giấy tờ cần nộp</button>}</div>
    {draft && <div className="b03-checklist-tools">
      <label className="b03-check-option"><input ref={all} type="checkbox" checked={draft.rows.length > 0 && selected === draft.rows.length} disabled={busy || stale || blocked || !enabled} onChange={e => setDraft(old => ({ ...old, rows: old.rows.map(row => ({ ...row, yeu_cau_nop: e.target.checked })) }))} /> Chọn tất cả / Bỏ chọn tất cả</label>
      <p>{selected}/{draft.rows.length} giấy tờ được chọn. Chỉ lưu khi nhấn “Lưu danh sách”; bỏ chọn vẫn giữ file, số bản đã nhận và lịch sử.</p>
      <button type="button" className="btn btn-primary btn-sm" disabled={busy || stale || blocked || !enabled} onClick={save}>{busy ? 'Đang lưu…' : 'Lưu danh sách'}</button>{' '}
      <button type="button" className="btn btn-outline-secondary btn-sm" disabled={busy} onClick={() => { if (window.confirm('Bỏ thay đổi danh sách chưa lưu?')) { setDraft(null); setError(''); setBlocked(false) } }}>Hủy thay đổi</button>
      {(stale || blocked) && <p role="alert">Dữ liệu đã thay đổi hoặc chưa xác nhận được kết quả lưu. Bản nháp được giữ; hãy hủy và tải lại trước khi lưu tiếp.</p>}
    </div>}
    {error && <p className="alert alert-danger" role="alert">{error}</p>}
    {children({ editing: !!draft, disabled: busy || stale || blocked || !enabled, row: id => draft?.rows.find(row => row.id === id), patch })}
  </>
}

