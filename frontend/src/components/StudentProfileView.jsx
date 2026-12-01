import AdminIcon from './AdminIcon.jsx'
import { displayStudentField, studentGroups } from '../pages/admin/students.js'
import './student-profile-view.css'

const groupIcons = ['staff', 'students', 'school']
const overviewFields = new Set(['ho_ten', 'so_dien_thoai'])

export function ProfileBadge({ tone = 'neutral', children }) {
  return <span className={`sp-badge sp-badge-${tone}`}>{children}</span>
}

export function ProfileCard({ title, icon, children }) {
  return <section className="sp-card"><h2 className="sp-card-title"><AdminIcon name={icon} />{title}</h2>{children}</section>
}

function ProfileValue({ children }) {
  return <span className={children === 'Chưa cập nhật' ? 'sp-missing' : undefined}>{children}</span>
}

export function StudentSummary({ student, showId = true }) {
  const initials = student.ho_ten?.trim().split(/\s+/).slice(-2).map(word => word[0]).join('').toLocaleUpperCase('vi-VN') || 'HS'
  const status = student.nguoi_dung?.trang_thai
  return <section className="sp-card sp-summary" aria-label="Tổng quan học sinh">
    <span className="sp-avatar" aria-hidden="true">{initials}</span>
    <div className="sp-identity">
      <div className="sp-name-row">
        <h2>{student.ho_ten || 'Chưa cập nhật'}</h2>
        <div className="sp-account"><span className="visually-hidden">Trạng thái tài khoản: </span><ProfileBadge tone={status === 'HOAT_DONG' ? 'success' : status === 'BI_KHOA' ? 'danger' : 'neutral'}>{status === 'HOAT_DONG' ? 'Hoạt động' : status === 'BI_KHOA' ? 'Bị khóa' : 'Chưa cập nhật'}</ProfileBadge></div>
      </div>
      <dl className="sp-contact">
        {showId && <div><dt>ID học sinh</dt><dd><ProfileValue>{student.id == null ? 'Chưa cập nhật' : String(student.id)}</ProfileValue></dd></div>}
        <div><dt>Email</dt><dd><ProfileValue>{student.nguoi_dung?.email || 'Chưa cập nhật'}</ProfileValue></dd></div>
        <div><dt>Số điện thoại</dt><dd><ProfileValue>{student.so_dien_thoai || 'Chưa cập nhật'}</ProfileValue></dd></div>
      </dl>
    </div>
  </section>
}

export function ProfilePermissionStatus({ student, blocked = false }) {
  return <dl className="sp-permissions">
    <div><dt>Quyền của học sinh</dt><dd><ProfileBadge tone={blocked ? 'warning' : student.cho_phep_chinh_sua ? 'info' : 'neutral'}>{blocked ? 'Cần tải lại để kiểm tra quyền hiện tại' : student.cho_phep_chinh_sua ? 'Được chỉnh sửa và lưu nháp' : 'Chỉ được xem'}</ProfileBadge></dd></div>
    <div><dt>Trạng thái thông tin</dt><dd><ProfileBadge tone={student.hoan_tat_luc ? 'success' : 'warning'}>{student.hoan_tat_luc ? 'Đã hoàn tất' : 'Chưa hoàn tất'}</ProfileBadge>{student.hoan_tat_luc && <time className="sp-completed" dateTime={student.hoan_tat_luc}>{new Date(student.hoan_tat_luc).toLocaleString('vi-VN')}</time>}</dd></div>
  </dl>
}

function ProfileGroup({ student, group, index }) {
  return <ProfileCard title={group.title} icon={groupIcons[index]}><dl className="sp-fields">
    {group.fields.filter(field => !overviewFields.has(field.name)).map(field => <div key={field.name} className={field.type === 'textarea' ? 'sp-field-wide' : undefined}>
      <dt>{field.label}</dt><dd><ProfileValue>{displayStudentField(student, field)}</ProfileValue></dd>
    </div>)}
  </dl></ProfileCard>
}

// The caller owns permissions, requests and actions; this component only lays out content.
export function StudentProfileLayout({ student, permission, renderGroup }) {
  const group = (index) => renderGroup ? renderGroup(studentGroups[index], index, groupIcons[index]) : <ProfileGroup student={student} group={studentGroups[index]} index={index} />
  return <div className="sp-layout">
    <div className="sp-column">{group(0)}{group(1)}</div>
    <div className="sp-column">{permission}{group(2)}</div>
  </div>
}
