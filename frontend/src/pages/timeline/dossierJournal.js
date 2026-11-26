// Source comes from the API's stable source-id key. No request to other histories.
export const journalGroups = [['all', 'Tất cả'], ['progress', 'Tiến độ'], ['document', 'Giấy tờ'], ['contract', 'Hợp đồng'], ['payment', 'Thanh toán'], ['info', 'Thông tin hồ sơ']]
const groups = { stage: 'progress', registration: 'progress', document: 'document', contract: 'contract', payment: 'payment', note: 'info' }
// Exact system messages from NhatKyHoSo / NhatKyHoSoController, never keyword
// matching free-form notes or inferring a contract/payment/result status.
const tones = {
  document: {
    'Đã duyệt bộ scan': 'green', 'Đã từ chối bộ scan': 'red',
    'Đã hoàn thành dịch thuật': 'green', 'Đã hoàn thành công chứng bản dịch': 'green', 'Đã hoàn thành dịch thuật công chứng': 'green',
    'Đã tải bộ scan': 'blue', 'Đã cập nhật danh sách giấy tờ': 'blue', 'Đã cập nhật tiếp nhận bản giấy': 'blue', 'Đã xác định bộ giấy tờ xin tem': 'blue',
    'Đã yêu cầu nộp file scan': 'orange', 'Đã yêu cầu nộp giấy tờ': 'orange', 'Đã yêu cầu bổ sung': 'orange',
  },
  stage: { 'Đã hoàn thành': 'green', 'Phê duyệt lựa chọn': 'green', 'Từ chối lựa chọn': 'red', 'Ngừng đăng ký': 'red', 'Cần bổ sung': 'orange', 'Lưu danh sách trường': 'blue', 'Đổi giới hạn nộp (trước đây)': 'blue' },
  registration: { 'Xác nhận đã nộp học phí': 'green', 'Xác nhận đã xuất cảnh': 'green', 'Yêu cầu bổ sung chứng từ học phí': 'orange', 'Tải chứng từ học phí': 'blue', 'Cập nhật phỏng vấn': 'blue', 'Cập nhật lịch bay': 'blue' },
}
export const normalizeJournalSearch = value => String(value ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D').toLocaleLowerCase('vi').trim()
export function presentJournalEvent(event) {
  const source = String(event.key || '').split('-')[0]
  const content = String(event.noi_dung ?? '')
  const split = content.indexOf(' · ')
  let title = content, subject = ''
  if (split >= 0 && ['stage', 'contract'].includes(source)) { subject = content.slice(0, split); title = content.slice(split + 3) }
  if (split >= 0 && ['document', 'registration'].includes(source)) { title = content.slice(0, split); subject = content.slice(split + 3) }
  const notes = (Array.isArray(event.ghi_chu) ? event.ghi_chu : []).filter(note => typeof note === 'string' && note.trim())
  const parsed = event.created_at ? new Date(event.created_at) : null
  const validDate = parsed && Number.isFinite(parsed.getTime())
  return { ...event, source, title, subject, notes, group: groups[source] || 'other', tone: tones[source]?.[title] || 'gray',
    timestamp: validDate ? parsed.getTime() : -Infinity,
    day: validDate ? parsed.toLocaleDateString('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh', day: '2-digit', month: '2-digit', year: 'numeric' }) : 'Chưa có ngày ghi nhận',
    time: validDate ? parsed.toLocaleTimeString('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false }) : 'Chưa có giờ',
    searchText: normalizeJournalSearch([content, event.nguoi_thuc_hien, ...notes].join(' ')),
  }
}
export function groupJournalEvents(items, query, group) {
  const search = normalizeJournalSearch(query)
  const events = items.map(presentJournalEvent).filter(event => (group === 'all' || group === event.group) && (!search || event.searchText.includes(search))).sort((a, b) => b.timestamp - a.timestamp)
  const days = new Map()
  events.forEach(event => { if (!days.has(event.day)) days.set(event.day, []); days.get(event.day).push(event) })
  return { days: [...days.entries()], count: events.length }
}
