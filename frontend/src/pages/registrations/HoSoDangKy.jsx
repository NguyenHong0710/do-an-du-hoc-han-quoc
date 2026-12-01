import ManagementPageTitle from '../../components/ManagementPageTitle.jsx'
import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import api from '../../api/client.js'
import { useAuth } from '../../components/AuthContext.js'
import { trangThaiHoSo } from '../admin/hoSo.js'
import DangKyTruongPanel, { RegistrationPagination } from './DangKyTruongPanel.jsx'
import { loiDangKy } from './dangKyTruong.js'
import '../timeline/role-dossier.css'
import GiayToHoSoPanel from '../documents/GiayToHoSoPanel.jsx'

export default function HoSoDangKy({ giayTo = false }) {
  const { id } = useParams()
  const { user } = useAuth()
  const base = user.role === 'STAFF' ? '/staff' : '/hoc-sinh'
  const segment = giayTo ? 'giay-to' : 'dang-ky-truong'
  const title = giayTo ? 'Giấy tờ hồ sơ' : 'Đăng ký trường'
  return <section className={`container dashboard-page dk-page${giayTo && id ? ' role-document-page' : ''}`}><ManagementPageTitle>{title}</ManagementPageTitle>
    {id ? <><div className="dk-actions mb-4"><Link className="btn btn-outline-primary" to={`${base}/${segment}`}>Danh sách hồ sơ</Link>{!giayTo && <Link className="btn btn-outline-primary" to={`${base}/ho-so/${id}/${giayTo ? 'tien-do#buoc-02' : 'giay-to'}`}>{giayTo ? 'Lựa chọn trường · Bước 02' : 'Giấy tờ hồ sơ'}</Link>}</div>{giayTo ? <GiayToHoSoPanel key={id} hoSoId={id} /> : <DangKyTruongPanel key={id} hoSoId={id} />}</> : <FileList key={segment} base={base} role={user.role} segment={segment} title={title} />}
  </section>
}

function FileList({ base, role, segment, title }) {
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  const [search, setSearch] = useState('')
  const [query, setQuery] = useState({ search: '', page: 1 })
  useEffect(() => {
    const controller = new AbortController()
    api.get('/ho-so-dang-ky', { params: query, signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setResult(data.data)
    }).catch((failure) => { if (!controller.signal.aborted) setError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [query])
  function load(next) { setResult(null); setError(''); setQuery(next) }
  return <div className="dk-panel"><p>{role === 'STAFF' ? 'Các hồ sơ đang xử lý được phân công cho bạn.' : 'Các hồ sơ du học thuộc về bạn.'}</p>
    <form className="dk-actions mb-4" onSubmit={(event) => { event.preventDefault(); load({ search: search.trim(), page: 1 }) }}><label htmlFor="dk-file-search" className="visually-hidden">Tìm mã hồ sơ hoặc tên học sinh</label><input id="dk-file-search" className="form-control dk-search" value={search} maxLength={255} onChange={(event) => setSearch(event.target.value)} placeholder="Tìm mã hồ sơ hoặc tên học sinh" /><button className="btn btn-primary">Tìm kiếm</button><button className="btn btn-outline-primary" type="button" onClick={() => load({ ...query })}>Tải lại</button></form>
    {error ? <div className="alert alert-danger" role="alert">{error}</div> : !result ? <p role="status">Đang tải hồ sơ…</p> : <>
      {!result.items.length ? <p>Không có hồ sơ phù hợp.</p> : <div className="dk-options">{result.items.map((file) => <article className="dk-subpanel" key={file.id}><h2 className="h5">{file.ma_ho_so} · {file.ho_ten}</h2><p>{trangThaiHoSo[file.trang_thai]}</p><Link className="btn btn-outline-primary" to={`${base}/ho-so/${file.id}/${segment}`}>{title}</Link></article>)}</div>}
      <RegistrationPagination pagination={result.pagination} onPage={(page) => load({ ...query, page })} />
    </>}
  </div>
}
