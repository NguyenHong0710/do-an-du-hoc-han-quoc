export const newCard = () => ({ id: crypto.randomUUID(), tieu_de: '', noi_dung: '', anh: null })
export const newBlock = (loai) => ({ ...newCard(), loai, hien: true, vi_tri_anh: 'phai', cac_the: [] })

export const visaBlockId = 'vinh-danh-visa'
export const newVisaBlock = () => ({
  ...newBlock('luoi_the'),
  id: visaBlockId,
  tieu_de: 'TIN VUI VISA – CHÚC MỪNG CÁC HỌC VIÊN HP!',
  noi_dung: 'Mỗi tấm visa là một cột mốc đáng nhớ trên hành trình chinh phục giấc mơ du học Hàn Quốc.',
})

export const partnerBlockId = 'doi-tac-tuyen-sinh'
export const partnerImageLabels = ['Ảnh lớn phía trên', 'Ảnh nhỏ bên trái', 'Ảnh nhỏ ở giữa', 'Ảnh nhỏ bên phải']

// A preset of the existing grid block; no new fields or backend schema.
export const newPartnerBlock = () => ({
  ...newBlock('luoi_the'),
  id: partnerBlockId,
  tieu_de: 'ĐỐI TÁC TUYỂN SINH CHÍNH THỨC CỦA CÁC TRƯỜNG TOP HÀN QUỐC!',
  cac_the: partnerImageLabels.map(tieu_de => ({ ...newCard(), tieu_de })),
})
