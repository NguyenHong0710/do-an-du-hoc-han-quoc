import { AdminDocumentContext, useAdminDocumentUI } from './DocumentPresentationContext.js'
import DocumentIcon from './DocumentIcon.jsx'
import './admin-documents.css'
import { useEffect, useRef, useState } from 'react'
import { useLocation } from 'react-router-dom'
import api from '../../api/client.js'
import { loadDossierTimeline, invalidateTimeline } from '../../api/dossierTimeline.js'
import { useAuth } from '../../components/AuthContext.js'
import { watchHoSoSources } from '../../api/hoSoEvents.js'
import { trangThaiHoSo } from '../admin/hoSo.js'
import { loiDangKy } from '../registrations/dangKyTruong.js'
import { giayToApi } from './giayTo.js'
import { stageNames } from './buoc03View.js'

import Buoc03Panel, { CompletionStages } from './Buoc03Panel.jsx'
import GiayToBoSungPanel from './GiayToBoSungPanel.jsx'
import DocumentList from './DocumentList.jsx'
import DocumentDrawer from './DocumentDrawer.jsx'
import DocumentWorkspace from './DocumentWorkspace.jsx'
import TranslationBatch from './TranslationBatch.jsx'
import CapNhatTienDoForm from '../timeline/CapNhatTienDoForm.jsx'
import '../registrations/dang-ky-truong.css'
import './giay-to.css'
import './buoc-03.css'

// Fetch every existing API page so filters/counts never silently omit documents.
async function loadDocuments(hoSoId, signal) {
  const { data } = await api.get(giayToApi(hoSoId), { params: { page: 1, per_page: 100 }, signal })
  const result = data.data
  const items = [...result.items]
  const remaining = await Promise.all(Array.from({ length: Math.max(0, result.pagination.last_page - 1) }, (_, index) =>
    api.get(giayToApi(hoSoId), { params: { page: index + 2, per_page: 100 }, signal })))
  for (const next of remaining) items.push(...next.data.data.items)
  return { ...result, items }
}


async function loadWorkspace(hoSoId, signal) {
  const [documents, response, timeline] = await Promise.all([loadDocuments(hoSoId, signal), api.get(`${giayToApi(hoSoId)}/quy-trinh-buoc-03`, { signal }), loadDossierTimeline(hoSoId, signal)])
  const workflow = { ...response.data.data, stages: timeline.data.data.items.find(node => node.ma_giai_doan === 'CHUAN_BI_XU_LY_GIAY_TO')?.buoc_con ?? [] }
  const workflowById = new Map((workflow.items ?? []).map(doc => [doc.id, doc]))
  if (workflow.san_sang && (workflow.items.length !== documents.items.length || documents.items.some(doc => !workflowById.has(doc.id) || workflowById.get(doc.id).phien_ban_cap_nhat !== doc.phien_ban_cap_nhat))) throw new Error('Danh sách giấy tờ vừa thay đổi. Hãy tải lại để đồng bộ dữ liệu.')
  return { ...documents, workflow, items: documents.items.map(doc => ({ ...doc, workflow: workflow.san_sang ? workflowById.get(doc.id) : null })) }
}

