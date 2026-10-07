export const schoolPath = '/truong-hoc'
export const unknown = 'Chưa có thông tin'

export function formatTopik(value) {
  if (value == null) return unknown
  return Number(value) === 0 ? 'Không yêu cầu TOPIK' : `TOPIK ${value} trở lên`
}

export function formatTuition(program) {
  const from = program.hoc_phi_tu
  const to = program.hoc_phi_den
  if (from == null && to == null) return unknown
  const number = (value) => Number(value).toLocaleString('vi-VN', { maximumFractionDigits: 2 })
  let amount
  if (from == null) amount = `Đến ${number(to)}`
  else if (to == null) amount = `Từ ${number(from)}`
  else if (Number(from) === Number(to)) amount = number(from)
  else amount = `${number(from)} – ${number(to)}`
  const cycle = { KHOA_HOC: 'Khóa học', HOC_KY: 'Học kỳ', NAM: 'Năm' }[program.chu_ky_hoc_phi]
  return `${amount}${program.don_vi_tien ? ` ${program.don_vi_tien}` : ''}${cycle ? ` / ${cycle}` : ''}`
}

export function formatDate(value) {
  return value ? value.split('-').reverse().join('/') : unknown
}
