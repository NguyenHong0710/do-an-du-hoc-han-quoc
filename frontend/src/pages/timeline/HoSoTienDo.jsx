import ManagementPageTitle from '../../components/ManagementPageTitle.jsx'
import { useEffect, useState } from 'react'
import { Link, useLocation, useParams } from 'react-router-dom'
import api from '../../api/client.js'
import { useAuth } from '../../components/AuthContext.js'
import { trangThaiHoSo } from '../admin/hoSo.js'
import { RegistrationPagination } from '../registrations/DangKyTruongPanel.jsx'
import TienDoHoSoPanel from './TienDoHoSoPanel.jsx'

export default function HoSoTienDo() {
  const { id } = useParams()
  const { user } = useAuth()
  const base = user.role === 'STAFF' ? '/staff' : '/hoc-sinh'
  return <section className="container dashboard-page"><ManagementPageTitle>Tiến độ hồ sơ</ManagementPageTitle>
    {id ? <><Link className="btn btn-outline-primary mb-3" to={`${base}/tien-do`}>Danh sách hồ sơ</Link><TienDoHoSoPanel hoSoId={id} /></> : <Files base={base} role={user.role} />}
  </section>
}

function Files({ base, role }) {
  const { hash } = useLocation()
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [query, setQuery] = useState({ page: 1, revision: 0 })
  useEffect(() => {
    const controller = new AbortController()
    api.get('/ho-so-dang-ky', { params: { page: query.page }, signal: controller.signal }).then(({ data: response }) => {
      if (!controller.signal.aborted) setData(response.data)
    }).catch(() => { if (!controller.signal.aborted) setError('Không tải được danh sách hồ sơ.') })
    return () => controller.abort()
  }, [query])
  function load(page) { setData(null); setError(''); setQuery((q) => ({ page, revision: q.revision + 1 })) }
  return <div className="timeline-panel"><p>{role === 'STAFF' ? 'Các hồ sơ đang xử lý được phân công cho bạn.' : 'Các hồ sơ của bạn, bao gồm hồ sơ đã đóng.'}</p>
    <button className="btn btn-outline-primary mb-3" type="button" onClick={() => load(query.page)}>Tải lại danh sách</button>
    {error ? <p className="alert alert-danger" role="alert">{error}</p> : !data ? <p role="status">Đang tải hồ sơ…</p> : <>
      {!data.items.length ? <p>Không có hồ sơ trong phạm vi được xem.</p> : <ul className="timeline-file-list">{data.items.map((file) => <li key={file.id}><strong>{file.ma_ho_so} · {file.ho_ten}</strong><p>{trangThaiHoSo[file.trang_thai]}</p><Link className="btn btn-primary" to={`${base}/ho-so/${file.id}/tien-do${['#buoc-02','#buoc-04'].includes(hash) ? hash : ''}`}>{hash === '#buoc-02' ? 'Mở lựa chọn trường' : hash === '#buoc-04' ? 'Theo dõi nộp trường' : 'Xem tiến độ'}</Link></li>)}</ul>}
      <RegistrationPagination pagination={data.pagination} onPage={load} />
    </>}
  </div>
}
