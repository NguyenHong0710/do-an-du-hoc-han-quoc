import { useAdminDocumentUI } from './DocumentPresentationContext.js'
import { useId, useRef, useState } from 'react'
import DocumentDetail from './DocumentDetail.jsx'
import { giayToApi } from './giayTo.js'
import { paperStatus } from './documentBatch.js'

export default function DocumentWorkspace({ hoSoId, selected, role, canManage, onSaved, onUploaded, controls }) {
  const admin = useAdminDocumentUI()
  const [tab,setTab]=useState(selected.tab==='paper'?'paper':'file'),[visited,setVisited]=useState([selected.tab==='paper'?'paper':'file'])
  const id=useId(),tabsRef=useRef(null),paper=selected.doc.tiep_nhan||selected.doc.workflow
  const tabs=[['file','File'],['paper','Bản giấy'],['history','Lịch sử']]
  function navigate(next){setTab(next);setVisited(old=>old.includes(next)?old:[...old,next])}
  return <>
    {admin && <div className="hp-doc-detail-overview"><span className={'b03-badge b03-tone-' + (selected.doc.workflow?.hoan_thanh ? 'done' : 'muted')}>{selected.doc.workflow?.hoan_thanh ? 'Hoàn thành xử lý' : selected.doc.yeu_cau_nop ? 'Đang theo dõi giấy tờ' : 'Không yêu cầu nộp'}</span>{!!selected.doc.workflow?.thieu?.length && <details><summary>Điều kiện xử lý còn thiếu</summary><ul>{selected.doc.workflow.thieu.map((reason, index) => <li key={index}>{reason}</li>)}</ul></details>}</div>}
    <div ref={tabsRef} className="b03-drawer-tabs" role="tablist" aria-label="Chi tiết giấy tờ" onKeyDown={event=>{const current=tabs.findIndex(([key])=>key===tab),next=event.key==='ArrowRight'?(current+1)%3:event.key==='ArrowLeft'?(current+2)%3:event.key==='Home'?0:event.key==='End'?2:null;if(next!==null){event.preventDefault();navigate(tabs[next][0]);tabsRef.current.children[next]?.focus()}}}>{tabs.map(([key,label])=><button type="button" key={key} id={id+'-'+key} role="tab" tabIndex={tab===key?0:-1} aria-selected={tab===key} aria-controls={id+'-panel'} onClick={()=>navigate(key)}>{label}</button>)}</div>
    <div role="tabpanel" id={id+'-panel'} aria-labelledby={id+'-'+tab}>
      {tab==='paper'&&<section className={admin ? "hp-doc-paper" : undefined} aria-label="Thông tin bản giấy"><div className="hp-paper-summary"><div><span>Số lượng đã nhận</span><strong>{paper?.so_ban_da_nhan??0}<small> / {paper?.so_ban_can_nop??'?'} bản</small></strong></div><span className={'b03-badge ' + (paper?.du_ban && paper?.ban_giay_hop_le ? 'b03-tone-done' : 'b03-tone-muted')}>{paperStatus(paper)}</span></div>
        <p><strong>Xác nhận hợp lệ:</strong> {paper?.ban_giay_hop_le?'Đã xác nhận':'Chưa xác nhận'}</p>
        {paper?.huong_dan_nop&&<p><strong>Hướng dẫn:</strong> {paper.huong_dan_nop}</p>}
        {role!=='STUDENT'&&selected.doc.ghi_chu&&<p><strong>Ghi chú:</strong> {selected.doc.ghi_chu}</p>}
      </section>}
      <div hidden={tab==='paper'}>{visited.some(value=>value!=='paper')&&<DocumentDetail base={giayToApi(hoSoId)+'/'+selected.doc.id} role={role} editable={false} allowManagerUpload={canManage} onUploaded={onUploaded} workflowReady={!!selected.doc.workflow} tab={tab} loadHistory={visited.includes('history')} onSaved={onSaved} controls={controls}/>}</div>
    </div>
  </>
}
