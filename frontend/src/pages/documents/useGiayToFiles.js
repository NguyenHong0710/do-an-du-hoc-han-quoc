import { useEffect, useRef, useState } from 'react'
import api from '../../api/client.js'

export function useGiayToFiles(base, onError) {
  const [preview, setPreview] = useState(null)
  const pending = useRef(new Set())
  const alive = useRef(false)
  useEffect(() => {
    alive.current = true
    const requests = pending.current
    return () => { alive.current = false; requests.forEach((controller) => controller.abort()); requests.clear() }
  }, [])
  useEffect(() => () => { if (preview) URL.revokeObjectURL(preview.url) }, [preview])
  async function getFile(version, view, part = null) {
    const controller = new AbortController()
    pending.current.add(controller)
    try {
      const { data } = await api.get(`${base}/phien-ban/${version.id}/file`, { params: { xem: view ? 1 : 0, ...(part ? { file_index: part.index } : {}) }, responseType: 'blob', signal: controller.signal, timeout: 120000 })
      if (!alive.current || controller.signal.aborted) return
      const url = URL.createObjectURL(data)
      if (view) setPreview({ url, name: part?.ten_file_goc || version.ten_file_goc, mime: part?.mime_type || version.mime_type })
      else {
        const link = document.createElement('a')
        link.href = url; link.download = part?.ten_file_goc || version.ten_file_goc; document.body.appendChild(link); link.click(); link.remove()
        window.setTimeout(() => URL.revokeObjectURL(url), 1000)
      }
    } catch (failure) {
      if (alive.current && !controller.signal.aborted) {
        onError(failure.response?.status === 404 ? 'Không tìm thấy file hoặc bạn không còn quyền xem.' : 'Không tải được file. Vui lòng tải lại và thử lại.')
        setPreview(null)
      }
    } finally { pending.current.delete(controller) }
  }
  return { preview, setPreview, getFile }
}
