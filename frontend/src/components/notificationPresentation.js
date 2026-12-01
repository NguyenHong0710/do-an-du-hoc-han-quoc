// Format only explicitly currency-labelled integers, never dossier IDs or dates.
export function notificationText(value = '') {
  return value.replace(/(?<![\d.,])(\d{4,})(?=\s*(?:VNĐ|VND|đồng|₫|KRW|USD)(?!\p{L}))/giu,
    amount => new Intl.NumberFormat('vi-VN').format(BigInt(amount)))
}
export function notificationIcon(notice) {
  const text = notice.tieu_de + ' ' + (notice.url || '')
  if (/thanh toán|học phí|giao dịch|công nợ/i.test(text)) return 'payment'
  if (/hợp đồng/i.test(text)) return 'contract'
  if (/giấy tờ|scan|bản giấy|giay-to|giayTo|yeuCau/i.test(text)) return 'document'
  return 'info'
}

const vietnamDate = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Ho_Chi_Minh', day: '2-digit', month: '2-digit', year: 'numeric' })
const vietnamTime = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Ho_Chi_Minh', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })
const timestamp = value => value ? new Date(value).getTime() : NaN

export function notificationTime(value) {
  const time = timestamp(value)
  return Number.isFinite(time) ? vietnamTime.format(time) : '—'
}

// Group the loaded page only; preserve server pagination and never fetch extra pages.
export function notificationDayGroups(items, now = new Date()) {
  const today = vietnamDate.format(now)
  const yesterday = vietnamDate.format(now.getTime() - 86400000)
  const groups = new Map()
  const ordered = [...items].sort((a, b) =>
    (timestamp(b.created_at) || 0) - (timestamp(a.created_at) || 0) || Number(b.id) - Number(a.id))
  for (const notice of ordered) {
    const time = timestamp(notice.created_at)
    const day = Number.isFinite(time) ? vietnamDate.format(time) : 'Không rõ ngày'
    if (!groups.has(day)) groups.set(day, { day, label: day === today ? 'Hôm nay' : day === yesterday ? 'Hôm qua' : day, items: [] })
    groups.get(day).items.push(notice)
  }
  return [...groups.values()]
}
