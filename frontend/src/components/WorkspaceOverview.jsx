import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../api/client.js'
import { loadDossierTimeline, invalidateTimeline } from '../api/dossierTimeline.js'
import { watchHoSoSources } from '../api/hoSoEvents.js'
import { RegistrationPagination } from '../pages/registrations/DangKyTruongPanel.jsx'
import { states, percent, hasPercent } from '../pages/timeline/tienDo.js'
import { trangThaiHoSo } from '../pages/admin/hoSo.js'
import './workspace.css'
import '../pages/staff/staff-overview.css'
import AdminIcon from './AdminIcon.jsx'
import { StudyTravelIllustration } from '../pages/student/StudentOverviewVisuals.jsx'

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
    <div className="student-progress-grid">
      <section className="student-overview-card student-progress-card" aria-label="Tiến độ hồ sơ" aria-busy={loading}>
        <div className="student-card-heading"><h2><AdminIcon name="overview" />Tiến độ hồ sơ</h2><button className="btn btn-outline-primary" onClick={()=>{setLoading(true);setRevision(v=>v+1)}} disabled={loading}><AdminIcon name="refresh" />Tải lại tiến độ</button></div>
        {error && <p className="alert alert-danger" role="alert">{error}</p>}
        {loading && <p role="status">Đang cập nhật tiến độ…</p>}
        {result && !error && (!result.items.length ? <p className="hp-workspace-empty">Bạn chưa có hồ sơ du học. HP sẽ cập nhật khi hồ sơ được tiếp nhận.</p> : file && <DossierOverview key={file.id} file={file} base={base} student refreshKey={revision}/>)}
      </section>
      <section className="student-overview-card student-file-card" aria-label="Hồ sơ đang xem">
        <div className="student-card-heading"><h2><AdminIcon name="folder" />Hồ sơ đang xem</h2></div>
        {result && !error && <>
          {file ? <label className="student-file-picker"><span className="visually-hidden">Hồ sơ đang xem</span><select className="form-select" value={file.id} disabled={loading || result.items.length<2} onChange={e=>setSelected(Number(e.target.value))}>{result.items.map(row=><option key={row.id} value={row.id}>{row.ma_ho_so} · {trangThaiHoSo[row.trang_thai]}</option>)}</select></label> : <p className="text-muted">Chưa có hồ sơ du học.</p>}
          <RegistrationPagination pagination={result.pagination} disabled={loading} onPage={page=>load({...query,page})}/>
        </>}
        <StudyTravelIllustration />
      </section>
    </div>
  </div>
  return <section className="container hp-workspace hp-staff-overview" aria-busy={loading} aria-label="Tổng quan công việc">
    <header className="hp-workspace-heading"><h1>Tổng quan công việc</h1><button className="btn btn-outline-primary" onClick={()=>{setLoading(true);setRevision(v=>v+1)}} disabled={loading}><AdminIcon name="refresh"/>Tải lại tổng quan</button></header>
    {error && <p className="alert alert-danger" role="alert">{error}</p>}
    {loading && <p role="status">Đang cập nhật tổng quan…</p>}
    {result && !error && <>
      <div className="hp-workspace-metrics">{[['ho_so','Hồ sơ được giao','folder'],['cho_duyet','Trường chờ duyệt','school'],['giay_to','Scan chờ kiểm tra','content'],['bo_sung','Yêu cầu bổ sung đang mở','info']].map(([key,label,icon])=><button className={'staff-metric staff-metric-'+key} key={key} aria-pressed={query.cong_viec===(key==='ho_so'?'ALL':key)} onClick={()=>load({...query,page:1,cong_viec:key==='ho_so'?'ALL':key})}><span className="staff-metric-icon"><AdminIcon name={icon}/></span><span className="staff-metric-copy"><strong>{result.tong_quan[key]}</strong><span>{label}</span></span></button>)}</div>
      <p className="hp-workspace-hint">Số liệu trên toàn bộ hồ sơ được phép truy cập, không chỉ trang đang xem. Một hồ sơ có thể có nhiều việc.</p>
      <section className="staff-assigned-panel" aria-labelledby="staff-assigned-title">
        <h2 id="staff-assigned-title">Hồ sơ được phân công</h2>
        <form className="hp-workspace-filter" onSubmit={e=>{e.preventDefault();load({...query,search:search.trim(),page:1})}}>
          <label>Tìm hồ sơ<input className="form-control" value={search} maxLength={255} placeholder="Mã hồ sơ hoặc tên học viên" onChange={e=>setSearch(e.target.value)}/></label>
          <label>Công việc<select className="form-select" value={query.cong_viec} onChange={e=>load({...query,cong_viec:e.target.value,page:1})}>{categories.map(([value,label])=><option key={value} value={value}>{label}</option>)}</select></label>
          <button className="btn btn-primary" disabled={loading}><AdminIcon name="search"/>Tìm kiếm</button>
        </form>
        {!result.items.length ? <p className="hp-workspace-empty">{query.search||query.cong_viec!=='ALL'?'Không có hồ sơ phù hợp với bộ lọc.':'Chưa có hồ sơ đang xử lý được giao cho bạn.'}</p> : <>
          <div className="staff-table-scroll" tabIndex={0} role="region" aria-label="Danh sách hồ sơ được phân công"><table className="staff-dossier-table">
            <thead><tr><th scope="col">Mã hồ sơ</th><th scope="col">Học viên</th><th scope="col">Trạng thái</th><th scope="col">Thao tác</th></tr></thead>
            <tbody>{result.items.map(row=><tr key={row.id} className={file?.id===row.id?'is-selected':''}>
              <td><button className="hp-dossier-select" aria-label={'Xem tiến độ '+row.ma_ho_so} aria-pressed={file?.id===row.id} onClick={()=>setSelected(row.id)}>{row.ma_ho_so}</button></td>
              <td><strong>{row.ho_ten}</strong><div className="hp-work-links">{row.cho_duyet>0 && <Link to={base+'/ho-so/'+row.id+'/tien-do#buoc-02'}>{row.cho_duyet} trường chờ duyệt</Link>}{row.giay_to>0 && <Link to={base+'/ho-so/'+row.id+'/giay-to'}>{row.giay_to} scan chờ kiểm tra</Link>}{row.bo_sung>0 && <Link to={base+'/ho-so/'+row.id+'/giay-to#bo-sung'}>{row.bo_sung} yêu cầu bổ sung</Link>}</div></td>
              <td><span className={'staff-file-status staff-file-status-'+row.trang_thai}>{trangThaiHoSo[row.trang_thai]}</span></td>
              <td><Link className="staff-student-link" to={base+'/ho-so/'+row.id+'/hoc-sinh'}><AdminIcon name="staff"/>Xem thông tin học sinh</Link></td>
            </tr>)}</tbody>
          </table></div>
          <RegistrationPagination pagination={result.pagination} disabled={loading} onPage={page=>load({...query,page})}/>
        </>}
      </section>
      {file && <DossierOverview key={file.id} file={file} base={base}/>}
    </>}
  </section>
}

