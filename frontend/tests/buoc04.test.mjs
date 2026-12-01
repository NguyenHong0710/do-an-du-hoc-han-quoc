import assert from 'node:assert/strict'
import { test } from 'node:test'
import { buoc02Harness } from './support/buoc02-harness.mjs'
test('retired submission endpoints are unavailable while current school list remains readable', {timeout:60000}, async t => {
 const h=await buoc02Harness();t.after(()=>h.close())
 for(const role of ['ADMIN','STAFF','STUDENT']) {
  assert.equal((await h.api(role,'GET','/ho-so-du-hoc/1/dang-ky-truong')).status,200)
  for(const [method,suffix] of [['GET',''],['GET','/ra-soat'],['POST','']])
   assert.equal((await h.api(role,method,'/ho-so-du-hoc/1/dang-ky-truong/5/lan-nop'+suffix)).status,404)
 }
})
