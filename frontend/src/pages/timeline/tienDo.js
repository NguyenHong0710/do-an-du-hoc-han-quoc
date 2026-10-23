export const states = { NOT_STARTED: 'Chưa bắt đầu', PROCESSING: 'Đang thực hiện', COMPLETED: 'Hoàn thành', NEEDS_SUPPLEMENT: 'Cần bổ sung', NOT_APPLICABLE: 'Không áp dụng' }
// Display only the backend's calculated ratio; never derive it from step counts.
export const hasPercent = (value) => typeof value === 'number' && Number.isFinite(value) && value >= 0 && value <= 100
export const percent = (value) => hasPercent(value) ? `${value.toLocaleString('vi-VN', { maximumFractionDigits: 2 })}%` : 'Chưa xác định'
export const flattenStages = (items) => items.flatMap((node) => [node, ...node.buoc_con])
export const stageCounts = (items) => Object.fromEntries(Object.keys(states).map((state) => [state, items.filter((node) => node.trang_thai_hieu_luc === state).length]))
export const date = (value) => value ? new Date(value).toLocaleString('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh' }) : 'Chưa ghi nhận'
export const localDate = (value) => {
  if (!value) return ''
  const time = new Date(value)
  return new Date(time.getTime() - time.getTimezoneOffset() * 60000).toISOString().slice(0, 19)
}
export const apiDate = (value) => value ? new Date(value).toISOString().replace(/\.\d{3}Z$/, '+00:00') : null
export const timelineError = (failure) => Object.values(failure.response?.data?.errors || {}).flat().join(' ') || failure.response?.data?.message || 'Không xác nhận được kết quả. Hãy tải lại tiến độ trước khi thao tác tiếp.'
