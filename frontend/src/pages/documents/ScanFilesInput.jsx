import { useEffect, useState } from 'react'

export default function ScanFilesInput({ files, onChange, id, disabled }) {
  const [error, setError] = useState('')
  function add(event) {
    const next = [...files, ...Array.from(event.target.files || [])]
    event.target.value = ''
    if (next.length > 20 || next.reduce((n, file) => n + file.size, 0) > 10485760) { setError('Chọn tối đa 20 file, tổng dung lượng không quá 10 MB.'); return }
    setError(''); onChange(next)
  }
  function move(index, offset) {
    const next = [...files]; [next[index], next[index + offset]] = [next[index + offset], next[index]]; onChange(next)
  }
  return <>
    <label htmlFor={id}>JPG/JPEG, PNG hoặc PDF · tối đa 10 MB</label>
    <input id={id} type="file" className="form-control" multiple accept=".jpg,.jpeg,.png,.pdf" disabled={disabled} onChange={add} />
    <p className="small text-muted">Có thể chọn thêm file. Thứ tự dưới đây là thứ tự các trang trong bộ scan; tối đa 20 file, tổng 10 MB.</p>
    <ol className="scan-files">{files.map((file, i) => <li key={i}>
      <ScanPreview file={file} /><span>Trang {i + 1} · {file.name}</span>
      <div className="dk-actions"><button type="button" className="btn btn-sm btn-outline-secondary" disabled={disabled || i === 0} onClick={() => move(i, -1)} aria-label={`Đưa trang ${i + 1} lên`}>↑</button>
        <button type="button" className="btn btn-sm btn-outline-secondary" disabled={disabled || i === files.length - 1} onClick={() => move(i, 1)} aria-label={`Đưa trang ${i + 1} xuống`}>↓</button>
        <button type="button" className="btn btn-sm btn-outline-danger" disabled={disabled} onClick={() => onChange(files.filter((_, index) => index !== i))}>Bỏ trang {i + 1}</button></div>
    </li>)}</ol>
    {error && <p role="alert">{error}</p>}
  </>
}
function ScanPreview({ file }) {
  const [url, setUrl] = useState('')
  useEffect(() => { const next = URL.createObjectURL(file);
    // oxlint-disable-next-line react/set-state-in-effect -- Object URL lifecycle follows the selected local file.
    setUrl(next); return () => URL.revokeObjectURL(next) }, [file])
  return file.type.startsWith('image/') ? <img src={url || undefined} alt="Trang đã chọn" className="scan-thumbnail" /> : <span>PDF</span>
}
