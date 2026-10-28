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

import TranslationBatch from './TranslationBatch.jsx'
import Buoc03Panel from './Buoc03Panel.jsx'
import GiayToBoSungPanel from './GiayToBoSungPanel.jsx'
import DocumentList from './DocumentList.jsx'
import DocumentDrawer from './DocumentDrawer.jsx'
import DocumentWorkspace from './DocumentWorkspace.jsx'
import PaperRequestForm from './PaperRequestForm.jsx'
import CapNhatTienDoForm from '../timeline/CapNhatTienDoForm.jsx'
import '../registrations/dang-ky-truong.css'
import './giay-to.css'
import './buoc-03.css'

// Fetch every existing API page so filters/counts never silently omit documents.
async function loadDocuments(hoSoId, signal) {
  const { data } = await api.get(giayToApi(hoSoId), { params: { page: 1, per_page: 100 }, signal })
  const result = data.data
  const items = [...result.items]
  for (let page = 2; page <= result.pagination.last_page; page++) {
    const next = await api.get(giayToApi(hoSoId), { params: { page, per_page: 100 }, signal })
    items.push(...next.data.data.items)
  }
  return { ...result, items }
}

export default function GiayToHoSoPanel({ hoSoId, embedded = false }) {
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
    Promise.all([loadDocuments(hoSoId, controller.signal), api.get(`${giayToApi(hoSoId)}/quy-trinh-buoc-03`, { signal: controller.signal }), loadDossierTimeline(hoSoId, controller.signal)])
      .then(([documents, response, timeline]) => {
        if (controller.signal.aborted) return
        const workflow = { ...response.data.data, stages: timeline.data.data.items.find(node => node.ma_giai_doan === 'CHUAN_BI_XU_LY_GIAY_TO')?.buoc_con ?? [] }
        const workflowById = new Map((workflow.items ?? []).map(doc => [doc.id, doc]))
        if (workflow.san_sang && (workflow.items.length !== documents.items.length || documents.items.some(doc => !workflowById.has(doc.id) || workflowById.get(doc.id).phien_ban_cap_nhat !== doc.phien_ban_cap_nhat))) throw new Error('Danh sách giấy tờ vừa thay đổi. Hãy tải lại để đồng bộ dữ liệu.')
        setResult({ ...documents, workflow, items: documents.items.map(doc => ({ ...doc, workflow: workflow.san_sang ? workflowById.get(doc.id) : null })) })
        setError('')
      }).catch(failure => { if (!controller.signal.aborted) setError(failure.response ? loiDangKy(failure) : failure.message || 'Không tải được giấy tờ.') })
      .finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [hoSoId, revision])
  function reload(message = '') { invalidateTimeline(hoSoId); setLoading(true); setNotice(message); setRevision(value => value + 1) }
  function saved(message) { setSelected(null); setNotice(message || ''); if (!message) reload() }
  const editable = result?.ho_so.trang_thai === 'DANG_XU_LY' && result?.workflow.san_sang === true && result?.workflow.checklist_san_sang === true
  const canManage = !student && ['ADMIN', 'STAFF'].includes(user.role) && editable && result?.workflow.can_cap_nhat === true
  const sourceSignature = result ? JSON.stringify([result.ho_so.trang_thai, result.workflow.can_cap_nhat, result.items.map(doc => [doc.id, doc.phien_ban_cap_nhat, doc.yeu_cau_nop]), result.workflow.stages.map(node => [node.id, node.phien_ban, node.can_cap_nhat])]) : ''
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
  return <section className="dk-panel b03-workspace" id="giay-to-ho-so" aria-busy={loading}>
    <div className="dk-actions dk-heading"><h2 className="mb-0">{student && !embedded ? 'Danh sách giấy tờ' : 'Giấy tờ hồ sơ'}</h2><button type="button" className="btn btn-outline-primary btn-sm" disabled={loading} onClick={() => reload()}>Tải lại giấy tờ</button></div>
    {notice && <div className="alert alert-success" role="status">{notice}</div>}
    {error && <div className="alert alert-danger" role="alert">{error} <button type="button" className="btn btn-link" disabled={loading} onClick={() => reload()}>Thử lại</button></div>}
    {!result ? (!error && <p role="status">Đang tải giấy tờ…</p>) : <>
      {!embedded && <p>{result.ho_so.ma_ho_so} · {result.ho_so.ho_ten} · {trangThaiHoSo[result.ho_so.trang_thai]}</p>}
      {!editable && <div className="alert alert-info">Hồ sơ hiện chỉ được xem và tải file đã có.</div>}

      <fieldset className="b03-content" disabled={!!error}>
        <GiayToBoSungPanel hoSoId={hoSoId}/>
        {result.workflow.san_sang ? <Buoc03Panel hoSoId={hoSoId} items={result.items} workflow={result.workflow} student={student} onStage={openStage} onSaved={saved} /> : <>
          <p className="alert alert-info">Chưa xác định yêu cầu Bước 03 mới. Giấy tờ và file hiện có vẫn được giữ nguyên.</p>
        </>}
        {!student && !result.workflow.checklist_san_sang && <p className="small text-muted">Chức năng lưu danh sách đang được cập nhật. Dữ liệu đã có được giữ nguyên.</p>}
        <DocumentList hoSoId={hoSoId} checklistReady={result.workflow.checklist_san_sang} signature={sourceSignature} onSaved={saved} items={result.items} student={student} editable={editable} canManage={canManage} onOpen={openDocument} />
        {result.workflow.san_sang && <TranslationBatch hoSoId={hoSoId} items={result.items} canManage={canManage} onSaved={saved} />}
      </fieldset>
    </>}
    {selected && <DocumentDrawer compact={selected.type === 'paper-request'} hoSoId={hoSoId} sourceChanged={!!error || selected.sourceSignature !== (selected.doc ? documentSignature(result, selected.doc.id) : sourceSignature)} title={selected.doc ? (selected.type === 'paper-request' ? 'Yêu cầu bản giấy · ' : '') + selected.doc.loai_giay_to.ten_loai : stageNames[selected.node.ma_giai_doan]} onClose={() => setSelected(null)} onReload={() => { setSelected(null); reload() }}>
      {selected.type === 'paper-request' ? <PaperRequestForm hoSoId={hoSoId} doc={selected.doc} onSaved={saved} /> : selected.type === 'document' ? <DocumentWorkspace hoSoId={hoSoId} selected={selected} role={user.role} editable={selected.editable && (!result.workflow.checklist_san_sang || selected.doc.yeu_cau_nop === true)} canManage={selected.canManage && (!result.workflow.checklist_san_sang || selected.doc.yeu_cau_nop === true)} onSaved={saved} /> : <StageDrawerContent hoSoId={hoSoId} node={selected.node} canManage={canManage} onSaved={saved} onClose={() => setSelected(null)} />}
    </DocumentDrawer>}
  </section>
}

function StageDrawerContent({ hoSoId, node, canManage, onSaved, onClose, controls }) {
  return <fieldset className="b03-content" disabled={controls.stale || !canManage}>
    <CapNhatTienDoForm hoSoId={hoSoId} node={node} onSaved={onSaved} onReload={controls.reload} onClose={() => controls.guard(onClose)} onBusyChange={controls.setBusy} onRequireReload={controls.blockWrites} />
  </fieldset>
}

function documentSignature(result, docId) {
    const doc = result?.items.find(item => item.id === docId)
    return JSON.stringify([result?.ho_so.trang_thai, result?.workflow.can_cap_nhat, result?.workflow.san_sang, result?.workflow.checklist_san_sang, doc?.phien_ban_cap_nhat, doc?.yeu_cau_nop, doc?.workflow])
  }
