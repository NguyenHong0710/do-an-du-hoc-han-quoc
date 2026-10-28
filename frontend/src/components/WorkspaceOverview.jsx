import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../api/client.js'
import { loadDossierTimeline, invalidateTimeline } from '../api/dossierTimeline.js'
import { watchHoSoSources } from '../api/hoSoEvents.js'
import { RegistrationPagination } from '../pages/registrations/DangKyTruongPanel.jsx'
import { states, percent, hasPercent } from '../pages/timeline/tienDo.js'
import { trangThaiHoSo } from '../pages/admin/hoSo.js'
import './workspace.css'

const categories = [['ALL','Tất cả hồ sơ'],['cho_duyet','Trường chờ duyệt'],['giay_to','Scan chờ kiểm tra'],['bo_sung','Yêu cầu bổ sung đang mở']]
export default function WorkspaceOverview({ student = false }) {
  const [result,setResult]=useState(null), [error,setError]=useState(''), [loading,setLoading]=useState(true)
  const [search,setSearch]=useState(''), [query,setQuery]=useState({search:'',cong_viec:'ALL',page:1}), [revision,setRevision]=useState(0), [selected,setSelected]=useState(null)
  const base=student?'/hoc-sinh':'/staff'
  useEffect(()=>{
    const refresh=()=>{if(document.visibilityState!=='hidden')setRevision(v=>v+1)}
    window.addEventListener('focus',refresh);window.addEventListener('ho-so:nguon-thay-doi',refresh)
    return()=>{window.removeEventListener('focus',refresh);window.removeEventListener('ho-so:nguon-thay-doi',refresh)}
  },[])
  useEffect(()=>{
    const controller=new AbortController()
    api.get('/ho-so-dang-ky',{params:{tong_quan:1,...query},signal:controller.signal}).then(({data})=>{if(!controller.signal.aborted){setResult(data.data);setError('')}})
      .catch(()=>{if(!controller.signal.aborted)setError('Không tải được tổng quan. Hãy thử lại; số liệu cũ chưa được xác nhận.')})
      .finally(()=>{if(!controller.signal.aborted)setLoading(false)})
    return()=>controller.abort()
  },[query,revision])
  function load(next){setLoading(true);setSelected(null);setQuery(next)}
  const file=result?.items.find(row=>row.id===selected)??result?.items[0]
  if(student)return <div className="container hp-workspace hp-student-workspace">
    <header className="hp-workspace-heading"><div><p className="eyebrow">HP · ĐỒNG HÀNH CÙNG BẠN</p><h1>Không gian của tôi</h1><p>Theo dõi hành trình du học và thông tin cá nhân của bạn.</p></div></header>
    <section className="hp-workspace-section" aria-label="Tiến độ hồ sơ" aria-busy={loading}>
      <div className="hp-section-heading"><h2>Tiến độ hồ sơ</h2><button className="btn btn-outline-primary" onClick={()=>{setLoading(true);setRevision(v=>v+1)}} disabled={loading}>Tải lại tiến độ</button></div>
      {error && <p className="alert alert-danger" role="alert">{error}</p>}
      {loading && <p role="status">Đang cập nhật tiến độ…</p>}
      {result && !error && <>
        {result.pagination.total>1 && <label className="hp-student-file-picker">Hồ sơ đang xem<select className="form-select" value={file?.id??''} onChange={e=>setSelected(Number(e.target.value))}>{result.items.map(row=><option key={row.id} value={row.id}>{row.ma_ho_so} · {trangThaiHoSo[row.trang_thai]}</option>)}</select></label>}
        {!result.items.length ? <p className="hp-workspace-empty">Bạn chưa có hồ sơ du học. HP sẽ cập nhật khi hồ sơ được tiếp nhận.</p> : file && <DossierOverview key={file.id} file={file} base={base} student/>}
        <RegistrationPagination pagination={result.pagination} disabled={loading} onPage={page=>load({...query,page})}/>
      </>}
    </section>
  </div>
  return <section className="container hp-workspace" aria-busy={loading} aria-label={student?'Không gian học viên':'Tổng quan công việc'}>
    <header className="hp-workspace-heading"><div><p className="eyebrow">HP · ĐỒNG HÀNH CÙNG BẠN</p><h1>{student?'Không gian của tôi':'Công việc của tôi'}</h1><p>{student?'Theo dõi hồ sơ và những việc bạn cần hoàn tất.':'Hồ sơ đang xử lý được phân công cho bạn.'}</p></div><button className="btn btn-outline-primary" onClick={()=>{setLoading(true);setRevision(v=>v+1)}} disabled={loading}>Tải lại tổng quan</button></header>
    {error && <p className="alert alert-danger" role="alert">{error}</p>}
    {loading && <p role="status">Đang cập nhật tổng quan…</p>}
    {result && !error && <>
      {!student && <><div className="hp-workspace-metrics">{[['ho_so','Hồ sơ được giao'],...categories.slice(1)].map(([key,label])=><button key={key} onClick={()=>load({...query,page:1,cong_viec:key==='ho_so'?'ALL':key})}><strong>{result.tong_quan[key]}</strong><span>{label}</span></button>)}</div><p className="hp-workspace-hint">Số liệu trên toàn bộ hồ sơ được phép truy cập, không chỉ trang đang xem. Một hồ sơ có thể có nhiều việc.</p></>}
      <form className="hp-workspace-filter" onSubmit={e=>{e.preventDefault();load({...query,search:search.trim(),page:1})}}>
        <label>Tìm hồ sơ<input className="form-control" value={search} maxLength={255} placeholder={student?'Mã hồ sơ':'Mã hồ sơ hoặc tên học viên'} onChange={e=>setSearch(e.target.value)}/></label>
        {!student && <label>Công việc<select className="form-select" value={query.cong_viec} onChange={e=>load({...query,cong_viec:e.target.value,page:1})}>{categories.map(([value,label])=><option key={value} value={value}>{label}</option>)}</select></label>}
        <button className="btn btn-primary" disabled={loading}>Tìm kiếm</button>
      </form>
      {!result.items.length ? <p className="hp-workspace-empty">{query.search||query.cong_viec!=='ALL'?'Không có hồ sơ phù hợp với bộ lọc.':student?'Bạn chưa có hồ sơ du học. HP sẽ cập nhật khi hồ sơ được tiếp nhận.':'Chưa có hồ sơ đang xử lý được giao cho bạn.'}</p> : <>
        <div className="hp-dossier-list">{result.items.map(row=><article key={row.id} className={file?.id===row.id?'is-selected':''}>
          <button className="hp-dossier-select" aria-pressed={file?.id===row.id} onClick={()=>setSelected(row.id)}><strong>{row.ma_ho_so}</strong><span>{row.ho_ten}</span></button>
          <small>{trangThaiHoSo[row.trang_thai]}</small>
          {!student && <div className="hp-work-links">{row.cho_duyet>0 && <Link to={`${base}/ho-so/${row.id}/tien-do#buoc-02`}>{row.cho_duyet} trường chờ duyệt</Link>}{row.giay_to>0 && <Link to={`${base}/ho-so/${row.id}/giay-to`}>{row.giay_to} scan chờ kiểm tra</Link>}{row.bo_sung>0 && <Link to={`${base}/ho-so/${row.id}/giay-to#bo-sung`}>{row.bo_sung} yêu cầu bổ sung</Link>}</div>}
        </article>)}</div>
        <RegistrationPagination pagination={result.pagination} disabled={loading} onPage={page=>load({...query,page})}/>
        {file && <DossierOverview key={file.id} file={file} base={base} student={student}/>}
      </>}
    </>}
  </section>
}

