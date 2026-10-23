const VIETNAM_OFFSET_MS = 7 * 60 * 60 * 1000

// datetime-local has no timezone. Always use Vietnam time, not the device zone.
export function vietnamDate(value) {
  if (!value) return ''
  return new Date(new Date(value).getTime() + VIETNAM_OFFSET_MS).toISOString().slice(0, 19)
}

export function utcFromVietnam(value) {
  if (!value) return null
  return new Date(`${value}+07:00`).toISOString().slice(0, 19).replace('T', ' ')
}
