import { newCard, partnerBlockId, partnerImageLabels, visaBlockId } from './aboutEditorData.js'

const names = { anh_noi_dung: 'Ảnh và nội dung', luoi_the: 'Lưới thẻ', van_ban: 'Văn bản nổi bật' }

export function ImageEditor({ id, image, file, onChange, onFile, containOnly = false }) {
  const source = file?.url || image?.url
  function change(name, value) { onChange({ duong_dan: null, mo_ta: '', chu_thich: '', hien_thi: 'cover', ...image, [name]: value }) }
  return <div className="about-image-editor">
    <label htmlFor={`image-${id}`} className="form-label">Ảnh</label>
    <input id={`image-${id}`} className="form-control" type="file" accept="image/jpeg,image/png,image/webp" onChange={e => { const selected = e.target.files?.[0]; e.target.value = ''; if (selected) onFile(selected) }} />
    <p className="form-text">JPG, PNG hoặc WebP · tối đa 4 MB/ảnh. Ảnh chỉ được tải lên khi lưu.</p>
    {source && <div className="about-image-preview"><img src={source} alt={image?.mo_ta || 'Ảnh đang chọn'} style={{ objectFit: containOnly ? 'contain' : image?.hien_thi || 'cover' }} /><button type="button" className="btn btn-outline-danger btn-sm" onClick={() => { onFile(null); onChange(null) }}>Gỡ ảnh</button></div>}
    {(source || image) && <>
      <label htmlFor={`alt-${id}`} className="form-label">Mô tả ảnh *</label><input id={`alt-${id}`} className="form-control" value={image?.mo_ta || ''} maxLength={500} onChange={e => change('mo_ta', e.target.value)} />
      <label htmlFor={`caption-${id}`} className="form-label mt-2">Chú thích dưới ảnh</label><textarea id={`caption-${id}`} className="form-control" rows={2} maxLength={2000} value={image?.chu_thich || ''} onChange={e => change('chu_thich', e.target.value)} />
      {!containOnly && <><label htmlFor={`fit-${id}`} className="form-label mt-2">Cách hiển thị ảnh</label><select id={`fit-${id}`} className="form-select" value={image?.hien_thi || 'cover'} onChange={e => change('hien_thi', e.target.value)}><option value="cover">Lấp đầy khung</option><option value="contain">Hiển thị toàn bộ ảnh</option></select></>}
    </>}
  </div>
}

function CopyFields({ node, onChange, card = false }) {
  return <>
    <label htmlFor={`title-${node.id}`} className="form-label">{card ? 'Tiêu đề thẻ' : 'Tiêu đề khối'}</label><input id={`title-${node.id}`} className="form-control" maxLength={255} value={node.tieu_de || ''} onChange={e => onChange({ ...node, tieu_de: e.target.value })} />
    <label htmlFor={`body-${node.id}`} className="form-label mt-2">{card ? 'Nội dung thẻ' : 'Nội dung khối'}</label><textarea id={`body-${node.id}`} className="form-control" rows={4} maxLength={100000} value={node.noi_dung || ''} onChange={e => onChange({ ...node, noi_dung: e.target.value })} />
  </>
}

