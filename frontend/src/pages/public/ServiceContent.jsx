import { useState } from 'react'
import { parseServiceContent } from './serviceContent.js'
function ContentImage({ image, url }) {
  const [failedUrl, setFailedUrl] = useState(null)
  if (!url || failedUrl === url) return null
  return <figure><img src={url} alt={image.alt || 'Ảnh dịch vụ do HP cung cấp'} loading="lazy" decoding="async" onError={() => setFailedUrl(url)} />
    {image.alt && <figcaption>{image.alt}</figcaption>}</figure>
}
export default function ServiceContent({ value, imageUrls = {}, emphasizeCodes = false, separateProgramLabels = false }) {
  const text = value => emphasizeCodes ? value.split(/(\b(?:D4-1|D2-[123]|D10|E7|F2R)\b)/g).map((part, i) => i % 2 ? <strong className="service-code" key={i}>{part}</strong> : part) : value
  function listText(value) {
    const program = separateProgramLabels && /^(D4-1|D2-[123])(:?)(\s*)(.+)$/.exec(value)
    return program ? <><strong className="service-code service-program-code">{program[1]}{program[2]}</strong>{program[3]}<span className="service-program-label">{program[4]}</span></> : text(value)
  }
  return <div className="hp-service-content">{parseServiceContent(value).map((block, index) => {
    if (block.type === 'images') return <div className="hp-service-gallery" key={index}>
      {block.items.map((image, i) => <ContentImage key={image.path + ':' + i} image={image} url={imageUrls[image.path]} />)}
    </div>
    const Tag = block.type
    return <Tag key={index} {...(Tag === 'ol' ? { start: block.start } : {})}>
      {block.items ? block.items.map((item, i) => <li key={i}>{listText(item)}</li>) : text(block.text)}
    </Tag>
  })}</div>
}