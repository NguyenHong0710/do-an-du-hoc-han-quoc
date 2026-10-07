export const comparePath = '/so-sanh-truong'

export function positiveId(value) {
  const text = String(value ?? '')
  const number = Number(text)
  return /^[1-9]\d*$/.test(text) && Number.isSafeInteger(number) ? number : null
}

export function readSchoolIds(params) {
  const raw = params.getAll('schools').join(',')
  const parts = raw ? raw.split(',') : []
  const valid = parts.map(positiveId).filter((id) => id !== null)
  const ids = [...new Set(valid)].slice(0, 3)
  return { ids, warning: params.getAll('schools').length > 1 || parts.length !== ids.length }
}

export function comparisonParams(params) {
  const next = new URLSearchParams()
  const { ids } = readSchoolIds(params)
  if (ids.length) next.set('schools', ids.join(','))
  for (const key of ['he', 'programs']) {
    if (params.get(key)) next.set(key, params.get(key))
  }
  return next
}

export function comparisonLink(path, params) {
  const query = comparisonParams(params).toString()
  return query ? `${path}?${query}` : path
}

export function toggleSchoolParams(params, id) {
  const { ids } = readSchoolIds(params)
  if (!positiveId(id) || (!ids.includes(id) && ids.length === 3)) return null
  const selected = ids.includes(id) ? ids.filter((value) => value !== id) : [...ids, id]
  const next = new URLSearchParams(params)
  next.delete('schools')
  if (selected.length) next.set('schools', selected.join(','))
  next.delete('programs')
  if (!selected.length) next.delete('he')
  return next
}

export function comparableSystems(schools) {
  const systems = new Map()
  for (const school of schools) {
    const seen = new Set()
    for (const program of school.chuong_trinh) {
      const system = program.he_du_hoc
      if (!system || seen.has(system.id)) continue
      seen.add(system.id)
      const entry = systems.get(system.id) || { ...system, count: 0 }
      entry.count += 1
      systems.set(system.id, entry)
    }
  }
  return [...systems.values()].filter((system) => system.count >= 2).sort((a, b) => a.ma_he.localeCompare(b.ma_he))
}

// Each URL pair is schoolId:programId; the API data must still validate ownership/system.
export function readProgramIds(params, schoolIds) {
  const programs = new Map()
  let warning = params.getAll('programs').length > 1
  const raw = params.getAll('programs').join(',')
  for (const pair of raw ? raw.split(',') : []) {
    const parts = pair.split(':')
    const school = positiveId(parts[0])
    const program = positiveId(parts[1])
    if (parts.length !== 2 || !schoolIds.includes(school) || !program || programs.has(school)) {
      warning = true
      if (schoolIds.includes(school)) programs.set(school, null)
    } else programs.set(school, program)
  }
  return { programs, warning }
}

export function resolveProgram(school, systemId, requested) {
  const options = school.chuong_trinh.filter((program) => program.he_du_hoc?.id === systemId)
  if (requested.has(school.id)) {
    const program = options.find((item) => item.id === requested.get(school.id)) || null
    return { options, program, invalid: !program }
  }
  return { options, program: options.length === 1 ? options[0] : null, invalid: false }
}

export function intakeLabel(program) {
  return `Kỳ tháng ${String(program.thang_nhap_hoc).padStart(2, '0')}/${program.nam_tuyen_sinh}`
}

export function differentIntakes(programs) {
  return new Set(programs.filter(Boolean).map((p) => `${p.nam_tuyen_sinh}-${p.thang_nhap_hoc}`)).size > 1
}