export default function GiayToHoSoPanel({ adminPresentation = true, ...props }) {
  return <AdminDocumentContext.Provider value={adminPresentation}><DocumentPanel {...props}/></AdminDocumentContext.Provider>
}
function DocumentPanel({ hoSoId, embedded = false }) {
  const admin = useAdminDocumentUI()
  const { user } = useAuth()
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [loading, setLoading] = useState(true)
  const [revision, setRevision] = useState(0)
  const [selected, setSelected] = useState(null)
  const student = user.role === 'STUDENT'
  const location = useLocation()
  const openedLink = useRef('')
  useEffect(() => watchHoSoSources(hoSoId, () => { setLoading(true); setRevision(value => value + 1) }), [hoSoId])
  useEffect(() => {
    const controller = new AbortController()
    loadWorkspace(hoSoId, controller.signal).then(fresh => {
        if (controller.signal.aborted) return
        setResult(fresh); setError('')
      }).catch(failure => { if (!controller.signal.aborted) setError(failure.response ? loiDangKy(failure) : failure.message || 'Không tải được giấy tờ.') })
      .finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [hoSoId, revision])
  function reload(message = '') { invalidateTimeline(hoSoId); setLoading(true); setNotice(message); setRevision(value => value + 1) }
  async function uploaded(message) {
    invalidateTimeline(hoSoId)
    const fresh = await loadWorkspace(hoSoId)
    setResult(fresh); setError(''); setLoading(false); setNotice(message)
    setSelected(old => {
      const doc = fresh.items.find(item => item.id === old?.doc?.id)
      return doc ? { ...old, doc, sourceSignature: documentSignature(fresh, doc.id) } : old
    })
  }
  function saved(message) { setSelected(null); setNotice(message || ''); if (!message) reload() }
  const editable = result?.ho_so.trang_thai === 'DANG_XU_LY' && result?.workflow.san_sang === true && result?.workflow.checklist_san_sang === true
  const canManage = !student && ['ADMIN', 'STAFF'].includes(user.role) && editable && result?.workflow.can_cap_nhat === true
  const sourceSignature = result ? JSON.stringify([result.ho_so.trang_thai, result.workflow.can_cap_nhat, result.workflow.bo_tem, result.items.map(doc => [doc.id, doc.phien_ban_cap_nhat, doc.yeu_cau_nop]), result.workflow.stages.map(node => [node.id, node.phien_ban, node.can_cap_nhat])]) : ''
  // Keep the open form mounted when permissions change; sourceChanged disables writes.
  function openDocument(doc, tab = 'file', action = '') { setSelected({ type: tab === 'paper-request' ? 'paper-request' : 'document', doc, tab, action, sourceSignature: documentSignature(result, doc.id), editable, canManage }) }
  useEffect(() => {
    const id = Number(new URLSearchParams(location.search).get('giayTo'))
    const type = Number(new URLSearchParams(location.search).get('loaiGiayTo'))
    const key = hoSoId + ':' + location.key + ':' + id + ':' + type
    if ((!id && !type) || !result || loading || error || openedLink.current === key) return
    const doc = result.items.find(item => id ? item.id === id : item.loai_giay_to.id === type)
    openedLink.current = key
    // oxlint-disable-next-line react/set-state-in-effect -- Synchronize an external URL navigation with the drawer.
    if (doc) setSelected({ type: 'document', doc, tab: 'file', sourceSignature: documentSignature(result, doc.id), editable, canManage })
  }, [hoSoId, location.search, location.key, result, loading, error, sourceSignature, editable, canManage])
  function openStage(code) {
    const node = result.workflow.stages.find(item => item.ma_giai_doan === code)
    if (canManage && node?.can_cap_nhat) setSelected({ type: 'stage', node, sourceSignature })
  }
  return <section className={"dk-panel b03-workspace" + (admin ? " hp-admin-documents" : "")} id="giay-to-ho-so" aria-busy={loading}>
    <div className="dk-actions dk-heading"><h2 className="mb-0">{!embedded ? 'Danh sách giấy tờ' : 'Giấy tờ hồ sơ'}</h2><button type="button" className="btn btn-outline-primary btn-sm" disabled={loading} onClick={() => reload()}>{admin && <DocumentIcon name="refresh"/>}Tải lại giấy tờ</button></div>
    {notice && <div className="alert alert-success" role="status">{notice}</div>}
    {error && <div className="alert alert-danger" role="alert">{error} <button type="button" className="btn btn-link" disabled={loading} onClick={() => reload()}>Thử lại</button></div>}
    {!result ? (!error && <p role="status">Đang tải giấy tờ…</p>) : <>
      {!embedded && <p>{result.ho_so.ma_ho_so} · {result.ho_so.ho_ten} · {trangThaiHoSo[result.ho_so.trang_thai]}</p>}
      {!editable && <div className="alert alert-info">Hồ sơ hiện chỉ được xem và tải file đã có.</div>}

    </>}
      <fieldset className="b03-content" hidden={!result} disabled={loading || !!error}>
        {result && <>
        {result.workflow.san_sang ? <Buoc03Panel hoSoId={hoSoId} items={result.items} workflow={result.workflow} student={student} onStage={openStage} onSaved={saved} /> : <>
          <p className="alert alert-info">Chưa xác định yêu cầu Bước 03 mới. Giấy tờ và file hiện có vẫn được giữ nguyên.</p>
        </>}
        {!student && !result.workflow.checklist_san_sang && <p className="small text-muted">Chức năng lưu danh sách đang được cập nhật. Dữ liệu đã có được giữ nguyên.</p>}
        <DocumentList sourceBlocked={loading || !!error} hoSoId={hoSoId} checklistReady={result.workflow.checklist_san_sang} signature={sourceSignature} onSaved={saved} items={result.items} student={student} editable={editable} canManage={canManage} onOpen={openDocument} />
        {result.workflow.san_sang && <TranslationBatch hoSoId={hoSoId} items={result.items} canManage={canManage} onSaved={saved}/> }
        {result.workflow.san_sang && <CompletionStages workflow={result.workflow} student={student} onStage={openStage} />}
        </>}
        <GiayToBoSungPanel hoSoId={hoSoId}/>
      </fieldset>
    {selected && <DocumentDrawer compact={selected.type === 'paper-request'} hoSoId={hoSoId} sourceChanged={!!error || selected.sourceSignature !== (selected.doc ? documentSignature(result, selected.doc.id) : sourceSignature)} title={selected.doc ? (selected.type === 'paper-request' ? 'Yêu cầu bản giấy · ' : '') + selected.doc.loai_giay_to.ten_loai : stageNames[selected.node.ma_giai_doan]} onClose={() => setSelected(null)} onReload={() => { setSelected(null); reload() }}>
      {selected.type === 'document' ? <DocumentWorkspace hoSoId={hoSoId} selected={selected} role={user.role} editable={selected.editable && (!result.workflow.checklist_san_sang || selected.doc.yeu_cau_nop === true)} canManage={selected.canManage && (!result.workflow.checklist_san_sang || selected.doc.yeu_cau_nop === true)} onSaved={saved} onUploaded={uploaded} /> : <StageDrawerContent hoSoId={hoSoId} node={selected.node} canManage={canManage} onSaved={saved} onClose={() => setSelected(null)} />}
    </DocumentDrawer>}
  </section>
}

function StageDrawerContent({ hoSoId, node, canManage, onSaved, onClose, controls }) {
  const admin = useAdminDocumentUI()
  return <fieldset className="b03-content" disabled={controls.stale || !canManage}>
    <CapNhatTienDoForm compactStamp={admin && ['XIN_TEM_VANG', 'XIN_TEM_TIM'].includes(node.ma_giai_doan)} hoSoId={hoSoId} node={node} onSaved={onSaved} onReload={controls.reload} onClose={() => controls.guard(onClose)} onBusyChange={controls.setBusy} onRequireReload={controls.blockWrites} />
  </fieldset>
}

function documentSignature(result, docId) {
    const doc = result?.items.find(item => item.id === docId)
    return JSON.stringify([result?.ho_so.trang_thai, result?.workflow.can_cap_nhat, result?.workflow.san_sang, result?.workflow.checklist_san_sang, doc?.phien_ban_cap_nhat, doc?.yeu_cau_nop, doc?.workflow])
  }
