import { useEffect, useRef, useState } from 'react'
import { insertServiceImages, serviceImageLine, serviceImageReferences } from '../public/serviceImages.js'

const maxFile = 4 * 1024 * 1024, maxBatch = 12 * 1024 * 1024
export default function useServiceImages({ value, onChange, textareaRef, existingUrls = {}, coverFile }) {
  const [pending, setPending] = useState({}), [error, setError] = useState(''), [uploading, setUploading] = useState(false)
  const [grouped, setGrouped] = useState(true)
  const picker = useRef(null), intent = useRef(null), urls = useRef(new Set()), mounted = useRef(true)
  const images = serviceImageReferences(value)
  const files = Object.fromEntries(images.filter(image => pending[image.path]).map(image => [image.path, pending[image.path].file]))
  const imageUrls = { ...existingUrls, ...Object.fromEntries(Object.entries(pending).map(([key, item]) => [key, item.url])) }
  useEffect(() => {
    mounted.current = true
    const allocated = urls.current
    return () => { mounted.current = false; for (const url of allocated) URL.revokeObjectURL(url); allocated.clear() }
  }, [])
  useEffect(() => {
    const used = new Set(serviceImageReferences(value).map(image => image.path))
    setPending(current => {
      const removed = Object.keys(current).filter(key => !used.has(key))
      if (!removed.length) return current
      const next = { ...current }
      for (const key of removed) { URL.revokeObjectURL(next[key].url); urls.current.delete(next[key].url); delete next[key] }
      return next
    })
  }, [value])
  function select(image = null) {
    setError('')
    intent.current = image ? { image } : { cursor: textareaRef.current?.selectionStart ?? value.length }
    picker.current.multiple = !image
    picker.current.value = ''
    picker.current.click()
  }
  function rewrite(image, text) { onChange(value.slice(0, image.start) + text + value.slice(image.end)) }
  async function choose(event) {
    const chosen = [...event.target.files], action = intent.current || { cursor: value.length }
    if (!chosen.length) return
    const allocated = []
    setUploading(true); setError('')
    try {
      if (action.image && chosen.length !== 1) throw new Error('Chọn một ảnh để thay ảnh hiện tại.')
      if (images.length - (action.image ? 1 : 0) + chosen.length > 12) throw new Error('Mỗi dịch vụ hỗ trợ tối đa 12 ảnh trong nội dung.')
      const active = Object.entries(files).filter(([key]) => !action.image || key !== action.image.path || images.filter(i => i.path === key).length > 1)
      const bytes = chosen.reduce((n, f) => n + f.size, coverFile?.size || 0) + active.reduce((n, [, f]) => n + f.size, 0)
      if (bytes > maxBatch) throw new Error('Tổng ảnh mới trong mỗi lần lưu không được vượt quá 12 MB, gồm cả ảnh đại diện.')
      for (const file of chosen) {
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || !/\.(jpe?g|png|webp)$/i.test(file.name) || file.size > maxFile) {
          throw new Error('Chọn ảnh JPG, PNG hoặc WebP không quá 4 MB mỗi ảnh.')
        }
        const url = URL.createObjectURL(file); allocated.push(url)
        const image = new Image(); image.src = url
        try { await image.decode() } catch { throw new Error('Không đọc được ảnh. Vui lòng chọn tệp ảnh hợp lệ.') }
        if (image.naturalWidth > 6000 || image.naturalHeight > 6000) throw new Error('Mỗi chiều ảnh không được vượt quá 6000 px.')
      }
      if (!mounted.current) return
      const additions = {}, lines = chosen.map((file, i) => {
        const key = 'tam-' + crypto.randomUUID().replaceAll('-', '')
        additions[key] = { file, url: allocated[i] }; urls.current.add(allocated[i])
        return serviceImageLine(key, action.image?.alt || '')
      })
      setPending(current => ({ ...current, ...additions }))
      if (action.image) rewrite(action.image, lines[0])
      else {
        const next = insertServiceImages(value, action.cursor, lines, grouped)
        onChange(next.value)
        requestAnimationFrame(() => { textareaRef.current?.focus(); textareaRef.current?.setSelectionRange(next.cursor, next.cursor) })
      }
    } catch (failure) { if (mounted.current) setError(failure.message) }
    finally {
      for (const url of allocated) if (!urls.current.has(url)) URL.revokeObjectURL(url)
      if (mounted.current) setUploading(false)
      event.target.value = ''
    }
  }
  const toolbar = <>
    <button type="button" className="btn btn-outline-primary" onClick={() => select()}>Chèn ảnh</button>
    <input ref={picker} type="file" hidden accept="image/jpeg,image/png,image/webp" multiple onChange={choose} aria-label="Chọn ảnh nội dung" />
  </>
  const editor = <div className="service-inline-editor">
    <label className="service-image-group-option"><input type="checkbox" checked={grouped} onChange={e => setGrouped(e.target.checked)} /> Gộp các ảnh được chọn thành một nhóm</label>
    <p className="form-text">Đặt con trỏ trong nội dung rồi chọn Chèn ảnh. Có thể chọn nhiều ảnh từ máy tính. Bỏ chọn gộp để hiển thị từng ảnh riêng. Tối đa 12 ảnh, mỗi ảnh 4 MB và 6000 × 6000 px; tổng ảnh mới tối đa 12 MB mỗi lần lưu.</p>
    {uploading && <p role="status">Đang kiểm tra ảnh…</p>}
    {error && <p className="text-danger" role="alert">{error}</p>}
    {images.length > 0 && <><h3>Ảnh trong nội dung</h3><p className="form-text">Ảnh theo thứ tự trong bài. Thay đổi chỉ được lưu khi bấm Lưu dịch vụ.</p>
      <div className="service-inline-image-list">{images.map((image, index) => <article className="service-inline-image-card" key={index} aria-label={'Ảnh nội dung ' + (index + 1)}>
        {imageUrls[image.path] && <img src={imageUrls[image.path]} alt={image.alt || 'Ảnh nội dung ' + (index + 1)} />}
        <label htmlFor={'service-image-alt-' + index}>Mô tả ảnh {index + 1}</label>
        <input id={'service-image-alt-' + index} className="form-control" maxLength={200} value={image.alt} onChange={e => rewrite(image, serviceImageLine(image.path, e.target.value))} />
        <div className="service-editor-image-actions"><button type="button" className="btn btn-outline-primary btn-sm" onClick={() => select(image)}>Thay ảnh {index + 1}</button>
          <button type="button" className="btn btn-outline-danger btn-sm" onClick={() => rewrite(image, '')}>Xóa ảnh {index + 1}</button></div>
      </article>)}</div></>}
  </div>
  return { toolbar, editor, files, imageUrls, uploading }
}