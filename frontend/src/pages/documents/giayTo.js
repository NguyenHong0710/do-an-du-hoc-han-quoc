export const giayToApi = (id) => `/ho-so-du-hoc/${id}/giay-to`
export const trangThaiGiayTo = { NOT_SUBMITTED: 'Chưa tải lên', SUBMITTED: 'Đã tải lên – chờ kiểm tra', PROCESSING: 'Đang kiểm tra', NEEDS_SUPPLEMENT: 'Cần bổ sung', COMPLETED: 'Đã duyệt', NOT_REQUIRED: 'Được miễn yêu cầu' }
export const trangThaiBanGiay = { CHUA_XAC_NHAN: 'Chưa xác nhận', CHUA_NHAN: 'Chưa nhận', DA_NHAN: 'Đã nhận' }
export const trangThaiPhienBan = { CHO_DUYET: 'Chờ duyệt', CHAP_NHAN: 'Chấp nhận', TU_CHOI: 'Từ chối' }
export const thaoTacGiayTo = { DICH_CONG_CHUNG: 'Dịch thuật công chứng', YEU_CAU_FILE: 'Yêu cầu nộp file', YEU_CAU_BAN_GIAY: 'Yêu cầu nộp bản giấy', LUU_DANH_SACH: 'Lưu danh sách giấy tờ', YEU_CAU_NOP: 'Yêu cầu nộp giấy tờ', CHON_BO_TEM: 'Xác định bộ tem', CHON_YEU_CAU: 'Điều chỉnh danh sách', TAI_LEN: 'Tải phiên bản mới', XU_LY: 'Bắt đầu kiểm tra', DUYET: 'Duyệt đạt', TU_CHOI: 'Từ chối file', YEU_CAU_BO_SUNG: 'Yêu cầu bổ sung', MIEN: 'Miễn yêu cầu', BO_MIEN: 'Bỏ miễn yêu cầu', BAN_GIAY: 'Cập nhật bản giấy', CAU_HINH: 'Cấu hình yêu cầu Bước 03', NHAN_BAN: 'Cập nhật số bản đã nhận', DICH_THUAT: 'Cập nhật dịch thuật', CONG_CHUNG: 'Cập nhật công chứng' }
export const canChiRoPhienBan = (action) => ['XU_LY', 'DUYET', 'TU_CHOI'].includes(action)
export const canLyDo = (action, doc) => ['TU_CHOI', 'YEU_CAU_BO_SUNG', 'MIEN', 'BO_MIEN'].includes(action) || (action === 'BAN_GIAY' && doc.trang_thai_ban_giay === 'DA_NHAN')
export function thaoTacChoPhep(doc) {
  const actions = []
  if (doc.phien_ban_hien_tai?.trang_thai_duyet === 'CHO_DUYET' && ['SUBMITTED', 'PROCESSING'].includes(doc.trang_thai)) {
    if (doc.trang_thai === 'SUBMITTED') actions.push('XU_LY')
    actions.push('DUYET', 'TU_CHOI')
  }
  if (doc.trang_thai === 'NOT_REQUIRED') actions.push('BO_MIEN')
  else actions.push('YEU_CAU_BO_SUNG', 'MIEN')
  return [...actions, 'BAN_GIAY']
}

