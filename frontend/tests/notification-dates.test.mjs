import test from 'node:test'
import assert from 'node:assert/strict'
import { notificationDayGroups, notificationTime } from '../src/components/notificationPresentation.js'

test('Vietnam dates cross UTC midnight and year boundary without mutating input',()=>{
 const items=[{id:1,created_at:'2026-12-31T16:59:59Z'},{id:2,created_at:'2026-12-31T17:00:00Z'},{id:3,created_at:'2026-12-30T08:00:00Z'}]
 const before=JSON.stringify(items)
 assert.deepEqual(notificationDayGroups(items,new Date('2026-12-31T18:00:00Z')).map(g=>[g.label,g.items.map(n=>n.id)]),[['Hôm nay',[2]],['Hôm qua',[1]],['30/12/2026',[3]]])
 assert.equal(notificationTime(items[1].created_at),'00:00')
 assert.equal(notificationTime(items[0].created_at),'23:59')
 assert.equal(JSON.stringify(items),before)
})
test('Missing dates do not crash and empty results produce no date headings',()=>{
 assert.deepEqual(notificationDayGroups([]),[])
 assert.equal(notificationTime(null),'—')
 assert.equal(notificationTime('bad-date'),'—')
 assert.equal(notificationDayGroups([{id:1,created_at:null}])[0].label,'Không rõ ngày')
})
