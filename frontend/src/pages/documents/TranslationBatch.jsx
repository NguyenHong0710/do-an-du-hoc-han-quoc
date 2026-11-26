import { useAdminDocumentUI } from './DocumentPresentationContext.js'
import { useId, useRef, useState } from 'react'
import api from '../../api/client.js'
import { giayToApi } from './giayTo.js'
import { loiDangKy } from '../registrations/dangKyTruong.js'

import DocumentIcon from './DocumentIcon.jsx'

import { canTranslate, translationState, translationStates, translationStatus } from './translation.js'

function translationAppearance(workflow) {
  const review = workflow.can_ra_soat_xu_ly || (workflow.can_dich_thuat && workflow.dich_thuat === 'NEEDS_SUPPLEMENT') || (workflow.can_cong_chung && workflow.cong_chung === 'NEEDS_SUPPLEMENT')
  if (review) return { tone: 'review', label: 'Cần xử lý lại' }
  const label = translationStatus(workflow)
  return { tone: !label ? 'blocked' : translationState(workflow) === 'COMPLETED' ? 'complete' : translationState(workflow) === 'PROCESSING' ? 'processing' : 'waiting', label: label || 'Chưa đủ điều kiện' }
}

export default function TranslationBatch({ hoSoId, items, canManage, onSaved }) {
  const admin = useAdminDocumentUI()
  const [chosen, setChosen] = useState([]), [state, setState] = useState('PROCESSING'), [note, setNote] = useState('')
  const [busy, setBusy] = useState(false), [error, setError] = useState(''), [blocked, setBlocked] = useState(false)
  const pending = useRef(false)
  const stateId = useId()
  const rows = items.filter(doc => doc.yeu_cau_nop && (doc.workflow?.can_dich_thuat || doc.workflow?.can_cong_chung))
  const signatureFor = ids => JSON.stringify([...ids].sort((a,b) => a-b).map(id => { const doc = rows.find(row => row.id === id); return [id, doc?.phien_ban_cap_nhat, canTranslate(doc?.workflow || {})] }))
  const [draftSource, setDraftSource] = useState(null)
  const stale = draftSource !== null && draftSource !== signatureFor(chosen)
  function select(ids) { setDraftSource(ids.length ? signatureFor(ids) : null); setChosen(ids) }
  async function save(event) {
    event.preventDefault(); if (pending.current || !chosen.length || stale || blocked) return
    pending.current = true; setBusy(true); setError('')
    try {
      const { data } = await api.patch(`${giayToApi(hoSoId)}/dich-thuat-cong-chung`, { items: rows.filter(doc => chosen.includes(doc.id)).map(doc => ({ id: doc.id, phien_ban_cap_nhat: doc.phien_ban_cap_nhat })), trang_thai: state, ghi_chu_noi_bo: note.trim() || null })
      setChosen([]); setDraftSource(null); setNote(''); onSaved(data.message)
    } catch (failure) { setError(loiDangKy(failure)); setBlocked(failure.response?.status !== 422) }
    finally { pending.current = false; setBusy(false) }
  }
  const Container = admin ? 'details' : 'section'
  const eligible = rows.filter(doc => canTranslate(doc.workflow))
  if (!rows.length) return null
  return <Container className="b03-panel b03-translation" aria-label="Dịch thuật công chứng">
    {admin ? <summary className="hp-translation-summary"><strong>Dịch thuật công chứng</strong><span className="hp-translation-counts"><span className="is-eligible"><b>{eligible.length}</b> đủ điều kiện</span><span className="is-processing"><b>{rows.filter(doc => translationState(doc.workflow) === 'PROCESSING').length}</b> đang xử lý</span><span className="is-complete"><b>{rows.filter(doc => translationState(doc.workflow) === 'COMPLETED').length}</b> hoàn thành</span></span><span className="hp-doc-chevron" aria-hidden="true">⌄</span></summary> : <div className="b03-section-heading"><h3>Dịch thuật công chứng</h3><span className="b03-muted">HP thực hiện</span></div>}
    {admin && !canManage && <p className="hp-doc-locks">Chỉ xem theo quyền truy cập, trạng thái hồ sơ và điều kiện chuẩn bị giấy tờ hiện tại.</p>}
    <form onSubmit={save}><fieldset disabled={busy || stale || blocked || !canManage}>
      {canManage && <label className="b03-check-option"><input type="checkbox" ref={element => { if (element && admin) element.indeterminate = eligible.some(doc => chosen.includes(doc.id)) && !eligible.every(doc => chosen.includes(doc.id)) }} checked={rows.some(doc => canTranslate(doc.workflow)) && rows.filter(doc => canTranslate(doc.workflow)).every(doc => chosen.includes(doc.id))} onChange={event => select(event.target.checked ? rows.filter(doc => canTranslate(doc.workflow)).map(doc => doc.id) : [])} /> Chọn các giấy tờ đủ điều kiện</label>}
      {admin ? <div className="hp-translation-table-wrap"><table className="hp-translation-table"><thead><tr>{canManage && <th aria-label="Chọn giấy tờ"/>}<th>Giấy tờ</th><th>Trạng thái</th><th>Điều kiện xử lý</th></tr></thead><tbody>{rows.map(doc => <tr key={doc.id}>{canManage && <td><input type="checkbox" aria-label={'Chọn dịch thuật ' + doc.loai_giay_to.ten_loai} disabled={!canTranslate(doc.workflow)} checked={chosen.includes(doc.id)} onChange={event => select(event.target.checked ? [...chosen, doc.id] : chosen.filter(id => id !== doc.id))}/></td>}<td>{doc.loai_giay_to.ten_loai}</td><td><span className={'b03-badge hp-translation-status is-' + translationAppearance(doc.workflow).tone}>{translationAppearance(doc.workflow).label}</span></td><td><span className={'hp-translation-condition ' + (canTranslate(doc.workflow) ? 'is-eligible' : 'is-waiting')}>{canTranslate(doc.workflow) && <DocumentIcon name="check"/>}{canTranslate(doc.workflow) ? 'Đủ điều kiện' : !doc.workflow.scan_da_duyet ? 'Chờ duyệt scan' : 'Chờ bản giấy hợp lệ'}</span></td></tr>)}</tbody></table></div> : <ul className="b03-batch-list">{rows.map(doc => <li key={doc.id}><label>{canManage && <input type="checkbox" disabled={!canTranslate(doc.workflow)} checked={chosen.includes(doc.id)} onChange={event => select(event.target.checked ? [...chosen, doc.id] : chosen.filter(id => id !== doc.id))} />} {doc.loai_giay_to.ten_loai}</label><div className="b03-batch-status"><span className={'b03-badge b03-tone-' + (translationState(doc.workflow) === 'COMPLETED' ? 'done' : 'muted')}>{translationStatus(doc.workflow) || 'Chưa đủ điều kiện'}</span><small className={canTranslate(doc.workflow) ? 'b03-ready' : 'b03-muted'}>{canTranslate(doc.workflow) ? 'Đủ điều kiện' : !doc.workflow.scan_da_duyet ? 'Chờ duyệt scan' : 'Chờ bản giấy hợp lệ'}</small></div></li>)}</ul>}
      {canManage && <div className="b03-batch-controls"><div><label htmlFor={stateId}>Trạng thái dịch thuật công chứng</label><select id={stateId} className="form-select" value={state} onChange={event => setState(event.target.value)}>{['NOT_STARTED', 'PROCESSING', 'COMPLETED'].map(value => <option key={value} value={value}>{translationStates[value]}</option>)}</select></div>
        <label className="b03-batch-note">Ghi chú nội bộ (nếu có)<textarea rows={2} className="form-control" maxLength={4000} value={note} onChange={event => setNote(event.target.value)} /></label><button className="btn btn-primary" disabled={!chosen.length}>Cập nhật {chosen.length} giấy tờ</button></div>}
    </fieldset></form>
    {(stale || blocked) && <p role="alert">Dữ liệu đã thay đổi. <button className="btn btn-link" onClick={() => { setChosen([]); setDraftSource(null); setBlocked(false); onSaved('') }}>Tải lại</button></p>}
    {error && <p role="alert">{error}</p>}
  </Container>
}
