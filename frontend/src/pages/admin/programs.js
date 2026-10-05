import api from '../../api/client.js'

export const programBasePath = '/admin/truong-chuong-trinh'
export const programStatuses = { NHAP: 'Nháp', CONG_KHAI: 'Công khai', AN: 'Ẩn' }
export const feeCycles = { KHOA_HOC: 'Khóa học', HOC_KY: 'Học kỳ', NAM: 'Năm' }

const monthsBySystem = { 'D4-1': [3, 6, 9, 12], 'D2-1': [3, 6, 9], 'D2-2': [3, 6, 9], 'D2-3': [3, 9] }
export function intakeMonths(systemCode) {
  return monthsBySystem[systemCode] || []
}

export function monthAfterSystemChange(month, systemCode) {
  return intakeMonths(systemCode).includes(Number(month)) ? month : ''
}

// The industry API is paginated; a picker must not stop at the first 15/100 rows.
export async function loadIndustries(signal, activeOnly = false) {
  const items = []
  let page = 1
  let lastPage = 1
  do {
    const response = await api.get('/nganh-hoc', {
      signal, params: { page, per_page: 100, ...(activeOnly ? { trang_thai: 'HOAT_DONG' } : {}) },
    })
    items.push(...response.data.data.items)
    lastPage = response.data.data.pagination.last_page
    page += 1
  } while (page <= lastPage)
  return items
}

export function formatTuition(program) {
  const from = program.hoc_phi_tu
  const to = program.hoc_phi_den
  if (from == null && to == null) return 'Chưa xác định'
  const number = (value) => Number(value).toLocaleString('vi-VN', { maximumFractionDigits: 2 })
  let amount
  if (from == null) amount = `Đến ${number(to)}`
  else if (to == null) amount = `Từ ${number(from)}`
  else if (Number(from) === Number(to)) amount = number(from)
  else amount = `${number(from)} – ${number(to)}`
  return `${amount} ${program.don_vi_tien} / ${feeCycles[program.chu_ky_hoc_phi]}`
}

const emptyValues = {
  he_du_hoc_id: '', nam_tuyen_sinh: '', thang_nhap_hoc: '',
  gpa_toi_thieu: '', thang_diem_gpa: '', topik_toi_thieu: '',
  khoang_trong_toi_da: '', dieu_kien_khac: '', nganh_hoc_ids: [], hoc_phi_tu: '', hoc_phi_den: '',
  don_vi_tien: '', chu_ky_hoc_phi: '', thong_tin_hoc_bong: '', ngay_mo_don: '', han_nop_ho_so: '',
  trang_thai: 'NHAP',
}

export function programValues(program) {
  return Object.fromEntries(Object.entries(emptyValues).map(([key, fallback]) => [key, program?.[key] ?? fallback]))
}

export function programPayload(values, schoolId, verificationDecision = '') {
  // Allow only visible form fields. Hidden legacy values are preserved by partial PUT.
  const payload = Object.fromEntries(Object.keys(emptyValues).map((key) => {
    const value = values[key]
    return [key,
    typeof value === 'string' ? (value.trim() === '' ? null : value.trim()) : value,
    ]
  }))
  if (verificationDecision === 'unverify') payload.da_xac_minh_day_du = false
  payload.truong_id = Number(schoolId)
  payload.nganh_hoc_ids = [...values.nganh_hoc_ids].map(Number).sort((a, b) => a - b)
  // No fee means no metadata, including metadata previously entered then cleared.
  if (payload.hoc_phi_tu === null && payload.hoc_phi_den === null) {
    payload.don_vi_tien = null
    payload.chu_ky_hoc_phi = null
  } else if (payload.don_vi_tien) payload.don_vi_tien = payload.don_vi_tien.toUpperCase()
  return payload
}

// Keep this set aligned with the controller's re-verification rules.
const importantNumbers = ['truong_id', 'he_du_hoc_id', 'nam_tuyen_sinh', 'thang_nhap_hoc',
  'gpa_toi_thieu', 'thang_diem_gpa', 'topik_toi_thieu', 'nam_tot_nghiep_tu', 'nam_tot_nghiep_den',
  'khoang_trong_toi_da', 'hoc_phi_tu', 'hoc_phi_den']
export function importantProgramChanged(program, payload) {
  if (!program) return false
  const numeric = (value) => value == null || value === '' ? null : Number(value)
  if (importantNumbers.some((key) => Object.hasOwn(payload, key) && numeric(program[key]) !== numeric(payload[key]))) return true
  if (['don_vi_tien', 'chu_ky_hoc_phi', 'dieu_kien_khac'].some((key) => Object.hasOwn(payload, key) && (program[key] ?? null) !== payload[key])) return true
  const ids = (value) => [...value].map(Number).sort((a, b) => a - b).join(',')
  return ids(program.nganh_hoc_ids) !== ids(payload.nganh_hoc_ids)
}
