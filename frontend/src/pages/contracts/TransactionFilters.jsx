export default function TransactionFilters({ onApply }) {
  return <form className="hp-contract-form" onSubmit={e => { e.preventDefault(); onApply(Object.fromEntries(new FormData(e.currentTarget))) }}>
    <label>Tìm mã thanh toán, SePay ID, tham chiếu<input name="q" className="form-control" maxLength={120} /></label>
    <label>Trạng thái giao dịch<select name="state" className="form-select"><option value="">Tất cả</option><option value="CAN_DOI_SOAT">Cần đối soát chưa giải quyết</option><option value="DA_GHI_NHAN">Đã ghi nhận</option><option value="DA_HOAN">Đã hoàn toàn bộ</option><option value="CHUA_LIEN_KET">Chưa liên kết hồ sơ</option></select></label>
    <label>Môi trường<select name="mode" className="form-select"><option value="">Tất cả</option><option value="simulation">Giả lập</option><option value="sandbox">Sandbox</option><option value="live">Live</option></select></label>
    <label>Từ ngày (UTC)<input type="date" name="from" className="form-control" /></label><label>Đến ngày (UTC)<input type="date" name="to" className="form-control" /></label>
    <button className="btn btn-primary">Lọc giao dịch</button>
  </form>
}
