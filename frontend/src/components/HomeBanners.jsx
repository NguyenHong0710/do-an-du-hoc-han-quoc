import { useEffect, useState } from 'react'
import api from '../api/client.js'

export default function HomeBanners() {
  const [banners, setBanners] = useState([])
  const [status, setStatus] = useState('loading')

  useEffect(() => {
    const controller = new AbortController()
    api.get('/public/banner', { signal: controller.signal }).then(({ data }) => {
      if (controller.signal.aborted) return
      setBanners(data.data.items)
      setStatus('ready')
    }).catch((error) => {
      if (error.code !== 'ERR_CANCELED') setStatus('error')
    })
    return () => controller.abort()
  }, [])

  if (status === 'loading') return <div className="container py-3 text-muted small" role="status">Đang tải Banner…</div>
  if (status === 'error') return <div className="container py-3 text-muted small" role="status">Chưa tải được Banner. Bạn vẫn có thể khám phá trang chủ bên dưới.</div>
  if (!banners.length) return null

  return <section className="home-banners container" aria-label="Thông tin nổi bật từ HP">
    {banners.map((banner) => {
      const image = <img src={banner.hinh_anh_url} alt={banner.tieu_de || ''} />
      return <figure className="home-banner" key={banner.id}>
        {banner.lien_ket ? <a href={banner.lien_ket}>{image}</a> : image}
        {banner.tieu_de && <figcaption>{banner.tieu_de}</figcaption>}
      </figure>
    })}
  </section>
}
