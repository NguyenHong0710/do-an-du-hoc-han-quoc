export const trangThaiDangKy = { CHUAN_BI: 'Chuẩn bị', DA_NOP: 'Đã nộp', CHO_PHONG_VAN: 'Chờ phỏng vấn', DAU: 'Đậu', TRUOT: 'Trượt', RUT: 'Rút' }
export const dangKyApi = (id) => `/ho-so-du-hoc/${id}/dang-ky-truong`
export const thoiDiem = (value) => value ? new Date(value).toLocaleString('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh' }) : 'Chưa có'
export const loiDangKy = (error) => Object.values(error.response?.data?.errors || {}).flat().join(' ') || error.response?.data?.message || 'Không xác nhận được kết quả. Vui lòng tải lại trước khi thử lại.'
