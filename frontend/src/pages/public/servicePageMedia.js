import campus from '../../assets/services/korea-campus.jpg'
import study from '../../assets/services/korea-study.jpg'
import classroom from '../../assets/services/korean-classroom.jpg'
import students from '../../assets/services/hp-students.jpg'

// Images copied from existing public project assets; no external image dependency.
// Admin's hinh_anh_url takes priority for each service. Replace these imports/files
// to change the defaults without changing the layout, API or stored service data.
export const servicePageMedia = {
  hero: { src: campus, alt: 'Khuôn viên trường tại Hàn Quốc' },
  'du-hoc-han-quoc': { src: study, alt: 'Sinh viên dưới hàng cây hoa anh đào tại Hàn Quốc' },
  'dao-tao-tieng-han-online-offline': { src: classroom, alt: 'Không gian lớp học tiếng Hàn' },
  'dich-vu-ho-tro-khac': { src: students, alt: 'Học viên và đội ngũ tại Trung tâm du học Hàn Quốc HP' },
}
export const serviceThemes = {
  'du-hoc-han-quoc': 'study',
  'dao-tao-tieng-han-online-offline': 'language',
  'chuyen-doi-visa-tai-han-quoc': 'visa',
  'dich-vu-ho-tro-khac': 'support',
}
