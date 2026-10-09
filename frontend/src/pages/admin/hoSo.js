export const hoSoPath = '/admin/ho-so'
export const hoSoApi = '/ho-so-du-hoc'
export const trangThaiHoSo = { DANG_XU_LY: 'Đang xử lý', TAM_DUNG: 'Tạm dừng', DA_DONG: 'Đã đóng', DA_HUY: 'Đã hủy' }
export const chuyenTrangThai = { DANG_XU_LY: ['TAM_DUNG', 'DA_DONG', 'DA_HUY'], TAM_DUNG: ['DANG_XU_LY', 'DA_DONG', 'DA_HUY'], DA_DONG: ['DANG_XU_LY'], DA_HUY: [] }
export const ngayHoSo = (value) => value ? value.split('-').reverse().join('/') : 'Chưa cập nhật'
