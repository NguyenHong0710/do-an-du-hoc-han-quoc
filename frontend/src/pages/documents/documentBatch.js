export const canReview = doc => !doc.can_ra_soat_file_cu && ['SUBMITTED', 'PROCESSING'].includes(doc.trang_thai) && doc.phien_ban_hien_tai?.trang_thai_duyet === 'CHO_DUYET'
export const canReceive = doc => doc.tiep_nhan?.scan_da_duyet && doc.tiep_nhan.da_yeu_cau_ban_giay
  && doc.tiep_nhan.so_ban_can_nop !== 0
  && !(doc.tiep_nhan.du_ban && doc.tiep_nhan.ban_giay_hop_le)
export const canUpload = doc => !doc.can_ra_soat_file_cu && ['NOT_SUBMITTED', 'NEEDS_SUPPLEMENT'].includes(doc.trang_thai)
export const copyNames = { BAN_GOC: 'Bản gốc', BAN_SAO_CONG_CHUNG: 'Bản sao công chứng', BAN_SAO: 'Bản sao' }
export const copyName = value => copyNames[value] || value


export function paperStatus(paper) {
  const labels={DA_NHAN_DU:'Đã nhận đủ bản giấy',MOT_PHAN:'Chưa nhận đủ bản giấy',CHO_XAC_NHAN_HOP_LE:'Chờ xác nhận hợp lệ',CHUA_NOP:'Chờ nộp bản giấy',KHONG_AP_DUNG:'Không yêu cầu'}
  return labels[paper?.trang_thai_ban_giay_hieu_luc] || (paper?.du_ban&&paper?.ban_giay_hop_le?'Đã nhận đủ bản giấy':(paper?.so_ban_da_nhan??0)>0?'Chưa nhận đủ bản giấy':'Chờ nộp bản giấy')
}

// Keep retired physical-copy names out of cached legacy modal data as well.
export const isRetiredCopyType = value => ['bandichthuat', 'dichthuat'].includes(String(value).normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/gi, 'd').toLowerCase().replace(/[^a-z0-9]/g, ''))
export const paperCopies = doc => (doc.tiep_nhan?.ban_giay || []).filter(copy => !isRetiredCopyType(copy.loai_ban))
