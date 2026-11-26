import { Fragment, useState } from 'react'
import DocumentIcon from '../documents/DocumentIcon.jsx'

export const money = value => {
  const [whole, decimals = ''] = String(value ?? '0').split('.')
  const fraction = decimals.replace(/0+$/, '')
  return whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (fraction ? ',' + fraction : '')
}
export const paymentDate = value => value ? new Date(value.includes('T') ? value : `${value.replace(' ', 'T')}Z`).toLocaleString('vi-VN') : '—'
export const stageTitles = ['Đặt cọc', 'Sau khi nhận Invoice', 'Sau khi đỗ Visa']
export function paymentTone(state) {
  return state === 'DA_THANH_TOAN' ? 'green' : ['CAN_KIEM_TRA', 'CAN_DOI_SOAT'].includes(state) ? 'orange'
    : ['LOI', 'THAT_BAI', 'GIAO_DICH_LOI'].includes(state) ? 'red' : ['CHO_THANH_TOAN', 'CHO_LAP_THONG_BAO'].includes(state) ? 'blue' : 'gray'
}

export function PaymentOverview({ data }) {
  const known = data?.san_sang && data.tong_usd != null
  const percent = known && Number(data.tong_usd) > 0 && data.da_thanh_toan_usd != null
    ? Math.min(100, Math.max(0, Number(data.da_thanh_toan_usd) / Number(data.tong_usd) * 100)) : null
  return <section className="hp-payment-overview" aria-label="Tổng quan thanh toán">
    <dl className="hp-payment-metrics">{[
      ['Tổng giá trị hợp đồng', 'tong_usd', 'blue', 'document'],
      ['Đã thanh toán', 'da_thanh_toan_usd', 'green', 'check'],
      ['Còn phải đóng', 'con_lai_usd', 'orange', 'paper'],
    ].map(([label, key, tone, icon]) => <div key={key} className={`hp-payment-metric is-${tone}`}><span className="hp-finance-icon"><DocumentIcon name={icon}/></span><div><dt>{label}</dt><dd>{known && data[key] != null ? money(data[key]) : '—'} <small>USD</small></dd></div></div>)}</dl>
    {known ? <div className="hp-payment-progress"><div><span>Tiến độ thanh toán <small>· Theo khoản đã xác nhận</small></span><strong>{percent == null ? '—' : new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 1 }).format(percent)}%</strong></div><progress aria-label="Tiến độ thanh toán đã xác nhận" max="100" {...(percent == null ? {} : {value: percent})}/></div>
      : <p className="hp-finance-muted">{!data ? 'Đang tải tổng quan thanh toán…' : !data.san_sang ? 'Chưa có dữ liệu tổng quan thanh toán.' : 'Chưa có hợp đồng — chưa xác định công nợ.'}</p>}
  </section>
}

export function PaymentHistory({ receipts = [] }) {
  const [expanded, setExpanded] = useState(null)
  return <section className="hp-payment-history" aria-label="Lịch sử thanh toán">
    <header className="hp-contract-heading"><h3><DocumentIcon name="paper"/>Lịch sử thanh toán</h3><span className="hp-finance-count">{receipts.length} biên nhận</span></header>
    <p className="hp-finance-muted">Biên nhận nội bộ HP, không phải hóa đơn pháp lý.</p>
    {!receipts.length ? <p className="hp-finance-empty">Chưa có khoản thanh toán được xác nhận.</p> : <div className="hp-payment-table-scroll" role="region" aria-label="Bảng lịch sử thanh toán" tabIndex={0}><table className="hp-payment-table">
      <thead><tr><th scope="col">Mã biên nhận</th><th scope="col">Đợt thanh toán</th><th scope="col">Số tiền USD</th><th scope="col">Số tiền VNĐ</th><th scope="col">Thời gian thanh toán</th><th scope="col">Trạng thái</th><th scope="col"><span className="visually-hidden">Thao tác</span></th></tr></thead>
      <tbody>{receipts.map(receipt => <Fragment key={receipt.id}><tr><th scope="row">HP-{receipt.id}</th><td>Đợt {receipt.dot}</td><td className="hp-payment-number">{money(receipt.usd)}</td><td className="hp-payment-number">{money(receipt.vnd)}</td><td>{paymentDate(receipt.thu_luc)}</td><td><span className="hp-finance-badge is-green">Đã xác nhận</span></td><td><button type="button" className="btn btn-link" aria-expanded={expanded === receipt.id} aria-controls={`hp-receipt-${receipt.id}`} aria-label={`Xem chi tiết biên nhận HP-${receipt.id}`} onClick={() => setExpanded(expanded === receipt.id ? null : receipt.id)}><DocumentIcon name="eye"/>Chi tiết</button></td></tr>
        {expanded === receipt.id && <tr id={`hp-receipt-${receipt.id}`} className="hp-payment-receipt-detail"><td colSpan={7}><dl className="hp-finance-detail-grid"><div><dt>Mã tham chiếu</dt><dd>{receipt.bank_reference || '—'}</dd></div><div><dt>Phương thức thanh toán</dt><dd>{receipt.phuong_thuc}</dd></div><div><dt>Thời điểm xác nhận</dt><dd>{paymentDate(receipt.xac_nhan_luc)}</dd></div><div><dt>Mã thanh toán</dt><dd><code>{receipt.ma_thanh_toan}</code></dd></div><div><dt>Môi trường</dt><dd>{receipt.moi_truong}</dd></div></dl></td></tr>}</Fragment>)}</tbody>
    </table></div>}
  </section>
}
