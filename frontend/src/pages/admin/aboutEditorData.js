export const newCard = () => ({ id: crypto.randomUUID(), tieu_de: '', noi_dung: '', anh: null })
export const newBlock = (loai) => ({ ...newCard(), loai, hien: true, vi_tri_anh: 'phai', cac_the: [] })
