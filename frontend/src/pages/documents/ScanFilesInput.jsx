import { useEffect, useRef, useState } from 'react'
import DocumentIcon from './DocumentIcon.jsx'
import './scan-upload.css'

export function ScanUploadGuide({ batch = false }) {
  return <p className="scan-upload-guide">JPG/JPEG, PNG hoặc PDF · Mỗi loại tối đa 20 file, tổng 10 MB{batch ? '; mỗi lượt tối đa 20 MB' : ''}. Thứ tự file là thứ tự trang scan.</p>
}
export default function ScanFilesInput({ files, onChange, id, disabled, label = 'Chọn file scan', showGuide = true }) {
  const [error, setError] = useState(''), [dragging, setDragging] = useState(false)
  const input = useRef(null)
  function add(incoming) {
    if (disabled) return
    const next = [...files, ...Array.from(incoming || [])]
    if (next.length > 20 || next.reduce((n, file) => n + file.size, 0) > 10485760) { setError('Chọn tối đa 20 file, tổng dung lượng không quá 10 MB.'); return }
    setError(''); onChange(next)
  }
  function move(index, offset) {
    const next = [...files]; [next[index], next[index + offset]] = [next[index + offset], next[index]]; onChange(next)
  }
  return <div className="scan-input">
    {showGuide && <ScanUploadGuide/>}
    <div className={'scan-dropzone' + (dragging ? ' is-dragging' : '')} onDragOver={event=>{event.preventDefault();if(!disabled)setDragging(true)}} onDragLeave={()=>setDragging(false)} onDrop={event=>{event.preventDefault();setDragging(false);add(event.dataTransfer.files)}}>
      <DocumentIcon name="scan"/><span className="scan-drop-label">Kéo thả file vào đây</span>
      <button type="button" className="btn btn-outline-primary scan-choose" disabled={disabled} onClick={()=>input.current?.click()}>Chọn file</button>
      <input ref={input} id={id} aria-label={label} type="file" className="visually-hidden" multiple accept=".jpg,.jpeg,.png,.pdf" disabled={disabled} onChange={event=>{add(event.target.files);event.target.value=''}}/>
    </div>
    {!!files.length && <ol className="scan-files">{files.map((file, i) => <li key={i}>
      <ScanPreview file={file}/><span className="scan-file-meta"><span className="scan-file-name">Trang {i+1} · {file.name}</span><small>{file.size>=1048576?(file.size/1048576).toLocaleString('vi-VN',{maximumFractionDigits:2})+' MB':(file.size/1024).toLocaleString('vi-VN',{maximumFractionDigits:1})+' KB'}</small></span>
      <div className="scan-file-actions"><button type="button" className="btn btn-sm btn-outline-secondary" disabled={disabled || i === 0} onClick={() => move(i, -1)} aria-label={`Đưa trang ${i + 1} lên`}>↑</button>
        <button type="button" className="btn btn-sm btn-outline-secondary" disabled={disabled || i === files.length - 1} onClick={() => move(i, 1)} aria-label={`Đưa trang ${i + 1} xuống`}>↓</button>
        <button type="button" className="btn btn-sm btn-outline-danger" disabled={disabled} aria-label={`Bỏ trang ${i + 1}`} title="Xóa file đã chọn" onClick={() => {setError('');onChange(files.filter((_, index) => index !== i))}}>×</button></div>
    </li>)}</ol>}
    {error && <p className="text-danger" role="alert">{error}</p>}
  </div>
}
function ScanPreview({ file }) {
  const [url, setUrl] = useState('')
  useEffect(() => { const next = URL.createObjectURL(file);
    // oxlint-disable-next-line react/set-state-in-effect -- Object URL lifecycle follows the selected local file.
    setUrl(next); return () => URL.revokeObjectURL(next) }, [file])
  return file.type.startsWith('image/') ? <img src={url || undefined} alt="Trang đã chọn" className="scan-thumbnail" /> : <span className="scan-file-icon"><DocumentIcon/></span>
}
