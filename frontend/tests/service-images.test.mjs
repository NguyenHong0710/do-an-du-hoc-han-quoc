import { test } from 'node:test'
import assert from 'node:assert/strict'
import { parseServiceContent, formatServiceSelection } from '../src/pages/public/serviceContent.js'
import { insertServiceImages, serviceImageLine, serviceImageReferences } from '../src/pages/public/serviceImages.js'
const path = 'dich-vu/noi-dung/' + 'A'.repeat(40) + '.png'
const line = serviceImageLine(path,'Ảnh HP')
test('Only uploaded images are parsed; consecutive images form groups, blank lines separate them', () => {
  const blocks=parseServiceContent('Trước\n\n'+line+'\n'+line+'\n\n'+line+'\n\nSau')
  assert.deepEqual(blocks.map(b=>b.type),['p','images','images','p'])
  assert.equal(blocks[1].items.length,2);assert.equal(blocks[2].items.length,1)
  for(const src of ['https://example.com/a.png','//evil.test/a.png','javascript:alert(1)','data:image/png,a','dich-vu/noi-dung/../x.png']) {
    assert.equal(parseServiceContent('![HP]('+src+')')[0].type,'p')
  }
})
test('Insertion preserves text at the cursor, and formatting preserves image references', () => {
  const inserted=insertServiceImages('TrướcSau',5,[line,line],false)
  assert.equal(inserted.value,'Trước\n\n'+line+'\n\n'+line+'\n\nSau')
  assert.equal(inserted.value.slice(inserted.cursor),'Sau')
  const refs=serviceImageReferences('Trước\r\n'+line+'\r\nSau')
  assert.equal(refs[0].start,7);assert.equal(refs[0].path,path)
  assert.equal(formatServiceSelection(line,0,line.length,'heading').value,line)
  assert.ok(!serviceImageLine(path,'x]\n<script>').includes('\n'))
})