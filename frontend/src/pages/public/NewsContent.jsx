import { createElement } from 'react'
import { readNews, tags, safeHref, imagePath } from './newsContent.js'
import './news.css'
export default function NewsContent({ body, urls = {} }) {
  function render(nodes, depth = 0) {
    if (depth > 20) return null
    return nodes.map((n,i) => {
      if (n.type === 'text') return n.text
      if (n.type === 'br') return <br key={i}/>
      if (n.type === 'image') return imagePath.test(n.path) && urls[n.path] ? <figure key={i}><img src={urls[n.path]} alt={n.alt || ''} loading="lazy"/>{n.caption && <figcaption>{n.caption}</figcaption>}</figure> : null
      if (!tags.has(n.type)) return null
      const props = { key:i }
      if (n.type === 'a') { if (!safeHref(n.href)) return <span key={i}>{render(n.children || [],depth+1)}</span>; props.href=n.href; props.rel='noopener noreferrer' }
      if (['td','th'].includes(n.type)) { props.colSpan=Math.min(30,n.colspan || 1); props.rowSpan=Math.min(30,n.rowspan || 1) }
      const content=createElement(n.type === 'h1' ? 'h2' : n.type,props,render(n.children || [],depth+1))
      return n.type === 'table' ? <div className="hp-news-table" key={i}>{content}</div> : content
    })
  }
  return <div className="hp-news-body">{render(readNews(body).content)}</div>
}
