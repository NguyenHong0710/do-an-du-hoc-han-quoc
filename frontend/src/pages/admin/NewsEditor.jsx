import { useEffect, useRef, useState } from 'react'
import { NEWS_FORMAT, readNews, newsHtml, nodesFromDom, imageReferences } from '../public/newsContent.js'
import './news-editor.css'
import { checkNewsImage } from './newsImage.js'
export default function NewsEditor({ initialBody, urls, onChange, onFiles, onBusy, disabled }) {
 const root=useRef(null),picker=useRef(null),range=useRef(null),pending=useRef({}),source=useRef(readNews(initialBody).source),initial=useRef(newsHtml(readNews(initialBody).content,urls))
 const [selected,setSelected]=useState(null),[imageError,setImageError]=useState(''),[imageBusy,setImageBusy]=useState(false)
 const replacing=useRef(null), selectedElement=useRef(null)
 useEffect(()=>{const uploads=pending.current;root.current.innerHTML=initial.current;return()=>Object.values(uploads).forEach(x=>URL.revokeObjectURL(x.url))},[])
 function remember(){const s=window.getSelection();if(s?.rangeCount && root.current.contains(s.anchorNode))range.current=s.getRangeAt(0).cloneRange()}
 function restore(){root.current.focus();const selection=window.getSelection();selection.removeAllRanges();if(range.current && root.current.contains(range.current.commonAncestorContainer))selection.addRange(range.current);else {const r=document.createRange();r.selectNodeContents(root.current);r.collapse(false);selection.addRange(r)}}
 function emit(){
   const doc={format:NEWS_FORMAT,content:nodesFromDom(root.current),...(source.current?{source:source.current}:{})}
   const refs=new Set(imageReferences(doc.content))
   onFiles(Object.fromEntries(Object.entries(pending.current).filter(([key])=>refs.has(key))))
   onChange(JSON.stringify(doc));remember()
 }
 function command(cmd,value){restore();document.execCommand(cmd,false,value);emit()}
 async function insert(files){
  if(!files.length)return;setImageError('');setImageBusy(true);onBusy?.(true)
  const beforeKeys=new Set(Object.keys(pending.current))
  try{
   if(files.length+imageReferences(nodesFromDom(root.current)).filter(p=>p.startsWith('tam-') && p!==replacing.current?.dataset.asset).length>19)throw new Error('Tối đa 19 ảnh nội dung mới mỗi lần lưu.')
   for(const file of files)await checkNewsImage(file)
   if(!root.current)return
   const newNodes=files.map(file=>{const path='tam-'+crypto.randomUUID().replaceAll('-',''),url=URL.createObjectURL(file);pending.current[path]={file,url};return {type:'image',path,alt:'',caption:''}})
   const allUrls={...urls,...Object.fromEntries(Object.entries(pending.current).map(([k,v])=>[k,v.url]))}
   // File validation temporarily locks the editable surface. Restore it before inserting DOM.
   root.current.contentEditable='true'
   if(replacing.current?.isConnected){
     const old=replacing.current;newNodes[0].alt=old.dataset.alt || '';newNodes[0].caption=old.dataset.caption || ''
     const t=document.createElement('template');t.innerHTML=newsHtml(newNodes,allUrls);old.replaceWith(t.content);setSelected(null)
   }else{restore();document.execCommand('insertHTML',false,newsHtml(newNodes,allUrls)+'<p><br></p>')}
   emit()
  }catch(e){setImageError(e.message);for(const key of Object.keys(pending.current))if(!beforeKeys.has(key)){URL.revokeObjectURL(pending.current[key].url);delete pending.current[key]}}
  finally{setImageBusy(false);onBusy?.(false);replacing.current=null;if(picker.current)picker.current.value=''}
 }
 function updateImage(key,value){
  if(!selectedElement.current?.isConnected)return
  selectedElement.current.dataset[key]=value
  if(key==='alt')selectedElement.current.querySelector('img').alt=value
  if(key==='caption'){let caption=selectedElement.current.querySelector('figcaption');if(!caption){caption=document.createElement('figcaption');selectedElement.current.append(caption)}caption.textContent=value}
  setSelected({...selected,[key]:value});emit()
 }
 function paste(e){
   e.preventDefault()
   const html=e.clipboardData.getData('text/html'),text=e.clipboardData.getData('text/plain')
   if(html){const doc=new DOMParser().parseFromString(html,'text/html');document.execCommand('insertHTML',false,newsHtml(nodesFromDom(doc.body,false)))}else document.execCommand('insertText',false,text)
   emit()
 }
 return <div className="hp-news-editor">
 <div className="hp-news-toolbar" role="toolbar" aria-label="Định dạng bài viết">
 {[
  ['Chữ đậm','bold',null],['Chữ nghiêng','italic',null],['Đoạn văn','formatBlock','p'],['Tiêu đề phụ H2','formatBlock','h2'],['Tiêu đề phụ H3','formatBlock','h3'],['Danh sách','insertUnorderedList',null],['Danh sách số','insertOrderedList',null],['Hoàn tác','undo',null],['Làm lại','redo',null]
 ].map(([label,cmd,value])=><button key={label} type="button" disabled={disabled || imageBusy} onMouseDown={e=>e.preventDefault()} onClick={()=>command(cmd,value)}>{label}</button>)}
 <button type="button" disabled={disabled || imageBusy} onMouseDown={e=>e.preventDefault()} onClick={()=>{remember();replacing.current=null;picker.current.multiple=true;picker.current.click()}}>Chèn ảnh</button>
 <input ref={picker} type="file" accept=".jpg,.jpeg,.png,.webp" multiple hidden aria-label="Chọn ảnh nội dung" onChange={e=>insert([...e.target.files])}/>
 </div>
 <p className="hp-news-editor-help">Đặt con trỏ rồi chọn Chèn ảnh. Bấm vào ảnh để thay, xóa hoặc thêm mô tả. JPG/PNG/WebP, tối đa 4 MB/ảnh; tổng ảnh mới mỗi lần lưu tối đa 12 MB.</p>
 {imageError && <p className="alert alert-danger" role="alert">{imageError}</p>}
 <div ref={root} id="post-content" role="textbox" aria-label="Nội dung *" aria-multiline="true" contentEditable={!disabled && !imageBusy} suppressContentEditableWarning className="hp-news-body hp-news-editable"
 onInput={emit} onKeyUp={remember} onMouseUp={remember} onBlur={remember} onPaste={paste} onDrop={e=>e.preventDefault()}
 onClick={e=>{const figure=e.target.closest('figure[data-asset]');selectedElement.current=figure;setSelected(figure?{alt:figure.dataset.alt || '',caption:figure.dataset.caption || ''}:null)}}/>
 {selected && <div className="hp-news-image-controls"><strong>Ảnh đang chọn</strong><label>Mô tả ảnh (alt)<input disabled={disabled || imageBusy} maxLength={1000} value={selected.alt} onChange={e=>updateImage('alt',e.target.value)}/></label><label>Chú thích dưới ảnh<input disabled={disabled || imageBusy} maxLength={1000} value={selected.caption} onChange={e=>updateImage('caption',e.target.value)}/></label><div><button type="button" disabled={disabled || imageBusy} onClick={()=>{replacing.current=selectedElement.current;picker.current.multiple=false;picker.current.click()}}>Thay ảnh</button> <button type="button" disabled={disabled || imageBusy} onClick={()=>{selectedElement.current.remove();setSelected(null);emit()}}>Xóa ảnh</button></div></div>}
 {imageBusy && <p role="status">Đang kiểm tra ảnh…</p>}
 </div>
}
