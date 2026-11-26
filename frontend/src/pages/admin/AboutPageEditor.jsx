import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import { ContentSubnav } from './ContentPageEditor.jsx'
import AboutContent from '../public/AboutContent.jsx'
import AboutBlockEditor, { ImageEditor } from './AboutBlockEditor.jsx'
import { newBlock, newPartnerBlock, partnerBlockId, newVisaBlock, visaBlockId } from './aboutEditorData.js'
import './about-editor.css'

const emptyPage = { ma_trang: 'GIOI_THIEU', tieu_de: 'Giới thiệu', tom_tat: '', noi_dung: '', trang_thai: 'AN', cau_truc: null }
function mapImages(structure, fn) {
  if (!structure) return null
  return { ...structure, mo_dau: { anh: fn(structure.mo_dau.anh, 'mo_dau') }, cac_khoi: structure.cac_khoi.map(block => ({ ...block, ...(block.loai === 'anh_noi_dung' ? { anh: fn(block.anh, block.id) } : {}), ...(block.loai === 'luoi_the' ? { cac_the: block.cac_the.map(card => ({ ...card, anh: fn(card.anh, card.id) })) } : {}) })) }
}
function normalize(data) {
  const result = { ...emptyPage, ...data, tom_tat: data?.tom_tat ?? '', noi_dung: data?.noi_dung ?? '' }
  if (result.cau_truc) result.cau_truc = { ...result.cau_truc, cac_khoi: result.cau_truc.cac_khoi.map(block => ({ vi_tri_anh: 'phai', anh: null, cac_the: [], ...block })) }
  return result
}

