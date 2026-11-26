import { useCallback, useEffect, useState } from 'react'
import { loadDossierTimeline, invalidateTimeline, watchPendingReception } from '../../api/dossierTimeline.js'
import { watchHoSoSources } from '../../api/hoSoEvents.js'

// The overview, timeline and history share one backend snapshot.
export function useDossierProgress(hoSoId) {
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [revision, setRevision] = useState(0)
  const reload = useCallback((message = '') => {
    invalidateTimeline(hoSoId); setError(''); setNotice(message); setRevision(value => value + 1)
  }, [hoSoId])
  useEffect(() => watchHoSoSources(hoSoId, () => reload()), [hoSoId, reload])
  const receptionComplete = data?.items?.find(node => node.ma_giai_doan === 'TIEP_NHAN_HO_SO')?.trang_thai_hieu_luc === 'COMPLETED'
  useEffect(() => {
    if (receptionComplete) return
    return watchPendingReception(hoSoId, fresh => { setData(displayTimeline(fresh)); setError('') })
  }, [hoSoId, receptionComplete])
  useEffect(() => {
    const controller = new AbortController()
    loadDossierTimeline(hoSoId, controller.signal).then(({ data: response }) => {
      if (!controller.signal.aborted) setData(displayTimeline(response.data))
    }).catch(failure => {
      if (!controller.signal.aborted) setError(failure.response?.status === 404 ? 'Không tìm thấy tiến độ trong phạm vi được xem.' : 'Không tải được tiến độ. Vui lòng thử lại.')
    })
    return () => controller.abort()
  }, [hoSoId, revision])
  return { data, error, notice, revision, reload }
}

function displayTimeline(data) {
  // Display alias only; preserve the API's stage code and all business fields.
  return { ...data, items: data.items.map(node => node.ma_giai_doan === 'TU_VAN_CHON_TRUONG'
    ? { ...node, ten_giai_doan: 'Lựa chọn trường đăng ký' } : node) }
}
