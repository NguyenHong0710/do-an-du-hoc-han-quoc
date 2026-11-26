import { useAdminDocumentUI } from './DocumentPresentationContext.js'
import { useId, useState } from 'react'
import DocumentIcon from './DocumentIcon.jsx'
import { filterDocuments } from './buoc03View.js'
import { translationStatus } from './translation.js'
import DocumentChecklist from './DocumentChecklist.jsx'
import DocumentBatchActions from './DocumentBatchActions.jsx'
import { canReview, canReceive, canUpload, paperStatus } from './documentBatch.js'

const scanLabels = { NOT_SUBMITTED:'Chưa tải file',SUBMITTED:'Chờ HP kiểm tra',PROCESSING:'Chờ HP kiểm tra',NEEDS_SUPPLEMENT:'Cần bổ sung file',COMPLETED:'Hợp lệ',NOT_REQUIRED:'Không yêu cầu' }
function overall(doc) {
  if(doc.yeu_cau_nop!==true)return 'Không áp dụng'
  if(doc.workflow?.hoan_thanh)return 'Hoàn thành'
  if(doc.workflow?.can_dich_thuat||doc.workflow?.can_cong_chung) {
    const state=translationStatus(doc.workflow)
    if(state==='Hoàn thành')return doc.workflow?.thuoc_bo_tem?'Chờ công đoạn tem':'Hoàn thành xử lý'
    return state||'Chờ đủ điều kiện'
  }
  return doc.tiep_nhan?.scan_da_duyet&&doc.tiep_nhan?.du_ban&&doc.tiep_nhan?.ban_giay_hop_le?'Chờ công đoạn tiếp theo':'Chờ đủ điều kiện'
}
export default function DocumentList({ hoSoId, items, student, editable, canManage, checklistReady, signature, sourceBlocked = false, onSaved, onOpen }) {
  const admin = useAdminDocumentUI()
  const [search,setSearch]=useState(''),[filter,setFilter]=useState('ALL'),[chosen,setChosen]=useState({}),[busy,setBusy]=useState(false)
  const id=useId(),source=student?items.filter(doc=>doc.yeu_cau_nop===true):items
  const filtered=source.filter(doc=>filter==='REQUIRED'?doc.yeu_cau_nop===true:filter==='UNKNOWN'?doc.yeu_cau_nop!==true:true)
  const visible=filterDocuments(filtered,search,['REQUIRED','UNKNOWN'].includes(filter)?'ALL':filter,student)
  const selectable=doc=>editable&&doc.yeu_cau_nop===true&&(student?canUpload(doc):canManage&&(canReview(doc)||canReceive(doc)))
  const picked=items.filter(doc=>Object.hasOwn(chosen,doc.id)),stale=sourceBlocked||picked.length!==Object.keys(chosen).length||picked.some(doc=>chosen[doc.id]!==doc.phien_ban_cap_nhat||!selectable(doc))
  function select(doc,checked){setChosen(old=>{const next={...old};if(checked)next[doc.id]=doc.phien_ban_cap_nhat;else delete next[doc.id];return next})}
  const eligible=visible.filter(selectable)
  return <section className="b03-documents" aria-label="Danh sách giấy tờ">
    {!admin && <div className="b03-section-heading"><h3>{student?'Giấy tờ cần chuẩn bị':'Danh sách giấy tờ'}</h3><span className="b03-muted">{source.filter(doc=>doc.yeu_cau_nop).length} loại được yêu cầu</span></div>}
    {student&&<p>Chọn những giấy tờ đã có để gửi trước. Bạn có thể bổ sung phần còn thiếu trong những lần tiếp theo.</p>}
    <DocumentChecklist hoSoId={hoSoId} items={items} enabled={canManage&&checklistReady&&!busy&&!picked.length} signature={signature} onSaved={onSaved}>
      {selection=><>
        <div className="b03-filters"><label htmlFor={id+'-search'}>Tìm giấy tờ<input id={id+'-search'} className="form-control" type="search" placeholder="Tên giấy tờ…" value={search} onChange={e=>setSearch(e.target.value)}/></label>
          <label htmlFor={id+'-filter'}>Lọc danh sách<select id={id+'-filter'} className="form-select" value={filter} onChange={e=>setFilter(e.target.value)}><option value="ALL">Tất cả</option>{!student&&<><option value="REQUIRED">Trong danh sách</option><option value="UNKNOWN">Chưa chọn</option></>}<option value="WAITING">Chờ HP kiểm tra</option><option value="NEEDS_SUPPLEMENT">Cần bổ sung file</option><option value="NOT_SUBMITTED">Chưa tải file</option><option value="COMPLETED">Scan hợp lệ</option>{!student&&<><option value="PAPER">Bản giấy chưa đủ</option><option value="STAMP">Giấy tờ xin tem</option></>}</select></label>
          <button type="button" className="btn btn-outline-secondary" onClick={()=>{setSearch('');setFilter('ALL')}}>Xóa lọc</button></div>
        <p className="b03-result-count" role="status">Hiển thị {visible.length}/{source.length} giấy tờ</p>
        {selection.editing?<div className="b03-selection-list">{items.map(doc=><label key={doc.id} className="b03-check-option"><input type="checkbox" aria-label={'Chọn '+doc.loai_giay_to.ten_loai} checked={selection.row(doc.id).yeu_cau_nop} disabled={selection.disabled} onChange={e=>selection.patch(doc.id,{yeu_cau_nop:e.target.checked})}/>{doc.loai_giay_to.ten_loai}</label>)}</div>:<>
          {!!picked.length&&<DocumentBatchActions key={picked.map(doc=>doc.id).join('-')} hoSoId={hoSoId} docs={picked} student={student} stale={stale} onClear={()=>setChosen({})} onBusy={setBusy} onSaved={onSaved}/>}
          {!visible.length?<p className="b03-empty">{source.length?'Không có giấy tờ phù hợp.':'HP chưa lưu danh sách giấy tờ cần chuẩn bị.'}</p>:<table className="b03-document-table b03-unified-table"><caption className="visually-hidden">Danh sách file scan, bản giấy và tiến độ xử lý</caption><colgroup>{editable&&<col style={{width:44}}/>}<col style={{width:"19%"}}/><col style={{width:"17%"}}/><col style={{width:"24%"}}/><col style={{width:"21%"}}/><col/></colgroup><thead><tr>
            {editable&&<th className="b03-select-cell"><input type="checkbox" ref={element => { if (element && admin) element.indeterminate = eligible.some(doc => Object.hasOwn(chosen,doc.id)) && !eligible.every(doc => Object.hasOwn(chosen,doc.id)) }} aria-label="Chọn tất cả giấy tờ có thể thao tác đang hiển thị" disabled={busy||!eligible.length} checked={!!eligible.length&&eligible.every(doc=>Object.hasOwn(chosen,doc.id))} onChange={e=>setChosen(old=>{const next={...old};for(const doc of eligible){if(e.target.checked)next[doc.id]=doc.phien_ban_cap_nhat;else delete next[doc.id]}return next})}/></th>}
            <th>Giấy tờ</th><th>File scan</th><th>Bản giấy</th><th>Tiến độ xử lý</th><th>{admin ? 'Thao tác' : 'Chi tiết'}</th></tr></thead><tbody>{visible.map(doc=>{const intake=doc.tiep_nhan,selected=doc.yeu_cau_nop===true,paperDone=intake?.du_ban&&intake.ban_giay_hop_le;return <tr key={doc.id} data-document-id={doc.id} className={Object.hasOwn(chosen,doc.id)?'b03-row-selected':''}>
              {editable&&<td className="b03-select-cell"><input type="checkbox" title={admin && !selectable(doc) ? !doc.yeu_cau_nop ? 'Giấy tờ chưa được yêu cầu nộp.' : !canManage ? 'Không có quyền cập nhật trong trạng thái hồ sơ hiện tại.' : 'Chưa có scan cần duyệt hoặc bản giấy cần tiếp nhận.' : undefined} aria-label={'Chọn xử lý '+doc.loai_giay_to.ten_loai} disabled={busy||!selectable(doc)} checked={Object.hasOwn(chosen,doc.id)} onChange={e=>select(doc,e.target.checked)}/></td>}
              <td><strong>{doc.loai_giay_to.ten_loai}</strong>{!selected&&<small>Không yêu cầu</small>}</td>
              <td data-label="File scan"><span className={'b03-badge b03-tone-'+(!selected?'muted':intake?.scan_da_duyet?'done':doc.trang_thai==='NEEDS_SUPPLEMENT'?'missing':admin&&['SUBMITTED','PROCESSING'].includes(doc.trang_thai)?'waiting':'muted')}>{scanLabels[doc.trang_thai]||'Chưa xác định'}</span></td>
              <td data-label="Bản giấy"><span className={'b03-badge b03-tone-'+(paperDone?'done':admin&&selected&&intake?.so_ban_da_nhan>0?'waiting':'muted')}>{selected?paperStatus(intake):'Không yêu cầu'}</span></td>
              <td data-label="Tiến độ xử lý"><span className={'b03-badge b03-tone-'+(doc.workflow?.hoan_thanh?'done':admin&&translationStatus(doc.workflow)==='Đang xử lý'?'waiting':'muted')}>{overall(doc)}</span></td>
              <td><button type="button" className="btn btn-outline-primary btn-sm" disabled={busy} aria-label={'Mở '+doc.loai_giay_to.ten_loai} onClick={()=>onOpen(doc,'file')}>{admin ? <><DocumentIcon name="eye"/>Chi tiết</> : 'Xem chi tiết'}</button></td>
            </tr>})}</tbody></table>}
        </>}
      </>}
    </DocumentChecklist>
  </section>
}
