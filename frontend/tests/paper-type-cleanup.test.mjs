import test from 'node:test'
import assert from 'node:assert/strict'
import { canReceive, paperStatus } from '../src/pages/documents/documentBatch.js'
test('paper totals and validity are independent of cached copy classifications', () => {
 const paper={scan_da_duyet:true,da_yeu_cau_ban_giay:true,so_ban_can_nop:4,so_ban_da_nhan:4,du_ban:true,ban_giay_hop_le:true}
 for(const legacy of [undefined,[],[{loai_ban:'BAN_GOC',so_da_nhan:1}]]) {
  const doc={tiep_nhan:{...paper,ban_giay:legacy}};const before=structuredClone(doc)
  assert.equal(canReceive(doc),false);assert.equal(paperStatus(doc.tiep_nhan),'Đã nhận đủ bản giấy');assert.deepEqual(doc,before)
 }
 assert.equal(canReceive({tiep_nhan:{...paper,ban_giay_hop_le:false}}),true)
 assert.equal(paperStatus({...paper,du_ban:false,so_ban_da_nhan:2}),'Chưa nhận đủ bản giấy')
})
