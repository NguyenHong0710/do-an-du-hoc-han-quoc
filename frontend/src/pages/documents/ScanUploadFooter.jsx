import { createPortal } from 'react-dom'
export default function ScanUploadFooter({ target, form, disabled, busy, count, single = false, error }) {
  const content = <div className="scan-upload-footer">{error && <p className="text-danger" role="alert">{error}</p>}<div><span>{count} loại giấy tờ có file</span><button type="submit" form={form} className="btn btn-primary" disabled={disabled || !count}>{busy ? 'Đang lưu…' : single ? 'Tải lên' : 'Gửi '+count+' loại giấy tờ'}</button></div></div>
  return target ? createPortal(content,target) : content
}
