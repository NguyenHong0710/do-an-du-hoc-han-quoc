export const NEWS_FORMAT = 'hp-news-v1'
export const imagePath = /^(?:tin-tuc\/(?:noi-dung\/)?[a-zA-Z0-9]{40,64}\.(?:jpg|jpeg|png|webp)|tam-[a-f0-9]{32})$/
export const tags = new Set(['p','h1','h2','h3','h4','h5','h6','strong','em','u','s','ul','ol','li','blockquote','a','table','thead','tbody','tr','th','td'])
export const safeHref = value => typeof value === 'string' && /^https?:\/\/[^\s<>]+$/i.test(value)
export function readNews(body = '') {
  try { const doc = JSON.parse(body); if (doc?.format === NEWS_FORMAT && Array.isArray(doc.content)) return doc } catch { /* legacy text */ }
  return { format: NEWS_FORMAT, content: String(body || '').split(/\r?\n\s*\r?\n/).map(text => ({ type: 'p', children: [{ type: 'text', text }] })) }
}
export function imageReferences(nodes) { return nodes.flatMap(n => n.type === 'image' ? [n.path] : imageReferences(n.children || [])) }
export function newsText(body) {
  const walk = nodes => nodes.map(n => n.type === 'text' ? n.text : n.type === 'br' ? '\n' : n.type === 'image' ? '' : walk(n.children || []) + (['p','li','h1','h2','h3'].includes(n.type) ? '\n' : '')).join('')
  return walk(readNews(body).content)
}
const escape = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]))
// Only our constrained document is serialized. Raw pasted/source HTML never enters the UI.
export function newsHtml(nodes, urls = {}) {
  return nodes.map(n => {
    if (n.type === 'text') return escape(n.text).replace(/\n/g, '<br>')
    if (n.type === 'br') return '<br>'
    if (n.type === 'image') return imagePath.test(n.path) && urls[n.path] ? '<figure contenteditable="false" data-asset="'+escape(n.path)+'" data-alt="'+escape(n.alt || '')+'" data-caption="'+escape(n.caption || '')+'"><img src="'+escape(urls[n.path])+'" alt="'+escape(n.alt || '')+'">'+(n.caption ? '<figcaption>'+escape(n.caption)+'</figcaption>' : '')+'</figure>' : ''
    if (!tags.has(n.type)) return ''
    const href = n.type === 'a' && safeHref(n.href) ? ' href="'+escape(n.href)+'" rel="noopener noreferrer"' : ''
    const span = ['td','th'].includes(n.type) ? ['colspan','rowspan'].map(k => Number.isInteger(n[k]) && n[k] > 1 && n[k] <= 30 ? ' '+k+'="'+n[k]+'"' : '').join('') : ''
    return '<'+n.type+href+span+'>'+newsHtml(n.children || [], urls)+'</'+n.type+'>'
  }).join('')
}
export function nodesFromDom(root, allowImages = true) {
  function convert(node) {
    if (node.nodeType === 3) return [{ type: 'text', text: node.textContent }]
    if (node.nodeType !== 1) return []
    const tag = node.tagName.toLowerCase()
    if (['script','style','iframe','object','embed','input','button','svg'].includes(tag)) return []
    if (tag === 'figure' && node.dataset.asset) return allowImages && imagePath.test(node.dataset.asset) ? [{ type:'image',path:node.dataset.asset,alt:node.dataset.alt || '',caption:node.dataset.caption || '' }] : []
    if (tag === 'img') return [] // Images only enter via the local file picker.
    if (tag === 'br') return [{type:'br'}]
    let type = ({ b:'strong', i:'em', div:'p', font:'span' })[tag] || tag
    let children = [...node.childNodes].flatMap(convert)
    if (node.style?.fontWeight === 'bold' || Number(node.style?.fontWeight) >= 600) children = [{ type:'strong',children }]
    if (node.style?.fontStyle === 'italic') children = [{ type:'em',children }]
    if (!tags.has(type) || (type === 'a' && !safeHref(node.getAttribute('href')))) return children
    const result = { type, children }
    if (type === 'a') result.href = node.getAttribute('href')
    for (const k of ['colspan','rowspan']) if (['td','th'].includes(type) && Number(node.getAttribute(k)) > 1) result[k] = Math.min(30, Number(node.getAttribute(k)))
    return [result]
  }
  return [...root.childNodes].flatMap(convert)
}
