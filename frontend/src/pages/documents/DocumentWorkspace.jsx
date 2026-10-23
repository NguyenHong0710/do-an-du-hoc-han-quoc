import { useId, useRef, useState } from 'react'
import DocumentDetail from './DocumentDetail.jsx'
import DocumentWorkflowForm from './DocumentWorkflowForm.jsx'
import { giayToApi } from './giayTo.js'
import { translationStatus } from './translation.js'

export default function DocumentWorkspace({ hoSoId, selected, role, editable, canManage, onSaved, controls }) {
  const [tab, setTab] = useState(selected.tab || 'file')
  const [visited, setVisited] = useState([selected.tab || 'file'])
  const [draftRevision, setDraftRevision] = useState(0)
  const id = useId()
  const tabsRef = useRef(null)
  const workflow = selected.doc.workflow
  const student = role === 'STUDENT'
  const tabs = [['file', 'File'], ['paper', student ? 'Bản giấy & tiến độ' : 'Bản giấy & xử lý'], ['history', 'Lịch sử']]
  function navigate(next, focus = false) {
    if (next === tab) return
    controls.guard(discarded => {
      if (discarded) setDraftRevision(value => value + 1)
      setVisited(old => old.includes(next) ? old : [...old, next])
      setTab(next)
      if (focus) tabsRef.current?.querySelector(`[data-tab="${next}"]`)?.focus()
    })
  }
  function keys(event) {
    const index = tabs.findIndex(([key]) => key === tab)
    const next = event.key === 'ArrowRight' ? (index + 1) % tabs.length : event.key === 'ArrowLeft' ? (index + tabs.length - 1) % tabs.length : event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : null
    if (next !== null) { event.preventDefault(); navigate(tabs[next][0], true) }
  }
  return <>
    <div ref={tabsRef} className="b03-drawer-tabs" role="tablist" aria-label="Chi tiết giấy tờ" onKeyDown={keys}>{tabs.map(([key, label]) => <button type="button" key={key} data-tab={key} id={`${id}-${key}`} role="tab" aria-selected={tab === key} aria-controls={`${id}-panel`} tabIndex={tab === key ? 0 : -1} onClick={() => navigate(key)}>{label}</button>)}</div>
    <div role="tabpanel" id={`${id}-panel`} aria-labelledby={`${id}-${tab}`} tabIndex={0}>
      <div hidden={tab !== 'paper'}>{visited.includes('paper') && <>
        {workflow ? <><p><strong>Bản giấy:</strong> {workflow.so_ban_da_nhan ?? 0}/{workflow.so_ban_can_nop ?? '?'} bản · {workflow.ban_giay_hop_le ? 'Đã xác nhận hợp lệ' : 'Chưa xác nhận hợp lệ'}</p><p className="b03-guidance">{workflow.huong_dan_nop}</p>
          {workflow.can_ra_soat_ban_cu && <details><summary>Đối chiếu số bản cũ đã nhận</summary><p>Giữ nguyên dữ liệu cũ; xác minh tổng số bản thực tế trước khi lưu tiếp nhận, không tự yêu cầu nộp lại.</p>{workflow.ban_cu.map((row,i) => <p key={i}>{row.loai_ban}: {row.so_da_nhan ?? 'Chưa xác nhận'}/{row.so_can_nop ?? '?'} bản</p>)}</details>}
          {workflow.can_ra_soat_xu_ly && <p className="alert alert-warning">Giấy tờ đã thay đổi sau xử lý. HP kiểm tra lại bản dịch/công chứng; lịch sử cũ được giữ nguyên.</p>}
          <dl className="b03-processes">{(workflow.can_dich_thuat || workflow.can_cong_chung) && <div><dt>Dịch thuật công chứng</dt><dd>{translationStatus(workflow) || 'Chưa đủ điều kiện'}</dd></div>}</dl>
          {canManage && !student && (workflow.da_yeu_cau_ban_giay || (workflow.du_ban && workflow.ban_giay_hop_le)) && <DocumentWorkflowForm key={draftRevision} hoSoId={hoSoId} doc={workflow} documentType={selected.doc.loai_giay_to} exempt={selected.doc.trang_thai === 'NOT_REQUIRED'} initialMode={selected.tab === 'paper' ? selected.action : ''} onSaved={onSaved} controls={controls} />}
        </> : <p>Quy trình bản giấy mới chưa sẵn sàng. Xem thông tin bản giấy hiện có ở mục File.</p>}
      </>}</div>
      <div hidden={tab === 'paper'}>{visited.some(value => value !== 'paper') && <DocumentDetail key={draftRevision} base={`${giayToApi(hoSoId)}/${selected.doc.id}`} role={role} editable={editable} workflowReady={!!workflow} tab={tab === 'paper' ? 'file' : tab} loadHistory={visited.includes('history')} initialAction={selected.tab === 'file' ? selected.action : ''} onSaved={onSaved} controls={controls} />}</div>
    </div>
  </>
}
