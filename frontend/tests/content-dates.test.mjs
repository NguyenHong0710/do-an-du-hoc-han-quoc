import assert from 'node:assert/strict'
import { test } from 'node:test'
import { vietnamDate, utcFromVietnam } from '../src/pages/admin/contentDates.js'

test('Vietnam publish time converts to UTC and preserves existing seconds and date boundaries', () => {
  assert.equal(vietnamDate(null), '')
  assert.equal(utcFromVietnam(''), null)
  assert.equal(utcFromVietnam('2026-10-16T17:00'), '2026-10-16 10:00:00')
  assert.equal(vietnamDate('2026-10-16T10:00:37.000000Z'), '2026-10-16T17:00:37')
  assert.equal(utcFromVietnam(vietnamDate('2026-10-16T10:00:37.000000Z')), '2026-10-16 10:00:37')
  assert.equal(vietnamDate('2026-12-31T20:30:45Z'), '2027-01-01T03:30:45')
  assert.equal(utcFromVietnam('2027-01-01T03:30:45'), '2026-12-31 20:30:45')
})
