import { useEffect, useRef, useState } from 'react'
import api from '../../api/client.js'
import { giayToApi } from './giayTo.js'
import { loiDangKy } from '../registrations/dangKyTruong.js'
import DocumentDrawer from './DocumentDrawer.jsx'
import ScanFilesInput from './ScanFilesInput.jsx'

import { canReview, canReceive, canUpload, copyNames, paperCopies } from './documentBatch.js'

export default function DocumentBatchActions({ hoSoId, docs, student, stale, onSaved, onClear, onBusy }) {
  const [mode, setMode] = useState(''), [common, setCommon] = useState('')
  const [draft, setDraft] = useState(() => Object.fromEntries(docs.map(doc => [doc.id, {
    action: 'DUYET', reason: '', count: doc.tiep_nhan?.so_ban_can_nop ?? '', guide: doc.tiep_nhan?.huong_dan_nop || '', files: [],
    valid: doc.tiep_nhan?.ban_giay_hop_le === true,
    copies: paperCopies(doc).length ? paperCopies(doc).map(copy => ({ ...copy, so_da_nhan: copy.so_da_nhan ?? 0 })) : [{ loai_ban: '', so_can_nop: null, so_da_nhan: doc.tiep_nhan?.so_ban_da_nhan ?? 0 }],
  }])))
  const [busy, setBusy] = useState(false), [blocked, setBlocked] = useState(false), [error, setError] = useState('')
  const pending = useRef(false)
  const reviewDocs = student ? [] : docs.filter(canReview)
  const receiveDocs = student ? [] : docs.filter(canReceive)
  const uploadDocs = student ? docs.filter(canUpload) : []
  const review = reviewDocs.length > 0, receive = receiveDocs.length > 0, upload = uploadDocs.length > 0
  const actionDocs = mode === 'receive' ? receiveDocs : mode === 'upload' ? uploadDocs : ['review', 'reject'].includes(mode) ? reviewDocs : []
  const disabled = busy || stale || blocked
  function patch(id, values) { setDraft(old => ({ ...old, [id]: { ...old[id], ...values } })) }
  function choose(next) { setMode(next); setError(''); if (next === 'reject') setDraft(old => Object.fromEntries(Object.entries(old).map(([id, row]) => [id, { ...row, action: 'TU_CHOI' }]))); else if(next === 'review') setDraft(old => Object.fromEntries(Object.entries(old).map(([id, row]) => [id, { ...row, action: 'DUYET' }]))); }
  async function save(event) {
    event.preventDefault(); if (pending.current || disabled || !actionDocs.length) return
    const base = giayToApi(hoSoId)
    let path, payload, method = 'patch'
    const revisions = actionDocs.map(doc => ({ id: doc.id, phien_ban_cap_nhat: doc.phien_ban_cap_nhat }))
    if (mode === 'upload') {
      const total = actionDocs.reduce((sum,doc) => sum + draft[doc.id].files.reduce((n,file) => n + file.size,0),0)
      if (actionDocs.some(doc => !draft[doc.id].files.length) || total > 20971520) { setError('Chọn file cho từng giấy tờ đã tick, tối đa 20 MB mỗi lượt. Có thể bỏ chọn giấy tờ chưa có file.'); return }
      payload = new FormData()
      actionDocs.forEach((doc,index) => { payload.append('items['+index+'][id]',doc.id); payload.append('items['+index+'][phien_ban_cap_nhat]',doc.phien_ban_cap_nhat); draft[doc.id].files.forEach(file => payload.append('items['+index+'][files][]',file)) })
      path = '/tai-scan-theo-lo'; method = 'post'
    } else if (mode === 'review' || mode === 'reject') {
      path = '/duyet-theo-lo'
      if (actionDocs.some(doc => draft[doc.id].action === 'TU_CHOI' && !(draft[doc.id].reason.trim() || common.trim()))) { setError('Nhập lý do chung hoặc lý do riêng cho từng giấy tờ cần bổ sung.'); return }
      payload = { items: actionDocs.map((doc,index) => { const row=draft[doc.id]; return { ...revisions[index], phien_ban_giay_to_id:doc.phien_ban_hien_tai.id,thao_tac:row.action,
        noi_dung:row.action==='TU_CHOI'?(row.reason.trim()||common.trim()):'File scan hợp lệ.',
        ...(row.action==='DUYET'&&doc.tiep_nhan?.so_ban_can_nop==null?{so_ban_can_nop:Number(row.count),huong_dan_nop:row.guide}:{}),
      } }) }
    } else if (mode === 'receive') {
      path='/nhan-ban-theo-lo'
      payload={items:actionDocs.map((doc,index)=>{const row=draft[doc.id];return {...revisions[index],ban_giay_hop_le:row.valid,
        ...(doc.tiep_nhan?.so_ban_can_nop==null?{so_ban_can_nop:Number(row.count)}:{}),
        ban_giay:row.copies.map(copy=>({...copy,so_da_nhan:Number(copy.so_da_nhan),so_can_nop:copy.so_can_nop==null||copy.so_can_nop===''?null:Number(copy.so_can_nop)}))}})}
    }
    else return
    pending.current=true;setBusy(true);onBusy(true);setError('')
    try {const {data}=await api[method](base+path,payload,{timeout:120000});onClear();onSaved(data.message)}
    catch(failure){setError(loiDangKy(failure));setBlocked(failure.response?.status!==422)}
    finally{pending.current=false;setBusy(false);onBusy(false)}
  }
  return <section className="b03-batch" aria-label="Thao tác giấy tờ đã chọn">
    <div className="b03-batch-heading"><strong>Đã chọn {docs.length} giấy tờ</strong><button type="button" className="btn btn-link btn-sm" disabled={busy} onClick={onClear}>Bỏ chọn</button></div>
    {(stale||blocked)&&<p role="alert" className="alert alert-warning">Dữ liệu đã thay đổi hoặc chưa xác định được kết quả. Tải lại giấy tờ trước khi thao tác tiếp.</p>}
    <div className="b03-batch-buttons">
      {review&&<><button type="button" className="btn btn-primary" disabled={disabled} onClick={()=>choose('review')}>Duyệt file hợp lệ</button><button type="button" className="btn btn-outline-primary" disabled={disabled} onClick={()=>choose('reject')}>Yêu cầu bổ sung file</button></>}
      {receive&&<button type="button" className="btn btn-primary" disabled={disabled} onClick={()=>choose('receive')}>Xác nhận nhận bản giấy</button>}
      {upload&&<button type="button" className="btn btn-primary" disabled={disabled} onClick={()=>choose('upload')}>Tải file đã chọn</button>}
      {!review&&!receive&&!upload&&<p>Không có giấy tờ đủ điều kiện cho thao tác theo lô. Giấy tờ đã đủ bản hợp lệ không cần tiếp nhận lại.</p>}
    </div>
    {!student&&!!docs.length&&<p>Duyệt scan: {reviewDocs.length}/{docs.length} giấy tờ · Tiếp nhận bản giấy: {receiveDocs.length}/{docs.length} giấy tờ. Mỗi thao tác chỉ áp dụng cho giấy tờ đủ điều kiện.</p>}
    {error&&<p className="alert alert-danger" role="alert">{error}</p>}
    {mode&&<DocumentDrawer title={mode==='receive'?'Tiếp nhận bản giấy':mode==='upload'?'Tải file scan':'Kiểm tra file scan'} compact sourceChanged={stale||blocked} onClose={()=>setMode('')} onReload={()=>{onClear();onSaved('')}}><BatchDialogBody busy={busy}><form onSubmit={save}><fieldset disabled={disabled || !actionDocs.length}>
      {['review','reject'].includes(mode)&&<><p>Kiểm tra từng file trước khi lưu. Có thể ghi nhận cả nhóm hợp lệ và nhóm cần bổ sung trong lượt này.</p><label>Lý do bổ sung chung<textarea className="form-control" maxLength={4000} value={common} onChange={e=>setCommon(e.target.value)}/></label></>}
      {mode==='receive'&&<p>Nhập <strong>tổng số bản HP đã nhận</strong> theo từng loại, bao gồm những lần trước. Chỉ xác nhận hợp lệ sau khi đối chiếu bản thực tế.</p>}
      {mode==='upload'&&<p>Chỉ gửi giấy tờ đã có. Có thể nộp phần còn thiếu trong ngày khác. Mỗi loại tối đa 20 file / 10 MB, cả lượt tối đa 20 MB.</p>}
      {actionDocs.length < docs.length&&<p role="status">Chỉ xử lý {actionDocs.length}/{docs.length} giấy tờ đã chọn; bỏ qua {docs.length-actionDocs.length} giấy tờ không phù hợp với thao tác này.</p>}
      {actionDocs.map(doc=>{const row=draft[doc.id],name=doc.loai_giay_to.ten_loai;return <article className="b03-batch-row" key={doc.id}><h4>{name}</h4>
        {['review','reject'].includes(mode)&&<><label>Kết quả · {name}<select aria-label={"Kết quả · "+name} className="form-select" value={row.action} onChange={e=>patch(doc.id,{action:e.target.value})}><option value="DUYET">Hợp lệ</option><option value="TU_CHOI">Cần bổ sung file</option></select></label>
          {row.action==='TU_CHOI'?<label>Lý do riêng · {name}<textarea className="form-control" maxLength={4000} placeholder="Để trống để dùng lý do chung" value={row.reason} onChange={e=>patch(doc.id,{reason:e.target.value})}/></label>:
            doc.tiep_nhan?.so_ban_can_nop==null?<><label>Số bản giấy cần nộp · {name}<input className="form-control" type="number" min="1" max="10000" required value={row.count} onChange={e=>patch(doc.id,{count:e.target.value})}/></label><label>Hướng dẫn nộp · {name}<textarea className="form-control" maxLength={4000} value={row.guide} onChange={e=>patch(doc.id,{guide:e.target.value})}/></label></>:<p>Giữ yêu cầu {doc.tiep_nhan.so_ban_can_nop} bản. {doc.tiep_nhan.huong_dan_nop}</p>}
        </>}
        {mode==='upload'&&<ScanFilesInput id={'batch-files-'+doc.id} files={row.files} onChange={files=>patch(doc.id,{files})} disabled={disabled}/>}
        {mode==='receive'&&<>
          {doc.tiep_nhan?.so_ban_can_nop==null?<label>Số bản yêu cầu · {name}<input className="form-control" type="number" min="1" max="10000" required value={row.count} onChange={e=>patch(doc.id,{count:e.target.value})}/></label>:<p>Yêu cầu {doc.tiep_nhan.so_ban_can_nop} bản · {doc.tiep_nhan.huong_dan_nop}</p>}
          {row.copies.map((copy,index)=><div className="b03-copy-row" key={index}>
            <label>Loại bản · {name} · {index+1}<select aria-label={"Loại bản · "+name+" · "+(index+1)} className="form-select" required value={copy.loai_ban} onChange={e=>patch(doc.id,{copies:row.copies.map((c,i)=>i===index?{...c,loai_ban:e.target.value}:c)})} disabled={Boolean(paperCopies(doc)[index])}><option value="">Chọn loại bản</option>{Object.entries(copyNames).map(([value,label])=><option key={value} value={value}>{label}</option>)}{copy.loai_ban&&!copyNames[copy.loai_ban]&&<option value={copy.loai_ban}>{copy.loai_ban}</option>}</select></label>
            <label>Tổng đã nhận · {name} · {index+1}<input className="form-control" type="number" required min={paperCopies(doc)[index]?.so_da_nhan??0} max="10000" value={copy.so_da_nhan} onChange={e=>patch(doc.id,{copies:row.copies.map((c,i)=>i===index?{...c,so_da_nhan:e.target.value}:c)})}/></label>
            {copy.so_can_nop!=null&&<small>Yêu cầu loại này: {copy.so_can_nop} bản</small>}
            {!paperCopies(doc)[index]&&row.copies.length>1&&<button type="button" className="btn btn-link btn-sm" onClick={()=>patch(doc.id,{copies:row.copies.filter((_,i)=>i!==index)})}>Bỏ loại bản · {index+1}</button>}
          </div>)}
          <button type="button" className="btn btn-link btn-sm" disabled={row.copies.length>=20} onClick={()=>patch(doc.id,{copies:[...row.copies,{loai_ban:'',so_can_nop:null,so_da_nhan:0}]})}>Thêm loại bản · {name}</button>
          <label className="b03-check-option"><input type="checkbox" checked={row.valid} onChange={e=>patch(doc.id,{valid:e.target.checked})}/> Bản giấy đã nhận hợp lệ · {name}</label>
        </>}
      </article>})}
      <button className="btn btn-primary b03-save-batch">{busy?'Đang lưu…':mode==='upload'?'Gửi '+actionDocs.length+' loại giấy tờ':'Lưu kết quả '+actionDocs.length+' giấy tờ'}</button>
    </fieldset></form></BatchDialogBody></DocumentDrawer>}
  </section>
}

function BatchDialogBody({ controls, busy, children }) {
  const setBusy=controls.setBusy
  useEffect(()=>{setBusy(busy)},[busy,setBusy])
  return <div className="b03-workspace b03-batch b03-batch-dialog">{children}</div>
}
