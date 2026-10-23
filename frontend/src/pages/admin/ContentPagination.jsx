export default function ContentPagination({ pagination, page, disabled, onChange }) {
  if (!pagination || pagination.last_page <= 1) return null
  return <nav className="d-flex flex-wrap align-items-center justify-content-center gap-3 mt-4" aria-label="Phân trang nội dung">
    <button className="btn btn-outline-primary btn-sm" type="button" disabled={disabled || page <= 1} onClick={() => onChange(page - 1)}>Trang trước</button>
    <span>Trang {page} / {pagination.last_page}</span>
    <button className="btn btn-outline-primary btn-sm" type="button" disabled={disabled || page >= pagination.last_page} onClick={() => onChange(page + 1)}>Trang sau</button>
  </nav>
}
