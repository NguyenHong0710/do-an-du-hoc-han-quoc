import { useAdminStageUI } from '../timeline/StagePresentationContext.js'
import { StageIcon } from '../timeline/StagePresentation.jsx'
import { useEffect, useRef, useState } from 'react'
import api from '../../api/client.js'
import { watchHoSoSources } from '../../api/hoSoEvents.js'
import { loiDangKy, trangThaiDangKy } from './dangKyTruong.js'
import './buoc02.css'
import ProgramIdentity from './ProgramIdentity.jsx'
import ChoiceHistory from './ChoiceHistory.jsx'

const approval = { NHAP: 'Bản nháp', CHO_DUYET: 'Chờ duyệt', DA_DUYET: 'Đã duyệt', TU_CHOI: 'Từ chối', DA_BO: 'Đã bỏ lựa chọn' }
const ordered = data => data.items.filter(r => r.thu_tu_uu_tien != null).sort((a,b) => a.thu_tu_uu_tien - b.thu_tu_uu_tien)
export default function Buoc02Panel({ hoSoId }) {
  const adminStageUI = useAdminStageUI()
  const [data,setData] = useState(null), [draft,setDraft] = useState([]), [dirty,setDirty] = useState(false)
  const [error,setError] = useState(''), [notice,setNotice] = useState(''), [blocked,setBlocked] = useState(false), [busy,setBusy] = useState(false)
  const [reason,setReason] = useState(''), [review,setReview] = useState(null), [feedback,setFeedback] = useState('')
  const [search,setSearch] = useState(''), [query,setQuery] = useState(null), [catalog,setCatalog] = useState(null), [catalogError,setCatalogError] = useState('')
  const state = useRef({}), saving = useRef(false), mounted = useRef(true), requestId = useRef(0)
  state.current = { data,dirty: dirty || review !== null || !!reason.trim() }
  const url = `/ho-so-du-hoc/${hoSoId}/buoc-02`
  function accept(next) { setData(next); setDraft(next.san_sang ? ordered(next) : []); setDirty(false); setBlocked(false); setReview(null); setFeedback(''); setReason('') }
  async function load(force = false) {
    const request = ++requestId.current
    if (force) setBusy(true)
    try {
      const { data: response } = await api.get(url)
      if (!mounted.current || saving.current || request !== requestId.current) return
      const current = state.current
      if (!force && current.dirty) {
        if (response.data.phien_ban !== current.data?.phien_ban || !response.data.can_sua) { setBlocked(true); setError('Danh sách hoặc quyền thao tác đã thay đổi. Bản đang sửa được giữ để đối chiếu; tải lại trước khi lưu.') }
        return
      }
      accept(response.data); setError('')
    } catch (failure) { if (mounted.current && request === requestId.current) { setError(loiDangKy(failure)); setBlocked(true) } }
    finally { if (mounted.current && force && !saving.current) setBusy(false) }
  }
  useEffect(() => {
    mounted.current = true; load()
    const stop = watchHoSoSources(hoSoId, () => { if (!saving.current) load() })
    return () => { mounted.current = false; stop() }
    // Each instance is keyed by its dossier.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [hoSoId])
  useEffect(() => {
    if (!query) return
    const controller = new AbortController(); setCatalog(null); setCatalogError('')
    api.get(url + '/chuong-trinh',{ params:query,signal:controller.signal }).then(({data:r}) => { if (!controller.signal.aborted) setCatalog(r.data) })
      .catch(f => { if (!controller.signal.aborted) setCatalogError(loiDangKy(f)) })
    return () => controller.abort()
  }, [url,query])
  async function perform(action, extra = {}) {
    if (saving.current || blocked) return
    saving.current = true; setBusy(true); setError(''); setNotice('')
    requestId.current++
    try {
      const {data:r} = await api.patch(url,{thao_tac:action,phien_ban:data.phien_ban,ly_do:reason.trim() || null,...extra})
      if (mounted.current) { accept(r.data); setNotice(r.message); setQuery(null); setCatalog(null) }
    } catch (f) { if (mounted.current) { setError(loiDangKy(f)); if (!f.response || f.response.status >= 500 || [401,403,404].includes(f.response.status) || f.response.data?.message?.includes('Danh sách đã thay đổi')) setBlocked(true) } }
    finally { saving.current = false; if (mounted.current) setBusy(false) }
  }
  function change(next) { setDraft(next); setDirty(true); setReview(null); setNotice('') }
  function add(row) { if (!draft.some(r=>r.chuong_trinh_truong_id===row.chuong_trinh_truong_id)) change([...draft,row]) }
  function move(index,offset) { const next=[...draft]; [next[index],next[index+offset]]=[next[index+offset],next[index]]; change(next) }
  function reload() { if (!state.current.dirty || window.confirm('Bỏ bản đang sửa để tải danh sách mới nhất?')) load(true) }
  const disabled = busy || blocked || !data?.can_sua || !data?.da_tiep_nhan
  const needsReason = data?.items.some(r => r.trang_thai_phe_duyet === 'DA_DUYET' && !r.da_nop && !draft.some(d => d.chuong_trinh_truong_id === r.chuong_trinh_truong_id))
  const needsReview = draft.some(r => ['NHAP','TU_CHOI'].includes(r.trang_thai_phe_duyet))
  const missing = data?.items.filter(r => !draft.some(d=>d.chuong_trinh_truong_id===r.chuong_trinh_truong_id)) || []
  return <section className="b02" aria-label="Lựa chọn và đăng ký trường">
    <div className="b02-heading"><div><h3>Danh sách trường đăng ký</h3><p>Chọn trường, hệ đào tạo và kỳ nhập học. Lưu danh sách để gửi xét duyệt; được duyệt chưa có nghĩa đã nộp hồ sơ.</p></div><button type="button" className="btn btn-outline-secondary btn-sm" disabled={busy} onClick={reload}>Tải lại lựa chọn</button></div>
    {error && <p className="alert alert-danger" role="alert">{error}</p>}{notice && <p className="alert alert-success" role="status">{notice}</p>}
    {!data ? <p role="status">Đang tải lựa chọn…</p> : !data.san_sang ? <p className="alert alert-info">Chức năng lựa chọn đang chờ triển khai. Dữ liệu đăng ký cũ vẫn được giữ nguyên.</p> : <>
      <div className="b02-summary"><span><strong>{draft.length}</strong> trường đã chọn</span><span><strong>{data.items.filter(r=>r.trang_thai_phe_duyet==='DA_DUYET').length}</strong> đã duyệt</span></div>
      {!data.da_tiep_nhan && <p className="alert alert-info">Hoàn thành tiếp nhận hồ sơ để bắt đầu lựa chọn. Không cần chờ hoàn thành Bước 03.</p>}
      {!data.can_sua && <p className="alert alert-info">Hồ sơ hiện chỉ được xem.</p>}
      {data.can_sua && data.da_tiep_nhan && <form className="b02-search" onSubmit={e=>{e.preventDefault();setQuery({search:search.trim(),page:1})}}><label htmlFor={`b02-search-${hoSoId}`}>Tìm trường hoặc chương trình</label><div><input id={`b02-search-${hoSoId}`} className="form-control" maxLength={255} value={search} disabled={disabled} onChange={e=>setSearch(e.target.value)} placeholder="Tên trường, mã hoặc tên chương trình"/><button className="btn btn-outline-primary" disabled={disabled}>Tìm chương trình</button></div></form>}
      {query && <div className="b02-catalog">{catalogError ? <p role="alert">{catalogError}</p> : !catalog ? <p role="status">Đang tìm chương trình…</p> : <>
        {!catalog.items.length && <p>Không có chương trình mới phù hợp. Các lựa chọn cũ nằm bên dưới.</p>}
        {catalog.items.some(p=>!p.lich_tuyen_sinh?.dang_nhan) && <p className="b02-catalog-note">Một số chương trình chưa mở hoặc chưa cập nhật đủ lịch. HP cần xác minh lịch trước khi nộp hồ sơ.</p>}{catalog.items.map(p=><article key={p.id}><div><ProgramIdentity program={p}/></div><button type="button" className="btn btn-outline-primary btn-sm" disabled={disabled || draft.some(r=>r.chuong_trinh_truong_id===p.id)} onClick={()=>add({id:`new-${p.id}`,chuong_trinh_truong_id:p.id,trang_thai_phe_duyet:'NHAP',chuong_trinh:{ten_chuong_trinh:p.ten_chuong_trinh,truong:{ten_truong:p.truong},he_du_hoc:{ma_he:p.he_du_hoc},thang_nhap_hoc:p.thang_nhap_hoc,nam_tuyen_sinh:p.nam_tuyen_sinh}})}>Thêm lựa chọn</button></article>)}
        {catalog.pagination.last_page>1 && <div className="b02-actions"><button type="button" disabled={query.page<=1} onClick={()=>setQuery({...query,page:query.page-1})}>Trước</button><span>Trang {query.page}/{catalog.pagination.last_page}</span><button type="button" disabled={query.page>=catalog.pagination.last_page} onClick={()=>setQuery({...query,page:query.page+1})}>Sau</button></div>}
      </>}</div>}
      {!draft.length ? <p className="b02-empty">Chưa chọn trường. Tìm chương trình hoặc đưa đăng ký cũ chưa nộp vào danh sách.</p> : <>{adminStageUI && <div className="hp-choice-columns" aria-hidden="true"><span>Ưu tiên</span><span>Trường</span><span>Hệ / Kỳ nhập học</span><span>Xét duyệt</span><span>Nộp hồ sơ</span><span>Thao tác</span></div>}<ol className="b02-list">{draft.map((r,index)=><li key={r.chuong_trinh_truong_id}>
        <span className="b02-rank" aria-label={`Thứ tự ${index+1}`}>{index+1}</span><div className="b02-school"><ProgramIdentity program={r.chuong_trinh}/><div className="b02-labels"><span className={`b02-status b02-${r.trang_thai_phe_duyet || 'NHAP'}`}>{dirty && r.thu_tu_uu_tien!==index+1 && !r.da_nop ? 'Thay đổi chưa lưu' : approval[r.trang_thai_phe_duyet] || 'Chưa xác nhận phê duyệt'}</span><span>{r.ket_thuc_theo_duoi_luc ? 'Đã ngừng theo đuổi' : r.da_nop ? trangThaiDangKy[r.trang_thai] : 'Chưa nộp hồ sơ'}</span></div>{r.phan_hoi_phe_duyet && <p className="b02-feedback">Phản hồi: {r.phan_hoi_phe_duyet}</p>}</div>
        <div className="b02-actions">{data.can_sua && !r.da_nop && !r.ket_thuc_theo_duoi_luc && <><button type="button" aria-label={`Đưa trường ${index+1} lên`} title={adminStageUI ? `Đưa trường ${index+1} lên` : undefined} disabled={disabled || index===0 || draft[index-1]?.da_nop} onClick={()=>move(index,-1)}>{adminStageUI ? <StageIcon name="up"/> : '↑'}</button><button type="button" aria-label={`Đưa trường ${index+1} xuống`} title={adminStageUI ? `Đưa trường ${index+1} xuống` : undefined} disabled={disabled || index===draft.length-1 || draft[index+1]?.da_nop} onClick={()=>move(index,1)}>{adminStageUI ? <StageIcon name="down"/> : '↓'}</button><button type="button" aria-label={adminStageUI ? 'Bỏ lựa chọn' : undefined} title={adminStageUI ? 'Bỏ lựa chọn trường này' : undefined} disabled={disabled || draft.slice(index+1).some(d=>d.da_nop)} onClick={()=>change(draft.filter(d=>d!==r))}>{adminStageUI ? <StageIcon name="trash"/> : 'Bỏ lựa chọn'}</button></>}
          {data.can_duyet && !dirty && r.trang_thai_phe_duyet==='CHO_DUYET' && <button type="button" className="btn btn-primary btn-sm" disabled={disabled} onClick={()=>{setReview(r.id);setFeedback('')}}>Xét duyệt</button>}
          {r.da_nop && <small>Đã nộp: khóa lựa chọn</small>}
        </div>
        {review===r.id && <form className="b02-review" onSubmit={e=>{e.preventDefault();perform('DUYET',{dang_ky_id:r.id,phan_hoi:feedback})}}><label>Phản hồi cho học viên<textarea className="form-control" maxLength={4000} value={feedback} disabled={disabled} onChange={e=>setFeedback(e.target.value)}/></label><div className="b02-actions"><button className="btn btn-primary" disabled={disabled}>Phê duyệt lựa chọn</button><button type="button" className="btn btn-outline-danger" disabled={disabled || !feedback.trim()} onClick={()=>perform('TU_CHOI',{dang_ky_id:r.id,phan_hoi:feedback})}>Từ chối</button><button type="button" className="btn btn-link" onClick={()=>setReview(null)}>Đóng</button></div></form>}
      </li>)}</ol></>}
      {data.can_sua && <>{needsReason && <label className="b02-reason">Lý do bỏ hoặc thay trường đã duyệt<textarea className="form-control" rows={2} maxLength={4000} value={reason} disabled={busy || blocked} onChange={e=>setReason(e.target.value)} placeholder="Giải thích thay đổi để lưu cùng lịch sử xét duyệt"/></label>}<div className="b02-actions b02-save"><button type="button" className="btn btn-primary" disabled={disabled || (!dirty && !needsReview)} onClick={()=>perform('LUU',{chuong_trinh_ids:draft.map(r=>r.chuong_trinh_truong_id)})}>Lưu danh sách</button>{(dirty || needsReview) && <small>Lựa chọn mới hoặc cần xét duyệt sẽ chuyển sang Chờ duyệt. Đổi thứ tự giữ nguyên phê duyệt.</small>}</div></>}
      {!!missing.length && <details className="b02-archive"><summary>Đăng ký khác và lịch sử ({missing.length})</summary>{missing.map(r=><article key={r.id}><div><ProgramIdentity program={r.chuong_trinh}/><small>{r.da_nop ? trangThaiDangKy[r.trang_thai] : approval[r.trang_thai_phe_duyet] || 'Đăng ký cũ — chưa xét duyệt'}</small></div>{!r.da_nop && r.trang_thai!=='RUT' && !r.ket_thuc_theo_duoi_luc && data.can_sua && <button type="button" disabled={disabled} onClick={()=>add(r)}>Đưa vào danh sách</button>}</article>)}</details>}
      <p className="b02-footnote">Trường đã duyệt được sử dụng tại Bước 04. Chỉ ghi nhận nộp thực tế sau khi Bước 03 hoàn thành hợp lệ.</p>
      <ChoiceHistory url={url} revision={data.phien_ban} rows={data.items} count={data.so_hoat_dong}/>
    </>}
  </section>
}
