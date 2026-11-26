import { test } from 'node:test'
import assert from 'node:assert/strict'
import { parseServiceContent, formatServiceSelection } from '../src/pages/public/serviceContent.js'

test('Service text preserves old paragraphs and renders only explicit supported structure', () => {
  assert.deepEqual(parseServiceContent('Đoạn cũ\r\nXuống dòng\r\n\r\nĐoạn hai'), [{type:'p',text:'Đoạn cũ\nXuống dòng'},{type:'p',text:'Đoạn hai'}])
  const blocks = parseServiceContent('## Phạm vi\n- Hồ sơ\n- Phỏng vấn\n\n### Các bước\n3. Trao đổi\n4. Chuẩn bị\n\n<script>alert(1)</script>')
  assert.deepEqual(blocks.map(b=>b.type),['h3','ul','h4','ol','p'])
  assert.equal(blocks[3].start,3)
  assert.equal(blocks[4].text,'<script>alert(1)</script>')
})
test('Toolbar formats selected lines while retaining surrounding content', () => {
  assert.equal(formatServiceSelection('Trước\nMột\nHai\nSau',6,13,'bullet').value,'Trước\n- Một\n- Hai\nSau')
  assert.equal(formatServiceSelection('## Tiêu đề',0,10,'paragraph').value,'Tiêu đề')
  assert.equal(formatServiceSelection('',0,0,'heading').value,'## ')
})
