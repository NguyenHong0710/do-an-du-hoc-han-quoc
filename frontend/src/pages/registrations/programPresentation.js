export function schoolName(value = '') {
  if (value !== value.toLocaleUpperCase('vi-VN')) return value
  const words = value.toLocaleLowerCase('vi-VN')
  const title = text => text.replace(/(^|\s)\p{L}/gu, letter => letter.toLocaleUpperCase('vi-VN'))
  for (const prefix of ['trường đại học ', 'đại học ', 'cao đẳng ']) {
    if (words.startsWith(prefix)) return prefix[0].toLocaleUpperCase('vi-VN') + prefix.slice(1) + title(words.slice(prefix.length))
  }
  return title(words)
}

export function intake(program) {
  return `${program.he_du_hoc?.ma_he || program.he_du_hoc} · Kỳ ${String(program.thang_nhap_hoc).padStart(2, '0')}/${program.nam_tuyen_sinh}`
}

export const admissionLabels = { CHUA_CAP_NHAT: 'Chưa cập nhật', CHUA_MO: 'Chưa mở nhận hồ sơ', DANG_NHAN: 'Đang nhận hồ sơ', SAP_HET_HAN: 'Sắp hết hạn', HET_HAN: 'Đã hết hạn' }
export const calendarDate = value => value ? value.split('-').reverse().join('/') : 'Chưa cập nhật'
export const outsideAdmissionSchedule = schedule => ['CHUA_MO', 'HET_HAN'].includes(schedule?.trang_thai)

export const submissionStatus = row => row.ket_thuc_theo_duoi_luc ? 'Đã ngừng đăng ký' : ({CHUAN_BI:row.ngay_nop ? 'Đã nộp' : 'Chưa nộp', DA_NOP:'Đã nộp', CHO_PHONG_VAN:'Đang xét tuyển', DAU:'Đã đậu', TRUOT:'Đã trượt', RUT:'Đã rút'})[row.trang_thai] || 'Cần rà soát'
