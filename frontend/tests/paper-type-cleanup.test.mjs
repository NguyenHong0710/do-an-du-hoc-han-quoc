import test from 'node:test'
import assert from 'node:assert/strict'
import { copyNames, isRetiredCopyType, paperCopies } from '../src/pages/documents/documentBatch.js'

test('retired translation names are rejected across legacy spellings', () => {
  for (const value of ['bản dịch thuật','BẢN DỊCH THUẬT','BAN_DICH_THUAT','ban-dich-thuat','  bản   dịch thuật  ','DICH_THUAT','bản dịch thuật'.normalize('NFD')]) assert.equal(isRetiredCopyType(value), true)
  for (const value of [...Object.keys(copyNames), 'Bản công chứng']) assert.equal(isRetiredCopyType(value), false)
})
test('cached copy data removes only the retired type without changing the source', () => {
  const doc = { tiep_nhan: { ban_giay: [{loai_ban:'Bản công chứng',so_da_nhan:4}, {loai_ban:'bản dịch thuật',so_da_nhan:0}] } }
  const before = structuredClone(doc)
  assert.deepEqual(paperCopies(doc), [doc.tiep_nhan.ban_giay[0]])
  assert.deepEqual(doc, before)
  assert.deepEqual(paperCopies({}), [])
  assert.deepEqual(Object.keys(copyNames), ['BAN_GOC','BAN_SAO_CONG_CHUNG','BAN_SAO'])
})