export default function AboutBlockEditor({ block, index, count, files, onChange, onFile, onMove, onRemove, onDiscard }) {
  const partner = block.id === partnerBlockId
  const visa = block.id === visaBlockId
  function updateCard(id, card) { onChange({ ...block, cac_the: block.cac_the.map(item => item.id === id ? card : item) }) }
  function moveCard(index, delta) {
    const cards = [...block.cac_the]; [cards[index], cards[index + delta]] = [cards[index + delta], cards[index]]
    onChange({ ...block, cac_the: cards })
  }
  return <div className="about-block-editor" data-block-id={block.id}>
    <div className="about-block-toolbar"><span><strong>Khối {index + 1}</strong> · {partner ? 'Đối tác tuyển sinh' : visa ? 'Vinh danh học viên đậu visa' : names[block.loai]}</span><div className="about-editor-actions"><button type="button" className="btn btn-outline-primary btn-sm" aria-label={`Đưa khối ${index + 1} lên`} disabled={index === 0} onClick={() => onMove(-1)}>↑</button><button type="button" className="btn btn-outline-primary btn-sm" aria-label={`Đưa khối ${index + 1} xuống`} disabled={index === count - 1} onClick={() => onMove(1)}>↓</button><button type="button" className="btn btn-outline-danger btn-sm" onClick={onRemove}>Xóa khối</button></div></div>
    <details open><summary>{block.tieu_de || names[block.loai]}{!block.hien && <span className="badge text-bg-secondary ms-2">Đang ẩn</span>}</summary><div className="about-block-fields">
      <label className="form-check mb-3"><input className="form-check-input" type="checkbox" checked={block.hien} onChange={e => onChange({ ...block, hien: e.target.checked })} /><span className="form-check-label">Hiển thị khối</span></label>
      <CopyFields node={block} onChange={onChange} />
      {block.loai === 'anh_noi_dung' && <><label htmlFor={`position-${block.id}`} className="form-label mt-3">Vị trí ảnh trên desktop</label><select id={`position-${block.id}`} className="form-select mb-3" value={block.vi_tri_anh} onChange={e => onChange({ ...block, vi_tri_anh: e.target.value })}><option value="phai">Bên phải</option><option value="trai">Bên trái</option></select><ImageEditor id={block.id} image={block.anh} file={files[block.id]} onChange={anh => onChange({ ...block, anh })} onFile={file => onFile(block.id, file, block.anh, anh => onChange({ ...block, anh }))} /></>}
      {block.loai === 'luoi_the' && !partner && !visa && <div className="about-card-editors">{block.cac_the.map((card, i) => <fieldset className="about-card-editor" key={card.id}><legend>Thẻ {i + 1}</legend><CopyFields node={card} card onChange={value => updateCard(card.id, value)} /><ImageEditor id={card.id} image={card.anh} file={files[card.id]} onChange={anh => updateCard(card.id, { ...card, anh })} onFile={file => onFile(card.id, file, card.anh, anh => updateCard(card.id, { ...card, anh }))} /><div className="about-editor-actions mt-3"><button type="button" className="btn btn-outline-primary btn-sm" disabled={i === 0} onClick={() => moveCard(i, -1)}>Đưa thẻ lên</button><button type="button" className="btn btn-outline-primary btn-sm" disabled={i === block.cac_the.length - 1} onClick={() => moveCard(i, 1)}>Đưa thẻ xuống</button><button type="button" className="btn btn-outline-danger btn-sm" onClick={() => { onDiscard([card.id]); onChange({ ...block, cac_the: block.cac_the.filter(item => item.id !== card.id) }) }}>Xóa thẻ</button></div></fieldset>)}<button type="button" className="btn btn-outline-primary" onClick={() => onChange({ ...block, cac_the: [...block.cac_the, newCard()] })}>Thêm thẻ</button></div>}
      {visa && <div className="about-card-editors about-visa-editors">
        <div className="alert alert-info">Chỉ chọn ảnh thật đã được học viên cho phép công khai. Che số hộ chiếu, ngày sinh, mã định danh và các thông tin nhạy cảm trước khi chọn ảnh. Không nhập thông tin nhạy cảm vào mô tả hoặc chú thích. Hệ thống không tự che thông tin. Ảnh chỉ được tải lên khi bấm Lưu nội dung.</div>
        {block.cac_the.length === 0 && <p className="text-muted">Chưa có ảnh. Khối vẫn hiển thị thông báo chờ cập nhật trên website.</p>}
        {block.cac_the.map((card, i) => <fieldset className="about-card-editor" key={card.id}>
          <legend>Ảnh visa {i + 1}</legend>
          <ImageEditor id={card.id} image={card.anh} file={files[card.id]} containOnly
            onChange={anh => updateCard(card.id, { ...card, anh: anh ? { ...anh, hien_thi: 'contain' } : null })}
            onFile={file => onFile(card.id, file, card.anh, anh => updateCard(card.id, { ...card, anh: { ...anh, hien_thi: 'contain' } }))} />
          <div className="about-editor-actions mt-3">
            <button type="button" className="btn btn-outline-primary btn-sm" disabled={i === 0} onClick={() => moveCard(i, -1)}>Đưa ảnh lên</button>
            <button type="button" className="btn btn-outline-primary btn-sm" disabled={i === block.cac_the.length - 1} onClick={() => moveCard(i, 1)}>Đưa ảnh xuống</button>
            <button type="button" className="btn btn-outline-danger btn-sm" onClick={() => { onDiscard([card.id]); onChange({ ...block, cac_the: block.cac_the.filter(item => item.id !== card.id) }) }}>Xóa ảnh</button>
          </div>
        </fieldset>)}
        <button type="button" className="btn btn-outline-primary" onClick={() => onChange({ ...block, cac_the: [...block.cac_the, { ...newCard(), tieu_de: 'Ảnh học viên đậu visa' }] })}>Thêm ảnh visa</button>
        <p className="form-text">Không giới hạn ở 4 ảnh. Có thể lưu nhiều đợt nếu tổng dung lượng vượt giới hạn máy chủ.</p>
      </div>}
      {partner && <div className="about-card-editors about-partner-editors">
        <p className="form-text">Ảnh đầu tiên nằm ở khung lớn phía trên; ba ảnh tiếp theo nằm từ trái sang phải phía dưới. Ảnh hiển thị toàn bộ để giữ rõ người và nội dung. Có thể lưu từng ảnh, vị trí chưa có ảnh sẽ được giữ trống.</p>
        {block.cac_the.map((card, i) => <fieldset className="about-card-editor" key={card.id}>
          <legend>{partnerImageLabels[i] || `Ảnh hợp tác ${i + 1}`}</legend>
          <ImageEditor id={card.id} image={card.anh} file={files[card.id]} containOnly
            onChange={anh => updateCard(card.id, { ...card, anh: anh ? { ...anh, hien_thi: 'contain' } : null })}
            onFile={file => onFile(card.id, file, card.anh, anh => updateCard(card.id, { ...card, anh: { ...anh, hien_thi: 'contain' } }))} />
        </fieldset>)}
      </div>}
    </div></details>
  </div>
}
