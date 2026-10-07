import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import api from '../../api/client.js'
import { readSchoolIds, toggleSchoolParams } from './compare.js'

export default function useSchoolComparison() {
  const [params, setParams] = useSearchParams()
  const { ids, warning } = readSchoolIds(params)
  const selectedKey = ids.join(',')
  const [revision, setRevision] = useState(0)
  const requestKey = `${selectedKey}:${revision}`
  const [loaded, setLoaded] = useState(null)

  useEffect(() => {
    if (!selectedKey) return undefined
    const controller = new AbortController()
    const selected = selectedKey.split(',').map(Number)
    Promise.all(selected.map(async (id) => {
      try {
        const { data } = await api.get(`/public/truong/${id}`, { signal: controller.signal })
        if (data.data.id !== id || !Array.isArray(data.data.chuong_trinh)) throw new Error('Invalid public school response')
        return { id, school: data.data }
      } catch (error) {
        return { id, error: error.response?.status === 404
          ? 'Trường không tồn tại hoặc không còn công khai.'
          : 'Không tải được thông tin trường. Vui lòng thử lại.', retryable: error.response?.status !== 404 }
      }
    })).then((entries) => {
      if (!controller.signal.aborted) setLoaded({ key: requestKey, entries })
    })
    return () => controller.abort()
  }, [selectedKey, requestKey])

  const entries = loaded?.key === requestKey ? loaded.entries : ids.map((id) => ({ id, loading: true }))
  const toggle = (id) => {
    const next = toggleSchoolParams(params, id)
    if (next) setParams(next)
  }
  return { ids, warning, params, setParams, entries, toggle, retry: () => setRevision((value) => value + 1) }
}
