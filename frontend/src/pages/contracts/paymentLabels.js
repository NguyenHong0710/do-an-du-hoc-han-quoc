export const paymentStates = { CHUA_DU_DIEU_KIEN: 'Chưa đủ điều kiện', CHO_LAP_THONG_BAO: 'Đủ điều kiện, chờ lập thông báo', CHO_THANH_TOAN: 'Chờ thanh toán', CAN_KIEM_TRA: 'Cần kiểm tra', DA_THANH_TOAN: 'Đã thanh toán', DA_GHI_NHAN: 'Đã ghi nhận', CAN_DOI_SOAT: 'Cần đối soát', DANG_XU_LY: 'Đang xử lý' }
export const paymentReasons = {
  ACCEPTANCE_ONLY: 'Khoản nghiệm thu riêng, không trừ công nợ học viên', ACCEPTANCE_CODE_CONFLICT: 'Mã nghiệm thu không khớp hoặc lẫn mã hợp đồng',
  AMOUNT_MISMATCH: 'Số tiền không khớp thông báo', UNKNOWN_PAYMENT_CODE: 'Mã thanh toán chưa xác định',
  AMBIGUOUS_OR_MISSING_CODE: 'Thiếu mã hoặc có nhiều mã thanh toán', NOTICE_NOT_PAYABLE: 'Thông báo không còn được phép thanh toán',
  MILESTONE_NO_LONGER_VALID: 'Mốc nghiệp vụ không còn hợp lệ', PROVIDER_ID_CONFLICT: 'Mã giao dịch SePay bị xung đột',
  DUPLICATE_BANK_REFERENCE: 'Trùng tham chiếu ngân hàng', UNSUPPORTED_STATUS_FIELD: 'Trạng thái giao dịch không được hỗ trợ',
  UNSUPPORTED_SUBACCOUNT: 'Tài khoản phụ không được hỗ trợ', WRONG_BANK: 'Sai ngân hàng nhận', WRONG_ACCOUNT: 'Sai tài khoản nhận',
  NOT_INCOMING: 'Không phải giao dịch tiền vào', MISSING_BANK_REFERENCE: 'Thiếu tham chiếu ngân hàng',
  WRONG_ENVIRONMENT: 'Giao dịch thuộc môi trường khác', RECEIVER_CHANGED: 'Tài khoản nhận đã thay đổi',
  FUTURE_TRANSACTION: 'Thời điểm giao dịch ở tương lai', TRANSACTION_BEFORE_NOTICE: 'Giao dịch trước thời điểm phát hành thông báo',
  UNRESOLVED_TRANSACTIONS: 'Còn giao dịch chưa đối soát', INSTALLMENT_ALREADY_PAID: 'Đợt này đã được ghi nhận thu',
}
