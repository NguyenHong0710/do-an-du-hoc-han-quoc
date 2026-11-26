import { useEffect, useRef, useState } from 'react'
import api from '../../api/client.js'
import DocumentIcon from '../documents/DocumentIcon.jsx'

export const contractKinds = { HP_GUI: 'Hợp đồng HP gửi', HOC_VIEN_KY: 'Hợp đồng học viên đã ký', HAI_BEN_KY: 'Hợp đồng hoàn chỉnh hai bên đã ký' }
export const contractDate = value => value ? new Date(value.includes('T') ? value : `${value.replace(' ', 'T')}Z`).toLocaleString('vi-VN') : '—'
export const contractVersions = (contract, kind) => (contract.teps || []).filter(item => item.loai === kind).sort((a, b) => b.phien_ban - a.phien_ban || b.id - a.id)
const previewType = file => {
  const mime = file.mime?.split(';')[0].toLowerCase()
  if (mime && mime !== 'application/octet-stream') return ['application/pdf', 'image/jpeg', 'image/png'].includes(mime) ? mime : null
  return { pdf: 'application/pdf', jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png' }[file.name.split('.').pop().toLowerCase()]
}

export function ContractDocuments({ contract, versions = 'latest', download, onPreview }) {
  return <div className="hp-contract-document-list">{Object.entries(contractKinds).map(([kind, label]) => {
    const all = contractVersions(contract, kind)
    const selected = versions === 'old' ? all.slice(1) : versions === 'all' ? all : all.slice(0, 1)
    if (versions === 'old' && !selected.length) return null
    return <section key={kind} className={`hp-contract-document-row${kind === 'HAI_BEN_KY' ? ' is-signed' : ''}`} aria-label={label}>
      <span className="hp-contract-document-icon"><DocumentIcon name="document"/></span>
      <div className="hp-contract-document-body"><h4>{label}</h4>
        {!selected.length ? <p className="hp-contract-document-empty">Chưa có bản được công bố.</p> : <ul>{selected.flatMap(version => version.files.map((file, index) => <li key={`${version.id}-${index}`}>
          <div className="hp-contract-file-meta"><span>{file.name}</span><small>Phiên bản {version.phien_ban} · {contractDate(version.created_at)}</small></div>
          <div className="hp-contract-file-actions">
            {previewType(file) && <button type="button" className="btn btn-outline-primary" aria-label={`Xem trước ${file.name}`} onClick={() => onPreview({ contract, version, index, file })}><DocumentIcon name="eye"/>Xem trước</button>}
            <button type="button" className="btn btn-outline-primary" aria-label={`Tải ${file.name}`} onClick={() => download(contract, version, index, file.name)}>Tải xuống</button>
          </div>
        </li>))}</ul>}
      </div>
    </section>
  })}</div>
}

export function ContractFilePreview({ base, selection, onClose, download }) {
  const dialog = useRef(null)
  const [source, setSource] = useState(null)
  const [error, setError] = useState('')
  const { contract, version, index, file } = selection
  useEffect(() => {
    const element = dialog.current, opener = document.activeElement, overflow = document.body.style.overflow
    const controller = new AbortController()
    let objectUrl
    element.showModal(); document.body.style.overflow = 'hidden'
    api.get(`${base}/${contract.id}/tep/${version.id}/${index}`, { responseType: 'blob', signal: controller.signal }).then(response => {
      if (controller.signal.aborted) return
      const type = previewType({ name: file.name, mime: response.data.type || file.mime })
      if (!type) { setError('Định dạng này không hỗ trợ xem trước. Vui lòng tải xuống để xem.'); return }
      objectUrl = URL.createObjectURL(new Blob([response.data], { type }))
      setSource({ url: objectUrl, type })
    }).catch(() => { if (!controller.signal.aborted) setError('Không xem được file. Vui lòng kiểm tra quyền truy cập hoặc thử tải xuống.') })
    return () => { controller.abort(); if (objectUrl) URL.revokeObjectURL(objectUrl); element.close(); document.body.style.overflow = overflow; if (opener?.isConnected) opener.focus() }
  }, [base, contract.id, version.id, index, file.name, file.mime])
  return <dialog ref={dialog} className="hp-contract-preview" aria-labelledby="hp-contract-preview-title" onCancel={event => { event.preventDefault(); onClose() }}>
    <header><div><h3 id="hp-contract-preview-title">Xem trước hợp đồng</h3><p>{file.name}</p></div><button type="button" className="btn btn-outline-primary" onClick={onClose}>Đóng</button></header>
    {error ? <p role="alert">{error}</p> : !source ? <p role="status">Đang tải bản xem trước…</p> : source.type === 'application/pdf' ? <iframe title={file.name} src={source.url}/> : <img alt={file.name} src={source.url}/>}
    <footer><button type="button" className="btn btn-primary" onClick={() => download(contract, version, index, file.name)}>Tải xuống</button></footer>
  </dialog>
}
