export const translationStates = { NOT_STARTED: 'Chưa thực hiện', PROCESSING: 'Đang xử lý', COMPLETED: 'Đã hoàn thành', NOT_APPLICABLE: 'Không áp dụng' }
export function translationState(doc) {
  if (doc.dich_thuat_cong_chung) return doc.dich_thuat_cong_chung
  const states = ['dich_thuat', 'cong_chung'].filter(key => doc['can_' + key]).map(key => doc[key])
  return !states.length ? 'NOT_APPLICABLE' : states.every(s => s === 'COMPLETED') ? 'COMPLETED' : states.some(s => ['PROCESSING', 'COMPLETED'].includes(s)) ? 'PROCESSING' : 'NOT_STARTED'
}
export const canTranslate = doc => doc.co_the_dich_cong_chung ?? (doc.scan_da_duyet && doc.du_ban && doc.ban_giay_hop_le === true && (doc.can_dich_thuat || doc.can_cong_chung))


// Read the effective workflow state; never equate this step with overall completion.
export function translationStatus(doc) {
  if (!doc || !(doc.can_dich_thuat === true || doc.can_cong_chung === true) || !canTranslate(doc)) return null
  return { NOT_STARTED: 'Chờ dịch thuật công chứng', PROCESSING: 'Đang dịch thuật công chứng', COMPLETED: 'Đã dịch thuật công chứng' }[translationState(doc)] || null
}
