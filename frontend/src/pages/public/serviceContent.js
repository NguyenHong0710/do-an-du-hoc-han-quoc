import { readServiceImage } from './serviceImages.js'
// Small, explicit text format: headings, paragraphs and flat lists. No HTML execution.
export function parseServiceContent(value = '') {
  const blocks = []
  for (const line of value.replace(/\r\n?/g, '\n').split('\n')) {
    if (!line.trim()) { blocks.push({ type: 'break' }); continue }
    const image = readServiceImage(line)
    if (image) {
      if (blocks.at(-1)?.type === 'images') blocks.at(-1).items.push(image)
      else blocks.push({ type: 'images', items: [image] })
      continue
    }
    const heading = /^(#{2,3})\s+(.+)$/.exec(line)
    const bullet = /^\s*[-*•]\s+(.+)$/.exec(line)
    const ordered = /^\s*(\d+)[.)]\s+(.+)$/.exec(line)
    if (heading) { blocks.push({ type: heading[1].length === 2 ? 'h3' : 'h4', text: heading[2] }); continue }
    const type = bullet ? 'ul' : ordered ? 'ol' : 'p'
    const text = bullet?.[1] ?? ordered?.[2] ?? line
    const last = blocks.at(-1)
    if (last?.type === type) {
      if (type === 'p') last.text += '\n' + text
      else last.items.push(text)
    } else blocks.push(type === 'p' ? { type, text } : { type, start: ordered ? Number(ordered[1]) : undefined, items: [text] })
  }
  return blocks.filter(block => block.type !== 'break')
}
export function formatServiceSelection(value, start, end, type) {
  const from = start === 0 ? 0 : value.lastIndexOf('\n', start - 1) + 1
  const next = value.indexOf('\n', end)
  const to = next === -1 ? value.length : next
  const selected = value.slice(from, to)
  const formatted = selected.split('\n').map((line, index) => {
    if (readServiceImage(line)) return line
    const text = line.replace(/^(?:#{2,3}\s+|\s*[-*•]\s+|\s*\d+[.)]\s+)/, '')
    const prefix = { heading: '## ', subheading: '### ', bullet: '- ', ordered: (index + 1) + '. ', paragraph: '' }[type] ?? ''
    return text.trim() || selected.length === 0 ? prefix + text : line
  }).join('\n')
  return { value: value.slice(0, from) + formatted + value.slice(to), start: from, end: from + formatted.length }
}
