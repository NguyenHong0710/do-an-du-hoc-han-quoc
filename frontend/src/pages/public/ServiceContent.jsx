import { useState } from 'react'
import { parseServiceContent } from './serviceContent.js'
function ContentImage({ image, url }) {
  const [failedUrl, setFailedUrl] = useState(null)
  if (!url || failedUrl === url) return null
  return <figure><img src={url} alt={image.alt || 'Ảnh dịch vụ do HP cung cấp'} loading="lazy" decoding="async" onError={() => setFailedUrl(url)} />
    {image.alt && <figcaption>{image.alt}</figcaption>}</figure>
}
export default function ServiceContent({ value, imageUrls = {} }) {
  return <div className="hp-service-content">{parseServiceContent(value).map((block, index) => {
    if (block.type === 'images') return <div className="hp-service-gallery" key={index}>
      {block.items.map((image, i) => <ContentImage key={image.path + ':' + i} image={image} url={imageUrls[image.path]} />)}
    </div>
    const Tag = block.type
    return <Tag key={index} {...(Tag === 'ol' ? { start: block.start } : {})}>
      {block.items ? block.items.map((item, i) => <li key={i}>{item}</li>) : block.text}
    </Tag>
  })}</div>
}