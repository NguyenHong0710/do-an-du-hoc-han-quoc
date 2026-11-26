import { useEffect, useRef, useState } from 'react'
import api from '../../api/client.js'
import NewsEditor from './NewsEditor.jsx'
import { checkNewsImage } from './newsImage.js'
import { readNews, newsText, imageReferences } from '../public/newsContent.js'
const empty={tieu_de:'',noi_dung:''}
export default function NewsForm({post,onSaved,onCancel,onDirty}){
 const [values,setValues]=useState(()=>({...empty,...post}))
 const [imageBusy,setImageBusy]=useState(false),[coverBusy,setCoverBusy]=useState(false),[dirty,setDirty]=useState(false)
 const [error,setError]=useState(''),[errors,setErrors]=useState({}),[busy,setBusy]=useState(false)
 const [cover,setCover]=useState(null),[coverUrl,setCoverUrl]=useState(post?.anh_dai_dien_url || ''),[removeCover,setRemoveCover]=useState(false),[files,setFiles]=useState({})
 const title=useRef(null),coverPicker=useRef(null),objectUrl=useRef(null),picking=useRef(0)
 useEffect(()=>{const request=picking,url=objectUrl;title.current?.focus();return()=>{request.current++;if(url.current)URL.revokeObjectURL(url.current)}},[])
 useEffect(()=>{onDirty?.(dirty)},[dirty,onDirty])
 useEffect(()=>{if(!dirty)return;const guard=e=>{e.preventDefault();e.returnValue=''};window.addEventListener('beforeunload',guard);return()=>window.removeEventListener('beforeunload',guard)},[dirty])
 function cancel(){onCancel()}
 function change(e){setDirty(true);setValues(v=>({...v,[e.target.name]:e.target.value}))}
 async function chooseCover(file){if(!file)return;const request=++picking.current;setCoverBusy(true);try{await checkNewsImage(file);if(request!==picking.current)return;if(objectUrl.current)URL.revokeObjectURL(objectUrl.current);objectUrl.current=URL.createObjectURL(file);setDirty(true);setCover(file);setCoverUrl(objectUrl.current);setRemoveCover(false);setError('')}catch(e){setError(e.message)}finally{if(request===picking.current)setCoverBusy(false);if(coverPicker.current)coverPicker.current.value=''}}
 function clearCover(){setDirty(true);setCoverBusy(false);picking.current++;if(objectUrl.current)URL.revokeObjectURL(objectUrl.current);objectUrl.current=null;setCover(null);setCoverUrl('');setRemoveCover(true)}
 async function submit(e){
  e.preventDefault();if(imageBusy || coverBusy || busy)return;setError('');setErrors({})
  if(!newsText(values.noi_dung).trim() && !imageReferences(readNews(values.noi_dung).content).length){setError('Vui lòng nhập nội dung bài viết.');return}
  const total=Object.values(files).reduce((sum,item)=>sum+item.file.size,cover?.size || 0)
  if(total>12*1024*1024){setError('Tổng ảnh mới mỗi lần lưu tối đa 12 MB. Hãy lưu thành nhiều lần.');return}
  setBusy(true)
  try{
   const payload={tieu_de:values.tieu_de.trim(),noi_dung:values.noi_dung,trang_thai:e.nativeEvent.submitter?.value || 'NHAP',xoa_anh:removeCover}
   let response
   if(cover || Object.keys(files).length){
    const form=new FormData();for(const [k,v] of Object.entries(payload))form.append(k,typeof v==='boolean' ? (v?'1':'0') : v??'')
    if(post)form.append('_method','PUT')
    if(cover)form.append('tep_dai_dien',cover)
    for(const [key,item]of Object.entries(files))form.append('tep_anh['+key+']',item.file)
    response=await api.post('/noi-dung/tin-tuc'+(post?'/'+post.id:''),form,{timeout:60000})
   }else response=post ? await api.put('/noi-dung/tin-tuc/'+post.id,payload):await api.post('/noi-dung/tin-tuc',payload)
   onSaved(response.data.message)
  }catch(e){setErrors(e.response?.data?.errors || {});setError(e.response?.data?.message || 'Không lưu được bài viết. Nội dung đang soạn vẫn được giữ lại.')}finally{setBusy(false)}
 }
 const fieldError=n=>errors[n] && <div className="invalid-feedback d-block">{errors[n][0]}</div>
 return <form className="school-editor hp-news-admin mb-4" onSubmit={submit}><h2>{post?'Sửa bài viết':'Thêm bài viết'}</h2>
 {error && <div className="alert alert-danger" role="alert">{error}{Object.entries(errors).map(([key,messages])=><div key={key}>{messages.join(' ')}</div>)}</div>}
 <fieldset disabled={busy}><div className="row g-3">
 <div className="col-12"><label className="form-label" htmlFor="post-title">Tiêu đề *</label><input ref={title} id="post-title" className="form-control" name="tieu_de" value={values.tieu_de} onChange={change} maxLength={255} required/>{fieldError('tieu_de')}</div>
 <div className="col-12"><label className="form-label" htmlFor="post-cover">Ảnh đại diện</label><input ref={coverPicker} id="post-cover" type="file" className="form-control" accept=".jpg,.jpeg,.png,.webp" onChange={e=>chooseCover(e.target.files[0])}/><p className="form-text">JPG/PNG/WebP, tối đa 4 MB; mỗi chiều tối đa 6000 px.</p>{coverUrl && <div className="hp-news-cover-editor"><img src={coverUrl} alt="Ảnh đại diện đang chọn"/><button type="button" className="btn btn-outline-danger btn-sm" onClick={clearCover}>Xóa ảnh đại diện</button></div>}</div>
 <div className="col-12"><label className="form-label" htmlFor="post-content">Nội dung bài viết *</label><NewsEditor initialBody={post?.noi_dung || ''} urls={post?.anh_noi_dung_urls || {}} onChange={body=>{setDirty(true);setValues(v=>({...v,noi_dung:body}))}} onFiles={setFiles} onBusy={setImageBusy} disabled={busy}/>{fieldError('noi_dung')}</div>
 </div><div className="hp-news-actions"><button className="btn btn-outline-primary" type="submit" value="NHAP" disabled={imageBusy || coverBusy}>Lưu nháp</button><button className="btn btn-primary" type="submit" value="CONG_KHAI" disabled={imageBusy || coverBusy}>{busy?'Đang lưu…':'Đăng bài'}</button><button className="btn btn-outline-secondary" type="button" onClick={cancel}>Hủy</button></div></fieldset>
 </form>
}
