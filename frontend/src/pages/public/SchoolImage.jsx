import { useState } from 'react'

export default function SchoolImage({ school }) {
  const [failedUrl, setFailedUrl] = useState(null)
  return school.hinh_anh_url && failedUrl !== school.hinh_anh_url
    ? <img className="public-school-image" src={school.hinh_anh_url} alt={school.ten_truong} loading="lazy" onError={() => setFailedUrl(school.hinh_anh_url)} />
    : <div className="public-school-image public-school-image-empty">Chưa có hình ảnh trường</div>
}
