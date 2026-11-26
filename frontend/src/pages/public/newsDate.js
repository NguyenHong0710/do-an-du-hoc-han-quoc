import { readNews } from './newsContent.js'

export function newsPublishedAt(post) {
  const source = readNews(post.noi_dung).source
  // Imported articles only display a verified source date, never the local import/publish time.
  const value = source ? source.published_at : post.xuat_ban_luc
  return value && Number.isFinite(new Date(value).getTime()) ? value : null
}

export const newsDate = value => value ? new Date(value).toLocaleDateString('vi-VN', { timeZone:'Asia/Ho_Chi_Minh', day:'2-digit',month:'2-digit',year:'numeric' }) : ''
