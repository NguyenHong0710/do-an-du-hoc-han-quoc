export const stageNames = { CHUAN_BI_GIAY_TO: '03.1 · Chuẩn bị giấy tờ', DICH_THUAT_HO_SO: '03.2 · Dịch thuật công chứng', XIN_TEM_VANG: '03.3 · Xin tem vàng', XIN_TEM_TIM: '03.4 · Xin tem tím', HOAN_THIEN_HO_SO: '03.5 · Hoàn thiện hồ sơ' }
export const receiptStates = { CHUA_XAC_DINH: 'Chưa xác định', CHUA_NOP: 'Chưa nộp', MOT_PHAN: 'Đã nộp một phần', CAN_BO_SUNG: 'Cần bổ sung', DA_NHAN_DU: 'Đã nhận đủ', KHONG_AP_DUNG: 'Không áp dụng' }
export const yesNo = value => value == null ? 'Chưa xác định' : value ? 'Có' : 'Không'
export const hpStampDocument = doc => ['HOC_BA', 'BANG_TOT_NGHIEP', 'HOC_BA_THPT', 'BANG_TOT_NGHIEP_THPT', 'BANG_DIEM_DAI_HOC', 'BANG_TOT_NGHIEP_DAI_HOC'].includes(doc.loai_giay_to?.ma_loai)
export const stampMismatch = doc => doc.workflow?.thuoc_bo_tem === true && !hpStampDocument(doc)
export const needsStudentAction = doc => ['NOT_SUBMITTED', 'NEEDS_SUPPLEMENT'].includes(doc.trang_thai)
const priority = { NEEDS_SUPPLEMENT: 0, NOT_SUBMITTED: 1, SUBMITTED: 2, PROCESSING: 3, COMPLETED: 4, NOT_REQUIRED: 5 }
export function filterDocuments(items, search, filter, student) {
  const normalize = value => value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd')
  const query = normalize(search.trim())
  const filtered = items.filter(doc => normalize(doc.loai_giay_to.ten_loai).includes(query) && (
    filter === 'ALL' || (filter === 'WAITING' ? ['SUBMITTED', 'PROCESSING'].includes(doc.trang_thai)
      : filter === 'PAPER' ? doc.workflow && !['DA_NHAN_DU', 'KHONG_AP_DUNG'].includes(doc.workflow.trang_thai_nhan)
        : filter === 'STAMP' ? doc.workflow?.thuoc_bo_tem === true : doc.trang_thai === filter)))
  return student ? filtered.sort((a, b) => (priority[a.trang_thai] ?? 6) - (priority[b.trang_thai] ?? 6) || a.id - b.id) : filtered
}

// Display-only zero: never use this value in update payloads or completion decisions.
export const paperCount = row => row.so_can_nop == null ? 'Chưa thiết lập số lượng' : (row.so_da_nhan ?? 0) + '/' + row.so_can_nop + ' bản'
export const intakeStates = { NGOAI_DANH_SACH: 'Chưa chọn', TRONG_DANH_SACH: 'Trong danh sách', DA_YEU_CAU_NOP: 'Đã yêu cầu nộp', DANG_TIEP_NHAN: 'Đang tiếp nhận', DA_NHAN_DU: 'Đã nhận đủ' }
export function paperSummary(doc) {
  if (doc.yeu_cau_nop !== true) return '—'
  const paper = doc.tiep_nhan ?? doc.workflow
  if (paper?.so_ban_can_nop == null) return 'Chưa xác nhận số lượng'
  if (paper.so_ban_can_nop === 0) return 'Không yêu cầu bản giấy'
  return `${paper.so_ban_da_nhan ?? 0}/${paper.so_ban_can_nop} bản`
}
export const mainStatus = doc => ({NOT_SUBMITTED:'Chưa nộp', SUBMITTED:'Chờ duyệt', PROCESSING:'Chờ duyệt', NEEDS_SUPPLEMENT:'Cần bổ sung', COMPLETED:'Đã duyệt', NOT_REQUIRED:'Không yêu cầu'})[doc.trang_thai] || 'Chưa xác định'
