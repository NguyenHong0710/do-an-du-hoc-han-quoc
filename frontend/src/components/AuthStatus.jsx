import { useAuth } from './AuthContext.js'

export default function AuthStatus() {
  const { status, clearSession } = useAuth()
  return <section className="container text-center state-page" aria-live="polite">
    {status === 'loading' ? <><span className="spinner-border text-primary mb-3" aria-hidden="true" /><h1 className="h4">Đang xác nhận phiên đăng nhập…</h1></> : <>
      <p className="eyebrow">KẾT NỐI TẠM GIÁN ĐOẠN</p><h1 className="h3">Chưa thể xác nhận phiên đăng nhập</h1>
      <p className="text-muted">Kiểm tra kết nối và thử lại. Phiên đã lưu vẫn được giữ trên trình duyệt.</p>
      <button className="btn btn-primary me-2" onClick={() => window.location.reload()}>Thử lại</button>
      <button className="btn btn-outline-primary" onClick={clearSession}>Đăng nhập lại</button>
    </>}
  </section>
}
