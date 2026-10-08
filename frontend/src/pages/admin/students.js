import api from '../../api/client.js'

export const studentPath = '/admin/hoc-sinh'
export const genderOptions = [['NAM', 'Nam'], ['NU', 'Nữ'], ['KHAC', 'Khác'], ['KHONG_CUNG_CAP', 'Không cung cấp']]

export const studentGroups = [
  { title: 'Thông tin cá nhân', fields: [
    { name: 'ho_ten', label: 'Họ và tên', required: true, maxLength: 255 },
    { name: 'so_dien_thoai', label: 'Số điện thoại', type: 'tel', maxLength: 20 },
    { name: 'ngay_sinh', label: 'Ngày sinh', type: 'date', min: '1000-01-01' },
    { name: 'gioi_tinh', label: 'Giới tính', options: genderOptions },
    { name: 'cccd', label: 'CCCD', maxLength: 20 },
    { name: 'dia_chi', label: 'Địa chỉ', maxLength: 255 },
    { name: 'nguoi_lien_he', label: 'Người liên hệ', maxLength: 255 },
    { name: 'so_dien_thoai_nguoi_lien_he', label: 'Số điện thoại người liên hệ', type: 'tel', maxLength: 20 },
  ] },
  { title: 'Học vấn và tiếng Hàn', help: 'Khi có thông tin học tập, cần nhập thời điểm khai báo. GPA và thang điểm phải cùng được nhập hoặc cùng để trống.', fields: [
    { name: 'truong_da_tot_nghiep', label: 'Trường đã tốt nghiệp', maxLength: 255 },
    { name: 'nam_tot_nghiep', label: 'Năm tốt nghiệp', type: 'number', min: 1, max: 65535 },
    { name: 'diem_trung_binh', label: 'GPA', type: 'number', min: 0, max: 100, step: '0.01' },
    { name: 'thang_diem_gpa', label: 'Thang điểm GPA', type: 'number', min: '0.01', max: 100, step: '0.01' },
    { name: 'trinh_do_tieng_han', label: 'Trình độ tiếng Hàn', maxLength: 255 },
    { name: 'trinh_do_topik', label: 'TOPIK', type: 'number', min: 0, max: 6 },
    { name: 'khoang_trong_hoc_tap', label: 'Khoảng trống học tập (tháng)', type: 'number', min: 0, max: 65535 },
    { name: 'thoi_diem_khai_bao', label: 'Thời điểm khai báo', type: 'date', min: '1000-01-01', max: '9999-12-31' },
  ] },
  { title: 'Nguyện vọng du học', fields: [
    { name: 'he_du_hoc_mong_muon_id', label: 'Hệ du học mong muốn', catalog: 'systems', relation: 'he_du_hoc_mong_muon', titleKey: 'ten_he' },
    { name: 'nganh_mong_muon_id', label: 'Ngành mong muốn', catalog: 'industries', relation: 'nganh_mong_muon', titleKey: 'ten_nganh' },
    { name: 'khu_vuc_mong_muon_id', label: 'Khu vực mong muốn', catalog: 'regions', relation: 'khu_vuc_mong_muon', titleKey: 'ten_khu_vuc' },
    { name: 'ghi_chu_nguyen_vong', label: 'Ghi chú nguyện vọng', type: 'textarea', maxLength: 16000 },
  ] },
]

export function studentValues(student) {
  return Object.fromEntries([
    ['email', student?.nguoi_dung.email || ''],
    ...studentGroups.flatMap(({ fields }) => fields.map(({ name }) => [name, String(student?.[name] ?? '')])),
  ])
}

export function displayStudentField(student, field) {
  const value = student[field.name]
  if (value === null || value === undefined || value === '') return 'Chưa cập nhật'
  if (field.relation) return student[field.relation]?.[field.titleKey] || 'Chưa cập nhật'
  if (field.options) return field.options.find(([key]) => key === value)?.[1] || value
  if (field.type === 'date') return value.split('-').reverse().join('/')
  return String(value)
}

// The industry endpoint is paginated; load every page rather than dropping choices after page one.
export async function loadStudentCatalogs(signal) {
  async function allIndustries() {
    const items = []
    let page = 1
    let lastPage = 1
    do {
      const { data } = await api.get('/nganh-hoc', { params: { page, per_page: 100 }, signal })
      items.push(...data.data.items)
      lastPage = data.data.pagination.last_page
      page += 1
    } while (page <= lastPage)
    return items
  }
  const [systems, industries, regions] = await Promise.all([
    api.get('/he-du-hoc', { signal }), allIndustries(), api.get('/khu-vuc', { signal }),
  ])
  return { systems: systems.data.data.items, industries, regions: regions.data.data.items }
}