export default function AboutPageEditor() {
  const [values, setValues] = useState(emptyPage)
  const [saved, setSaved] = useState(emptyPage)
  const [status, setStatus] = useState('loading')
  const [revision, setRevision] = useState(0)
  const [files, setFiles] = useState({})
  const fileRef = useRef({})
  const [busy, setBusy] = useState(false)
  const saving = useRef(false)
  const [errors, setErrors] = useState([])
  const [notice, setNotice] = useState('')
  const [preview, setPreview] = useState(false)
  const [kind, setKind] = useState('anh_noi_dung')
  const dirty = JSON.stringify(values) !== JSON.stringify(saved) || Object.keys(files).length > 0

  useEffect(() => {
    const controller = new AbortController()
    api.get('/noi-dung/trang/theo-ma/GIOI_THIEU', { signal: controller.signal }).then(({ data }) => {
      if (controller.signal.aborted) return
      if (data.success !== true || (data.data !== null && (!data.data?.id || data.data.ma_trang !== 'GIOI_THIEU'))) throw new Error('Invalid content')
      const value = normalize(data.data); setValues(value); setSaved(value); setStatus('ready')
    }).catch(() => { if (!controller.signal.aborted) setStatus('error') })
    return () => controller.abort()
  }, [revision])
  useEffect(() => () => { Object.values(fileRef.current).forEach(item => URL.revokeObjectURL(item.url)) }, [])
  useEffect(() => {
    if (!dirty) return
    const warn = event => { event.preventDefault(); event.returnValue = '' }
    const leave = event => {
      const link = event.target.closest?.('a[href]')
      if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.target === '_blank') return
      const destination = new URL(link.href, window.location.href)
      if (destination.href === window.location.href) return
      if (!window.confirm('Bạn có thay đổi chưa lưu. Rời trang và bỏ các thay đổi này?')) {
        event.preventDefault(); event.stopPropagation()
      }
    }
    window.addEventListener('beforeunload', warn)
    document.addEventListener('click', leave, true)
    return () => { window.removeEventListener('beforeunload', warn); document.removeEventListener('click', leave, true) }
  }, [dirty])

  function updateFiles(next) { fileRef.current = next; setFiles(next) }
  function discard(ids) {
    const next = { ...fileRef.current }
    ids.forEach(id => { if (next[id]) URL.revokeObjectURL(next[id].url); delete next[id] })
    updateFiles(next)
  }
  function chooseFile(id, file, oldImage, onChange) {
    if (file && (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size === 0 || file.size > 4 * 1024 * 1024)) {
      setErrors(['Chọn ảnh JPG, PNG hoặc WebP không quá 4 MB.']); return
    }
    discard([id]); setErrors([]); setNotice('')
    if (file) {
      updateFiles({ ...fileRef.current, [id]: { file, url: URL.createObjectURL(file) } })
      onChange({ duong_dan: null, mo_ta: '', chu_thich: '', hien_thi: 'cover', ...oldImage })
    }
  }
  function change(name, value) { setValues(current => ({ ...current, [name]: value })); setNotice('') }
  function structure(next) { change('cau_truc', next) }
  function updateBlock(index, value) { structure({ ...values.cau_truc, cac_khoi: values.cau_truc.cac_khoi.map((block, i) => i === index ? value : block) }) }
  function addPartnerBlock() {
    if (values.cau_truc.cac_khoi.some(block => block.id === partnerBlockId)) return
    const blocks = [...values.cau_truc.cac_khoi]
    const directionIndex = blocks.findIndex(block => block.id === 'dinh-huong')
    blocks.splice(directionIndex < 0 ? blocks.length : directionIndex, 0, newPartnerBlock())
    structure({ ...values.cau_truc, cac_khoi: blocks })
  }
  function addVisaBlock() {
    if (values.cau_truc.cac_khoi.some(block => block.id === visaBlockId)) return
    const blocks = [...values.cau_truc.cac_khoi]
    const partnerIndex = blocks.findIndex(block => block.id === partnerBlockId)
    const directionIndex = blocks.findIndex(block => block.id === 'dinh-huong')
    blocks.splice(partnerIndex >= 0 ? partnerIndex + 1 : directionIndex >= 0 ? directionIndex : blocks.length, 0, newVisaBlock())
    structure({ ...values.cau_truc, cac_khoi: blocks })
  }
  function moveBlock(index, delta) {
    const blocks = [...values.cau_truc.cac_khoi]; [blocks[index], blocks[index + delta]] = [blocks[index + delta], blocks[index]]
    structure({ ...values.cau_truc, cac_khoi: blocks })
  }
  function cancel() {
    if (dirty && !window.confirm('Bỏ các thay đổi chưa lưu?')) return
    discard(Object.keys(fileRef.current)); setValues(saved); setErrors([]); setNotice(''); setPreview(false)
  }
  async function submit(event) {
    event.preventDefault()
    if (saving.current || status !== 'ready') return
    saving.current = true; setBusy(true); setErrors([]); setNotice('')
    try {
      const payload = new FormData()
      // Do not resend unchanged legacy text: multipart normalizes LF to CRLF.
      // Omitting unchanged fields also preserves null summaries and original whitespace.
      for (const name of ['ma_trang', 'tieu_de', 'tom_tat', 'noi_dung', 'trang_thai']) {
        if (!values.id || values[name] !== saved[name]) payload.append(name, values[name] ?? '')
      }
      if (values.cau_truc) {
        payload.append('cau_truc', JSON.stringify(mapImages(values.cau_truc, image => {
          if (!image) return null
          const { url: _url, ...stored } = image
          return stored
        })))
      }
      Object.entries(files).forEach(([id, value]) => payload.append(`tep_anh[${id}]`, value.file))
      payload.append('anh_can_tai', JSON.stringify(Object.keys(files)))
      if (values.id) payload.append('_method', 'PUT')
      const { data } = await api.post(values.id ? `/noi-dung/trang/${values.id}` : '/noi-dung/trang', payload)
      const next = normalize(data.data); discard(Object.keys(fileRef.current)); setValues(next); setSaved(next); setNotice(data.message)
    } catch (error) {
      const fields = Object.values(error.response?.data?.errors || {}).flat()
      setErrors(fields.length ? fields : [error.response?.status === 413 ? 'Tổng dung lượng ảnh vượt giới hạn máy chủ. Hãy lưu ít ảnh hơn trong mỗi lần.' : error.response?.data?.message || 'Không lưu được nội dung. Kiểm tra kết nối rồi tải lại bản đã lưu trước khi thử lại nếu chưa rõ kết quả.'])
    } finally { saving.current = false; setBusy(false) }
  }
  const previewData = { ...values, cau_truc: mapImages(values.cau_truc, (image, id) => image || files[id] ? { ...image, url: files[id]?.url || image?.url } : null) }
  return <section className="about-admin">
    <div className="admin-page-heading"><div><p className="eyebrow">NỘI DUNG WEBSITE</p><h1>Giới thiệu</h1><p className="text-muted mb-0">Tự sắp xếp câu chuyện, hình ảnh và nội dung của bạn.</p></div><Link className="btn btn-outline-primary btn-sm" to="/admin/noi-dung">Về nội dung website</Link></div>
    <ContentSubnav current="gioi-thieu" />
    {status === 'loading' ? <p role="status">Đang tải nội dung…</p> : status === 'error' ? <div role="alert" className="alert alert-danger">Không tải được nội dung trang. Vui lòng tải lại trước khi chỉnh sửa. <button type="button" className="btn btn-outline-primary btn-sm" onClick={() => { setStatus('loading'); setRevision(value => value + 1) }}>Tải lại nội dung</button></div> : <>
      {notice && <div role="status" className="alert alert-success">{notice}</div>}
      {errors.length > 0 && <div role="alert" className="alert alert-danger"><ul className="mb-0">{errors.map((message, index) => <li key={index}>{message}</li>)}</ul></div>}
      <form onSubmit={submit} aria-busy={busy}>
        <fieldset disabled={busy}>
          <div className="about-editor-panel"><h2>Thông tin trang</h2><div className="row g-3"><div className="col-md-8"><label htmlFor="about-title" className="form-label">Tiêu đề *</label><input id="about-title" className="form-control" required maxLength={255} value={values.tieu_de} onChange={e => change('tieu_de', e.target.value)} /></div><div className="col-md-4"><label htmlFor="about-status" className="form-label">Trạng thái *</label><select id="about-status" className="form-select" value={values.trang_thai} onChange={e => change('trang_thai', e.target.value)}><option value="AN">Ẩn</option><option value="CONG_KHAI">Công khai</option></select></div></div></div>
          <div className="about-editor-panel"><h2>Phần mở đầu</h2><label htmlFor="about-summary" className="form-label">Tóm tắt</label><textarea id="about-summary" className="form-control mb-3" rows={3} maxLength={16000} value={values.tom_tat} onChange={e => change('tom_tat', e.target.value)} />
            {values.cau_truc ? <ImageEditor id="mo_dau" image={values.cau_truc.mo_dau.anh} file={files.mo_dau} onChange={anh => structure({ ...values.cau_truc, mo_dau: { anh } })} onFile={file => chooseFile('mo_dau', file, values.cau_truc.mo_dau.anh, anh => structure({ ...values.cau_truc, mo_dau: { anh } }))} /> : <><p className="text-muted">Trang đang sử dụng nội dung văn bản hiện có. Bạn có thể thêm ảnh và các khối mà vẫn giữ nguyên nội dung này.</p><button type="button" className="btn btn-outline-primary" onClick={() => structure({ phien_ban: 1, mo_dau: { anh: null }, cac_khoi: [] })}>Thiết kế bằng các khối</button></>}
          </div>
          <div className="about-editor-panel"><h2>Nội dung giới thiệu</h2><label htmlFor="about-body" className="form-label">{values.cau_truc ? 'Nội dung giới thiệu' : 'Nội dung *'}</label><textarea id="about-body" className="form-control" rows={8} maxLength={100000} required={!values.cau_truc} value={values.noi_dung} onChange={e => change('noi_dung', e.target.value)} /><p className="form-text">Văn bản này được giữ nguyên khi thêm khối. Chỉ xóa nếu bạn muốn thay bằng nội dung trong các khối.</p></div>
          {values.cau_truc && <div className="about-editor-panel"><h2>Các khối nội dung</h2><p className="text-muted">Chọn cách trình bày phù hợp. Có thể dùng chữ, ảnh kèm chú thích hoặc ảnh và tiêu đề.</p>
            {!values.cau_truc.cac_khoi.some(block => block.id === partnerBlockId) && <div className="alert alert-info">
              <strong>Đối tác tuyển sinh</strong><p className="mb-2">Quản lý tiêu đề, mô tả và 4 ảnh hợp tác theo bố cục 1 ảnh lớn phía trên, 3 ảnh nhỏ phía dưới. Khối mới chỉ được lưu khi bấm Lưu nội dung.</p>
              <button type="button" className="btn btn-outline-primary" onClick={addPartnerBlock}>Thêm khối Đối tác tuyển sinh</button>
            </div>}
            {!values.cau_truc.cac_khoi.some(block => block.id === visaBlockId) && <div className="alert alert-info">
              <strong>Vinh danh học viên đậu visa</strong><p className="mb-2">Thư viện nhiều ảnh, hiển thị ngay sau Đối tác tuyển sinh. Chưa có ảnh vẫn giữ thông báo chờ cập nhật.</p>
              <button type="button" className="btn btn-outline-primary" onClick={addVisaBlock}>Thêm khối Vinh danh học viên đậu visa</button>
            </div>}
            {values.cau_truc.cac_khoi.map((block, index) => <AboutBlockEditor key={block.id} block={block} index={index} count={values.cau_truc.cac_khoi.length} files={files} onFile={chooseFile} onDiscard={discard} onChange={value => updateBlock(index, value)} onMove={delta => moveBlock(index, delta)} onRemove={() => { if (!window.confirm('Xóa khối này khỏi bản đang soạn? Thay đổi chỉ có hiệu lực khi lưu.')) return; discard([block.id, ...block.cac_the.map(card => card.id)]); structure({ ...values.cau_truc, cac_khoi: values.cau_truc.cac_khoi.filter(item => item.id !== block.id) }) }} />)}
            <div className="about-editor-actions"><label htmlFor="about-block-kind" className="visually-hidden">Kiểu khối</label><select id="about-block-kind" className="form-select" value={kind} onChange={e => setKind(e.target.value)}><option value="anh_noi_dung">Ảnh và nội dung</option><option value="luoi_the">Lưới thẻ</option><option value="van_ban">Văn bản nổi bật</option></select><button type="button" className="btn btn-outline-primary" onClick={() => structure({ ...values.cau_truc, cac_khoi: [...values.cau_truc.cac_khoi, newBlock(kind)] })}>Thêm khối</button></div>
          </div>}
          <div className="about-editor-save"><p className="small text-muted">{values.trang_thai === 'CONG_KHAI' ? 'Lưu thành công sẽ cập nhật ngay nội dung công khai.' : 'Trang đang ẩn. Nội dung đã lưu chỉ hiển thị công khai khi bạn chọn Công khai.'}{dirty && ' Có thay đổi chưa lưu.'}</p><div className="about-editor-actions"><button type="submit" className="btn btn-primary">{busy ? 'Đang lưu…' : 'Lưu nội dung'}</button><button type="button" className="btn btn-outline-primary" onClick={() => setPreview(value => !value)}>{preview ? 'Đóng xem trước' : 'Xem trước'}</button><button type="button" className="btn btn-outline-secondary" onClick={cancel}>Hủy thay đổi</button></div></div>
        </fieldset>
      </form>
      {preview && <section className="about-preview" aria-label="Xem trước Giới thiệu"><div className="about-preview-label">Xem trước · Chưa lưu lên website</div><AboutContent data={previewData} presentation="hp" /></section>}
    </>}
  </section>
}
