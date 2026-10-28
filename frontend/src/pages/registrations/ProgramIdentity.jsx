import { schoolName, intake, admissionLabels, calendarDate } from './programPresentation.js'

export default function ProgramIdentity({ program }) {
  return <><strong>{schoolName(program.truong?.ten_truong || program.truong)}</strong><p className="program-intake">{intake(program)}</p></>
}

export function AdmissionSchedule({ schedule }) {
  const state = schedule?.trang_thai || 'CHUA_CAP_NHAT'
  return <div className="admission-schedule"><span>Từ ngày: <strong>{calendarDate(schedule?.tu_ngay)}</strong></span><span>Đến ngày: <strong>{calendarDate(schedule?.den_ngay)}</strong></span><span className={`admission-state admission-${state}`}>{admissionLabels[state]}</span></div>
}

export function AdmissionNotice({ schedule, outside, confirmed, onConfirm }) {
  if (outside) return <div className="alert alert-warning" role="alert"><p>Chương trình hiện chưa mở hoặc đã hết hạn nhận hồ sơ. HP vẫn có thể ghi nhận việc nộp thực tế sau khi xác nhận và nhập lý do.</p><label><input type="checkbox" required checked={confirmed} onChange={event=>onConfirm(event.target.checked)}/> Tôi xác nhận ghi nhận nộp ngoài lịch tuyển sinh.</label></div>
  if (!schedule || schedule.trang_thai === 'CHUA_CAP_NHAT') return <p className="alert alert-info">Lịch tuyển sinh: Chưa cập nhật. Vẫn có thể ghi nhận nộp thực tế khi đáp ứng các điều kiện khác.</p>
  return null
}