function DossierOverview({file,base,student,refreshKey}) {
  const [data,setData]=useState(null),[error,setError]=useState(''),[revision,setRevision]=useState(0)
  useEffect(()=>watchHoSoSources(file.id,()=>setRevision(v=>v+1)),[file.id])
  useEffect(()=>{
    const controller=new AbortController();invalidateTimeline(file.id)
    loadDossierTimeline(file.id,controller.signal).then(({data})=>{if(!controller.signal.aborted){setData(data.data);setError('')}}).catch(()=>{if(!controller.signal.aborted)setError('Chưa tải được tiến độ và việc cần làm của hồ sơ này.')})
    return()=>controller.abort()
  },[file.id,revision,refreshKey])
  const path=`${base}/ho-so/${file.id}`
  if(error)return <p role="alert" className="alert alert-warning">{error} <button onClick={()=>setRevision(v=>v+1)} className="btn btn-link">Thử lại</button></p>
  if(!data)return <p role="status">Đang tải tiến độ hồ sơ…</p>
  const active=data.items.filter(node=>['PROCESSING','NEEDS_SUPPLEMENT'].includes(node.trang_thai_hieu_luc))
  if(student)return <div className="hp-student-progress-summary">
    <div className="student-progress-body">
      <DossierProgressRing value={data.tong_hop.phan_tram}/>
      <div className="student-progress-information"><dl className="student-progress-facts">
        <div><dt><AdminIcon name="check" />Đã hoàn thành</dt><dd><strong>{data.tong_hop.so_giai_doan_hoan_thanh} / {data.tong_hop.so_giai_doan_chinh??data.items.length}</strong> giai đoạn</dd></div>
        <div><dt><AdminIcon name="calendar" />Giai đoạn hiện tại</dt><dd>{active.length ? active.map(node=>node.ten_giai_doan).join(' · ') : data.tong_hop.so_giai_doan_hoan_thanh>0 && data.items.every(node=>['COMPLETED','NOT_APPLICABLE'].includes(node.trang_thai_hieu_luc)) ? 'Đã hoàn thành các giai đoạn áp dụng.' : 'Chưa ghi nhận giai đoạn đang thực hiện.'}</dd></div>
        <div><dt><AdminIcon name="folder" />Trạng thái hồ sơ</dt><dd><span className={'student-file-status student-file-status-'+file.trang_thai}>{trangThaiHoSo[file.trang_thai]}</span></dd></div>
      </dl><div className="hp-progress"><progress max="100" value={hasPercent(data.tong_hop.phan_tram)?data.tong_hop.phan_tram:undefined} aria-label="Tiến độ hồ sơ"/></div></div>
    </div>
    <Link className="student-progress-link" to={path+'/tien-do'}>Xem chi tiết tiến độ <AdminIcon name="arrow" /></Link>
  </div>
  return <section className="hp-workspace-section hp-progress-summary" aria-labelledby="staff-progress-title">
    <div className="hp-section-heading"><h2 id="staff-progress-title">Tổng quan tiến độ hồ sơ</h2><Link className="btn btn-primary" to={path+'/tien-do'}>Xem chi tiết tiến độ<AdminIcon name="arrow"/></Link></div>
    <div className="staff-progress-body"><DossierProgressRing value={data.tong_hop.phan_tram}/>
      <div className="staff-progress-details"><div className="staff-progress-identity"><strong>{file.ma_ho_so}</strong><span>{file.ho_ten}</span><span className={'staff-file-status staff-file-status-'+file.trang_thai}>{trangThaiHoSo[file.trang_thai]}</span></div>
        <dl className="staff-progress-facts"><div><dt>Giai đoạn hoàn thành</dt><dd><strong>{data.tong_hop.so_giai_doan_hoan_thanh} / {data.tong_hop.so_giai_doan_ap_dung??data.items.length}</strong></dd></div>
          <div><dt>Đang thực hiện</dt><dd>{active.length ? <ul>{active.map(node=><li key={node.ma_giai_doan}><strong>{node.ten_giai_doan}</strong><span>{states[node.trang_thai_hieu_luc]}</span></li>)}</ul> : 'Chưa có bước được ghi nhận đang thực hiện.'}</dd></div></dl>
        <div className="hp-progress"><progress max="100" value={hasPercent(data.tong_hop.phan_tram)?data.tong_hop.phan_tram:undefined} aria-label="Tiến độ hồ sơ"/></div>
      </div>
    </div>
  </section>
}

function DossierProgressRing({value}) {
  return <div className="student-progress-ring" role="img" aria-label={'Tiến độ hoàn thành: '+percent(value)}>
        <svg viewBox="0 0 120 120" aria-hidden="true"><circle cx="60" cy="60" r="51" className="student-ring-track"/>{hasPercent(value)&&<circle cx="60" cy="60" r="51" className="student-ring-value" pathLength="100" strokeDasharray={value+' 100'} transform="rotate(-90 60 60)"/>}</svg>
        <strong className={!hasPercent(value)?'is-unknown':undefined}>{percent(value)}</strong>
      </div>
}
