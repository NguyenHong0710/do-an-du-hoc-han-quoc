import { useEffect, useState } from 'react'
import api from '../../api/client.js'
import { watchHoSoSources } from '../../api/hoSoEvents.js'
import { RegistrationPagination } from '../registrations/DangKyTruongPanel.jsx'
import { thoiDiem } from '../registrations/dangKyTruong.js'

export default function DossierJournal({ hoSoId }) {
  const [result, setResult] = useState(null), [page, setPage] = useState(1), [revision, setRevision] = useState(0), [error, setError] = useState('')
  useEffect(() => watchHoSoSources(hoSoId, () => setRevision(value => value + 1)), [hoSoId])
  useEffect(() => {
    const controller = new AbortController()
    api.get(`/ho-so-du-hoc/${hoSoId}/nhat-ky`, { params: { page }, signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) { setResult(data.data); setError('') }
    }).catch(() => { if (!controller.signal.aborted) setError('Chưa tải được nhật ký hồ sơ.') })
    return () => controller.abort()
  }, [hoSoId, page, revision])
  return <section aria-label="Nhật ký hồ sơ"><h2>Nhật ký hồ sơ</h2>
    {error && <p role="alert">{error} <button className="btn btn-link" onClick={() => setRevision(value => value + 1)}>Tải lại</button></p>}
    {!result ? !error && <p role="status">Đang tải nhật ký…</p> : <>
      {!result.items.length ? <p>Chưa có hoạt động được ghi nhận.</p> : <ol className="dk-history">{result.items.map(event => <li key={event.key}>
        <strong>{event.noi_dung}</strong><p>{event.nguoi_thuc_hien} · {thoiDiem(event.created_at)}</p>
        {!!event.ghi_chu?.length && <details><summary>Ghi chú</summary>{event.ghi_chu.map((note, i) => <p className="dk-text" key={i}>{note}</p>)}</details>}
      </li>)}</ol>}<RegistrationPagination pagination={result.pagination} onPage={setPage} />
    </>}
  </section>
}
