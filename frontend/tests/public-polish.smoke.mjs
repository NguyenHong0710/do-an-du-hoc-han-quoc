
import {chromium,expect} from 'playwright/test'
import assert from 'node:assert/strict'
import {mkdir,writeFile} from 'node:fs/promises'
const origin='http://127.0.0.1:5173',browser=await chromium.launch({channel:'msedge',headless:true}),checks=[],errors=[]
try {
 const context=await browser.newContext({deviceScaleFactor:1});
 await context.route('**/*',r=>r.request().method()==='GET'&&new URL(r.request().url()).origin===origin?r.continue():r.abort());
 const page=await context.newPage();page.on('pageerror',e=>errors.push(e.message));
 const news=process.argv.includes('--compare-only')?[]:(await (await context.request.get(origin+'/api/public/tin-tuc?per_page=3')).json()).data.items;
 assert.ok(news.every(n=>n.trang_thai==='CONG_KHAI'&&Date.parse(n.xuat_ban_luc)<=Date.now()));
 const schools=(await (await context.request.get(origin+'/api/public/truong?per_page=3')).json()).data.items;
 await mkdir('../work/ui-polish',{recursive:true});
 if(!process.argv.includes('--compare-only')) {
 await page.goto(origin+'/');
 const cards=page.locator('.hp-home-news .hp-news-card');await expect(cards).toHaveCount(Math.min(3,news.length));
 assert.deepEqual(await cards.locator('h2 a').allTextContents(),news.map(n=>n.tieu_de));
 await expect(cards.locator('img')).toHaveCount(news.filter(n=>n.anh_dai_dien_url).length);
 assert.equal(await page.locator('.hp-home-news').evaluate(e=>!!(document.querySelector('.hp-language').compareDocumentPosition(e)&Node.DOCUMENT_POSITION_FOLLOWING)&&!!(e.compareDocumentPosition(document.querySelector('.hp-consultation'))&Node.DOCUMENT_POSITION_FOLLOWING)),true);
 await expect(page.getByRole('link',{name:'Xem tất cả tin tức'})).toHaveAttribute('href','/tin-tuc');
 assert.equal(await page.locator('.hp-offer-card h3').evaluateAll(es=>es.some(e=>/triệu|VNĐ|[0-9]/i.test(e.textContent))),false);
 for(const width of [1440,390,320]) {
  await page.setViewportSize({width,height:900});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false);
  await page.locator('.hp-home-news').screenshot({path:'../work/ui-polish/news-'+width+'.png'});checks.push({page:'home',width,passed:true});
 }
 }
 await page.goto(origin+'/so-sanh-truong?schools='+schools.map(s=>s.id).join(','));
 await expect(page.locator('.school-compare-table thead h2')).toHaveCount(schools.length);
 const system=page.locator('#compare-system');await expect(system).toBeVisible();const option=await system.locator('option').nth(1).getAttribute('value');await system.selectOption(option);
 await expect(page.getByRole('rowheader',{name:'Học bổng',exact:true})).toBeVisible();
 for(const width of [1440,390,320]) {
  await page.setViewportSize({width,height:900});
  const layout=await page.locator('.school-compare-scroll').evaluate(e=>({vertical:e.scrollHeight>e.clientHeight+1,horizontal:e.scrollWidth>e.clientWidth,pageOverflow:document.documentElement.scrollWidth>innerWidth+1,font:getComputedStyle(e.querySelector('td')).fontSize}));
  assert.equal(layout.vertical,true); assert.equal(await page.locator('.school-compare-scroll').evaluate(e=>{e.scrollTop=e.scrollHeight;const moved=e.scrollTop>0;e.scrollTop=0;return moved}),true);assert.equal(layout.pageOverflow,false);assert.ok(parseFloat(layout.font)>=15);if(width<500)assert.equal(layout.horizontal,true);
  if(width<500){const visible=await page.locator('.school-compare-scroll').evaluate(e=>{e.scrollLeft=e.scrollWidth;const heading=e.querySelector('thead th:last-child h2').getBoundingClientRect(),first=e.querySelector('thead th').getBoundingClientRect();return {left:heading.left>=e.getBoundingClientRect().left,right:heading.right<=e.getBoundingClientRect().right,uncovered:first.right<=heading.left}});assert.deepEqual(visible,{left:true,right:true,uncovered:true});await page.screenshot({path:'../work/ui-polish/compare-last-'+width+'.png',fullPage:true});await page.locator('.school-compare-scroll').evaluate(e=>{e.scrollLeft=0})}
  await page.screenshot({path:'../work/ui-polish/compare-'+width+'.png',fullPage:true});checks.push({page:'compare',width,...layout});
 }
 assert.deepEqual(errors,[]);await writeFile('../work/ui-polish/public-results.json',JSON.stringify({checks,errors},null,2));console.log('PASS public: latest published news, images, scholarship values, comparison criteria and responsive scroll.');
}finally{await browser.close()}
