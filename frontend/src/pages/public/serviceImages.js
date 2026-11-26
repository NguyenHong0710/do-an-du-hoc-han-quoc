// Deliberately not a general Markdown/HTML image parser. Only Admin uploads qualify.
const imageLine = /^!\[([^\]\r\n]{0,200})\]\((dich-vu\/noi-dung\/[a-zA-Z0-9]{40}\.(?:jpg|jpeg|png|webp)|tam-[a-f0-9]{32})\)$/u
export function readServiceImage(line) {
  const match = imageLine.exec(line)
  return match ? { alt: match[1], path: match[2] } : null
}
export function serviceImageLine(path, alt = '') {
  return `![${alt.replace(/[[\]\r\n]/g, ' ').slice(0, 200)}](${path})`
}
export function serviceImageReferences(value) {
  const images = []
  for (const match of value.matchAll(/[^\r\n]+/g)) {
    const image = readServiceImage(match[0])
    if (image) images.push({ ...image, start: match.index, end: match.index + match[0].length })
  }
  return images
}
export function insertServiceImages(value, cursor, lines, grouped = true) {
  const at = Math.max(0, Math.min(cursor, value.length))
  const before = value.slice(0, at), after = value.slice(at)
  const inserted = (before && !before.endsWith('\n\n') ? (before.endsWith('\n') ? '\n' : '\n\n') : '')
    + lines.join(grouped ? '\n' : '\n\n') + '\n\n'
  return { value: before + inserted + after, cursor: before.length + inserted.length }
}