function DossierOverview({file,base,student}) {
  const [data,setData]=useState(null),[error,setError]=useState(''),[revision,setRevision]=useState(0)
  useEffect(()=>watchHoSoSources(file.id,()=>setRevision(v=>v+1)),[file.id])
  useEffect(()=>{
    const controller=new AbortController();invalidateTimeline(file.id)
    loadDossierTimeline(file.id,controller.signal).then(({data})=>{if(!controller.signal.aborted){setData(data.data);setError('')}}).catch(()=>{if(!controller.signal.aborted)setError('Chưa tải được tiến độ và việc cần làm của hồ sơ này.')})
    return()=>controller.abort()
  },[file.id,revision])
  const path=`${base}/ho-so/${file.id}`
  if(error)return <p role="alert" className="alert alert-warning">{error} <button onClick={()=>setRevision(v=>v+1)} className="btn btn-link">Thử lại</button></p>
  if(!data)return <p role="status">Đang tải tiến độ hồ sơ…</p>
  const active=data.items.filter(node=>['PROCESSING','NEEDS_SUPPLEMENT'].includes(node.trang_thai_hieu_luc))
  if(student)return <div className="hp-student-progress-summary">
    <div className="hp-progress"><progress max="100" value={hasPercent(data.tong_hop.phan_tram)?data.tong_hop.phan_tram:undefined} aria-label="Tiến độ hồ sơ"/><strong>{percent(data.tong_hop.phan_tram)}</strong></div>
    <p>{data.tong_hop.so_giai_doan_hoan_thanh}/{data.tong_hop.so_giai_doan_chinh??data.items.length} giai đoạn hoàn thành</p>
    <p><strong>Giai đoạn hiện tại: </strong>{active.length ? active.map(node=>node.ten_giai_doan).join(' · ') : data.tong_hop.so_giai_doan_hoan_thanh>0 && data.items.every(node=>['COMPLETED','NOT_APPLICABLE'].includes(node.trang_thai_hieu_luc)) ? 'Đã hoàn thành các giai đoạn áp dụng.' : 'Chưa ghi nhận giai đoạn đang thực hiện.'}</p>
    <p><strong>Trạng thái hồ sơ: </strong>{trangThaiHoSo[file.trang_thai]}</p>
    <Link to={`${path}/tien-do`}>Xem chi tiết tiến độ</Link>
  </div>
  return <>
    <section className={student?'timeline-panel hp-student-timeline':'hp-workspace-section hp-progress-summary'}><div className="hp-section-heading">{student?<h3>{file.ma_ho_so} · {trangThaiHoSo[file.trang_thai]}</h3>:<h2>Tiến độ · {file.ma_ho_so}</h2>}<Link to={`${path}/tien-do`}>Xem toàn bộ hành trình →</Link></div>
      <p>{data.tong_hop.so_giai_doan_hoan_thanh}/{data.tong_hop.so_giai_doan_ap_dung??data.items.length} giai đoạn hoàn thành</p>
      {hasPercent(data.tong_hop.phan_tram) ? <div className="hp-progress"><progress max="100" value={data.tong_hop.phan_tram} aria-label="Tiến độ hồ sơ"/><strong>{percent(data.tong_hop.phan_tram)}</strong></div> : student && <p>Chưa đủ dữ liệu để xác định tỷ lệ. Theo dõi trạng thái từng bước bên dưới.</p>}
      <h3>Đang thực hiện</h3>{active.length ? <ul>{active.map(node=><li key={node.ma_giai_doan}><strong>{node.ten_giai_doan}</strong> · {states[node.trang_thai_hieu_luc]}</li>)}</ul>:<p>Chưa có bước được ghi nhận đang thực hiện. Xem hành trình để biết trạng thái từng bước.</p>}
    </section>
  </>
}
