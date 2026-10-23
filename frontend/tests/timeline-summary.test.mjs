import assert from 'node:assert/strict'
import { test } from 'node:test'
import { hasPercent, percent, stageCounts } from '../src/pages/timeline/tienDo.js'

test('Unknown/invalid progress never becomes a percentage; an explicit zero is valid', () => {
  for (const value of [null, undefined, '', '50', NaN, Infinity, -1, 101]) {
    assert.equal(hasPercent(value), false)
    assert.equal(percent(value), 'Chưa xác định')
  }
  assert.equal(percent(0), '0%')
  assert.equal(percent(100), '100%')
  assert.equal(percent(100 / 13), '7,69%')
})

test('Main-stage counts exclude children, exemptions and unknown statuses from completion', () => {
  const counts = stageCounts([
    { trang_thai_hieu_luc: 'PROCESSING', buoc_con: [{ trang_thai_hieu_luc: 'COMPLETED' }] },
    { trang_thai_hieu_luc: 'COMPLETED' },
    { trang_thai_hieu_luc: 'NOT_APPLICABLE' },
    { trang_thai_hieu_luc: null },
    { trang_thai_hieu_luc: 'NEEDS_SUPPLEMENT' },
  ])
  assert.deepEqual(counts, { NOT_STARTED: 0, PROCESSING: 1, COMPLETED: 1, NEEDS_SUPPLEMENT: 1, NOT_APPLICABLE: 1 })
})
