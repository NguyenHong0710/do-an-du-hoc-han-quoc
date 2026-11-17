// Only allow a return to public pages; never trust an external redirect URL.
export function chatReturn(value) {
  if (typeof value !== 'string' || value.includes('\\') || !/^\/(?:$|(?:truong-hoc|so-sanh-truong|gioi-thieu|dich-vu|tin-tuc|lien-he)(?:[/?#]|$)|[?#])/.test(value)) return null
  return value
}
