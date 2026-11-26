import test from 'node:test'
import assert from 'node:assert/strict'
import { expect } from 'playwright/test'
import { mkdir } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import { buoc03UiHarness } from './support/buoc03-ui-harness.mjs'
const output=fileURLToPath(new URL('../../work/documents-translation-stamps-20261124/screenshots/',import.meta.url))
test('Admin translation palette, aligned controls, responsive stamps and preserved draft', {timeout:60000}, async t=>{
 const h=await buoc03UiHarness({adminPresentation:true});t.after(()=>h.close())
 const f=await h.fixture();t.after(f.close);const {page}=f;await mkdir(output,{recursive:true})
 for(const [i,state] of [[0,'NOT_STARTED'],[2,'PROCESSING'],[3,'COMPLETED']]) {
  f.docs[i].trang_thai='COMPLETED'
  Object.assign(f.workflows[i],{du_ban:true,ban_giay_hop_le:true,dich_thuat:state,cong_chung:state})
 }
 Object.assign(f.workflows[4],{can_dich_thuat:true,dich_thuat:'NOT_STARTED'})
 Object.assign(f.workflows[6],{can_dich_thuat:true,dich_thuat:'NEEDS_SUPPLEMENT',can_ra_soat_xu_ly:true})
 await page.getByRole('button',{name:'Tải lại giấy tờ',exact:true}).click()
 await expect(page.locator('#giay-to-ho-so')).toHaveAttribute('aria-busy','false')
 const block=page.locator('details.b03-translation');await block.locator('summary').click()
 for(const [name,label,color] of [['CCCD','Chờ xử lý','rgb(255, 242, 217)'],['Học bạ THPT','Đang xử lý','rgb(219, 234, 254)'],['Bằng tốt nghiệp THPT','Hoàn thành','rgb(220, 252, 231)'],['Giấy khai sinh','Chưa đủ điều kiện','rgb(238, 241, 244)'],['Chứng minh tài chính','Cần xử lý lại','rgb(255, 235, 238)']]){
  const row=block.getByRole('row').filter({has:page.getByRole('cell',{name,exact:true})})
  await expect(row.locator('.hp-translation-status')).toHaveText(label)
  assert.equal(await row.locator('.hp-translation-status').evaluate(e=>getComputedStyle(e).backgroundColor),color)
 }
 await expect(block.locator('.hp-translation-condition.is-eligible svg')).toHaveCount(3)
 await expect(block.locator('.hp-translation-counts .is-eligible')).toHaveText('3 đủ điều kiện')
 await expect(block.locator('.hp-translation-counts .is-processing')).toHaveText('1 đang xử lý')
 await expect(block.locator('.hp-translation-counts .is-complete')).toHaveText('1 hoàn thành')
 const selectAll=block.getByLabel('Chọn các giấy tờ đủ điều kiện',{exact:true})
 await selectAll.check();await expect(block.getByRole('button',{name:'Cập nhật 3 giấy tờ',exact:true})).toBeEnabled()
 const note=block.getByRole('textbox',{name:'Ghi chú nội bộ (nếu có)',exact:true});await note.fill('Ghi chú chưa lưu')
 await block.locator('summary').click();await block.locator('summary').click();await expect(note).toHaveValue('Ghi chú chưa lưu')
 for(const width of [1440,820,390]){
  await page.setViewportSize({width,height:1000});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1))
  const cards=page.locator('.hp-stamp-pair article');await expect(cards).toHaveCount(2)
  const boxes=await cards.evaluateAll(nodes=>nodes.map(n=>n.getBoundingClientRect().top));assert.equal(new Set(boxes).size,width===1440?1:2)
  if(width===1440){const bottoms=await block.locator('.b03-batch-controls select,.b03-batch-controls textarea,.b03-batch-controls button').evaluateAll(nodes=>nodes.map(n=>Math.round(n.getBoundingClientRect().bottom)));assert.equal(new Set(bottoms).size,1)}
  await block.screenshot({path:output+'translation-'+width+'.png'})
  await page.locator('.b03-completion').screenshot({path:output+'stamp-pair-'+width+'.png'})
 }
 await block.getByRole('button',{name:'Cập nhật 3 giấy tờ',exact:true}).click();await expect(page.getByRole('status').first()).toContainText('Đã')
 assert.equal(f.requests.filter(r=>r.method==='PATCH'&&r.path.endsWith('/dich-thuat-cong-chung')).length,1)
 assert.deepEqual(f.errors,[]);assert.deepEqual(f.unexpected,[])
})
