import AdminIcon from '../../components/AdminIcon.jsx'
import { ngayHoSo } from './hoSo.js'

export default function DossierInfo({ file }) {
  const staff = [file.nhan_vien?.ho_ten, file.nhan_vien?.ma_nhan_vien].filter(Boolean).join(' · ')
  const fields = [
    { label: 'Email học viên', icon: 'mail', value: file.hoc_sinh?.email, empty: 'Chưa cập nhật email' },
    { label: 'Nhân viên phụ trách', icon: 'staff', value: staff, empty: 'Chưa phân công' },
    { label: 'Ngày bắt đầu hồ sơ', icon: 'calendar', value: file.ngay_bat_dau ? ngayHoSo(file.ngay_bat_dau) : null, empty: 'Chưa cập nhật' },
    { label: 'Chương trình', icon: 'students', value: file.chuong_trinh_truong?.ten_chuong_trinh, empty: 'Chưa chọn chương trình' },
  ]
  const hasNote = typeof file.ghi_chu === 'string' && file.ghi_chu.trim()
  return <section className="hp-info-card" aria-labelledby="hp-info-title">
    <header className="hp-info-heading"><h2 id="hp-info-title"><AdminIcon name="folder"/>Thông tin hồ sơ</h2></header>
    <dl className="hp-info-grid">{fields.map(field => <div className="hp-info-field" key={field.label}>
      <dt><AdminIcon name={field.icon}/>{field.label}</dt><dd className={field.value ? '' : 'hp-info-missing'}>{field.value || field.empty}</dd>
    </div>)}</dl>
    <section className="hp-info-note" aria-labelledby="hp-info-note-title"><h3 id="hp-info-note-title"><AdminIcon name="chat"/>Ghi chú tổng quát</h3><p className={hasNote ? '' : 'hp-info-missing'}>{hasNote ? file.ghi_chu : 'Chưa có ghi chú'}</p></section>
  </section>
}
