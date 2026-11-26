import { useAdminDocumentUI } from './DocumentPresentationContext.js'
import { useId, useRef, useState } from 'react'
import DocumentDetail from './DocumentDetail.jsx'
import { giayToApi } from './giayTo.js'
import { paperStatus, copyName } from './documentBatch.js'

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
      {tab==='paper'&&<section className={admin ? "hp-doc-paper" : undefined} aria-label="Thông tin bản giấy">{admin && <h3>Bản giấy & số lượng</h3>}<h3>{paperStatus(paper)}</h3><p><strong>Số lượng:</strong> {paper?.so_ban_da_nhan??0}/{paper?.so_ban_can_nop??'?'} bản</p>
        <p><strong>Xác nhận hợp lệ:</strong> {paper?.ban_giay_hop_le?'Đã xác nhận':'Chưa xác nhận'}</p>
        {paper?.xac_nhan_theo_tong&&<p className="text-muted small">Lần tiếp nhận trước xác nhận theo tổng số bản. Chi tiết loại bản bên dưới được giữ từ hồ sơ cũ.</p>}
        {!!paper?.ban_giay?.length&&<dl className="b03-paper-types">{paper.ban_giay.map(copy=><div key={copy.loai_ban}><dt>{copyName(copy.loai_ban)}</dt><dd>{copy.so_da_nhan??0}{copy.so_can_nop!=null?' / '+copy.so_can_nop:''} bản</dd></div>)}</dl>}
        {role!=='STUDENT'&&paper?.can_ra_soat_ban_cu&&<details><summary>Đối chiếu số bản cũ đã nhận</summary>{Array.isArray(paper.ban_cu)&&paper.ban_cu.some(copy=>copy&&typeof copy==='object'&&!Array.isArray(copy))?<ul>{paper.ban_cu.filter(copy=>copy&&typeof copy==='object'&&!Array.isArray(copy)).map((copy,index)=><li key={index}>{typeof copy.loai_ban==='string'&&copy.loai_ban.trim()?copy.loai_ban:'Chưa xác định loại bản'}: {copy.so_da_nhan??'Chưa xác nhận'}/{copy.so_can_nop??'?'} bản</li>)}</ul>:<p>Chưa có chi tiết bản giấy cũ để đối chiếu.</p>}</details>}
        {paper?.huong_dan_nop&&<p><strong>Hướng dẫn:</strong> {paper.huong_dan_nop}</p>}
        {role!=='STUDENT'&&selected.doc.ghi_chu&&<p><strong>Ghi chú:</strong> {selected.doc.ghi_chu}</p>}
      </section>}
      <div hidden={tab==='paper'}>{visited.some(value=>value!=='paper')&&<DocumentDetail base={giayToApi(hoSoId)+'/'+selected.doc.id} role={role} editable={false} allowManagerUpload={canManage} onUploaded={onUploaded} workflowReady={!!selected.doc.workflow} tab={tab==='paper'?'file':tab} loadHistory={visited.includes('history')} onSaved={onSaved} controls={controls}/>}</div>
    </div>
  </>
}
