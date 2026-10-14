export function GiayToPreview({ preview, onClose }) {
  if (!preview) return null
  return <div className="my-3"><div className="dk-actions mb-2"><strong>{preview.name}</strong><button type="button" className="btn btn-outline-secondary btn-sm" onClick={onClose}>Đóng xem file</button></div>
    {preview.mime === 'application/pdf' ? <><iframe title={`Xem ${preview.name}`} className="gt-preview" src={preview.url} sandbox="" /><p className="small text-muted">Nếu trình duyệt không hiển thị PDF, hãy dùng nút tải file.</p></> : <img className="gt-preview" src={preview.url} alt={preview.name} />}
  </div>
}
