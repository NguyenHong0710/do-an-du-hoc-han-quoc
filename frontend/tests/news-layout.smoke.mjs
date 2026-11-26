import {test} from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import {chromium,expect as baseExpect} from 'playwright/test';
import {newsPublishedAt,newsDate} from '../src/pages/public/newsDate.js';
const expect=baseExpect.configure({timeout:10000});
const origin='http://127.0.0.1:5173';
test('Tin tức: responsive với dữ liệu HP thật và ngày nguồn chưa xác minh',{timeout:90000},async t=>{
 const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close());
 const context=await browser.newContext();
 await context.route('**/*',r=>new URL(r.request().url()).origin===origin&&r.request().method()==='GET'?r.continue():r.abort());
 const page=await context.newPage(),errors=[],results=[];page.on('pageerror',e=>errors.push(e.message));
 const endpoint=origin+'/api/public/tin-tuc?page=1&per_page=9';
 const before=await (await context.request.get(endpoint)).json();const posts=before.data.items;assert.ok(posts.length>=4,'Need real public HP articles for a full row');
 const output=new URL('../../work/news-import/screenshots/',import.meta.url);await fs.mkdir(output,{recursive:true});
 for(const width of [1440,1024,768,390,320]){
  await page.setViewportSize({width,height:1000});await page.goto(origin+'/tin-tuc');
  await expect(page.locator('.hp-news-card')).toHaveCount(posts.length);
  await expect(page.locator('.hp-news-page select')).toHaveCount(0);
  await expect(page.locator('.hp-news-featured h2')).toHaveCSS('-webkit-line-clamp','3');
  await expect(page.locator('.hp-news-featured .hp-news-summary')).toHaveCSS('-webkit-line-clamp','3');
  const cards=page.locator('.hp-news-grid .hp-news-card');
  for(const img of await page.locator('.hp-news-card img').all()){await img.scrollIntoViewIfNeeded();await expect.poll(()=>img.evaluate(i=>i.complete&&i.naturalWidth>0)).toBe(true);}
  const metrics=await page.evaluate(()=>{
   const box=el=>{const r=el.getBoundingClientRect();return {top:Math.round(r.top),height:r.height,bottom:r.bottom}};
   return {overflow:document.documentElement.scrollWidth>innerWidth,columns:getComputedStyle(document.querySelector('.hp-news-grid')).gridTemplateColumns.split(' ').length,featured:box(document.querySelector('.hp-news-featured')),cards:[...document.querySelectorAll('.hp-news-grid .hp-news-card')].map(el=>({...box(el),readBottom:el.querySelector('.hp-news-read').getBoundingClientRect().bottom,image:box(el.querySelector('.hp-news-card-image')),imageWidth:el.querySelector('.hp-news-card-image').getBoundingClientRect().width,titleClamp:getComputedStyle(el.querySelector('h2')).webkitLineClamp}))};
  });
  assert.equal(metrics.overflow,false);assert.equal(metrics.columns,width>1000?3:width>640?2:1);
  if(width>=1024)assert.ok(metrics.featured.height<=400,'Compact desktop feature');
  for(const card of metrics.cards){assert.ok(Math.abs(card.imageWidth/card.image.height-16/9)<.01);assert.equal(card.titleClamp,'2');for(const other of metrics.cards.filter(c=>Math.abs(c.top-card.top)<2)){assert.ok(Math.abs(card.height-other.height)<1);assert.ok(Math.abs(card.readBottom-other.readBottom)<1);}}
  assert.equal(await page.locator('.hp-news-card time').count(),posts.filter(p=>newsPublishedAt(p)).length);
  await page.evaluate(()=>scrollTo(0,0));await page.screenshot({path:new URL('redesign-news-'+width+'.png',output).pathname.replace(/^\/([A-Z]:)/,'$1'),fullPage:true});
  results.push({width,columns:metrics.columns,featuredHeight:metrics.featured.height,cards:await cards.count(),overflow:metrics.overflow});
 }
 await page.goto(origin+'/tin-tuc/'+posts[0].duong_dan);await expect(page.locator('.hp-news-article h1')).toHaveText(posts[0].tieu_de);
 assert.equal(await page.locator('.hp-news-article time').count(),newsPublishedAt(posts[0])?1:0);
 const instant='2026-11-15T18:00:00Z';assert.equal(newsPublishedAt({noi_dung:'Bài mới',xuat_ban_luc:instant}),instant);assert.equal(newsDate(instant),'16/11/2026');
 const imported=(date)=>({noi_dung:JSON.stringify({format:'hp-news-v1',content:[],source:{url:'https://www.trungtamduhochp.com/tin',published_at:date}}),xuat_ban_luc:instant});
 assert.equal(newsPublishedAt(imported(null)),null);assert.equal(newsPublishedAt(imported('invalid')),null);assert.equal(newsPublishedAt(imported('2024-01-02')),'2024-01-02');
 assert.deepEqual((await (await context.request.get(endpoint)).json()).data,before.data,'Public data must remain unchanged');assert.deepEqual(errors,[]);
 await fs.writeFile(new URL('../../work/news-import/verification-news-redesign.json',import.meta.url),JSON.stringify({results,publicArticles:posts.length,errors,dataUnchanged:true,sourceDateRule:true},null,2));
 console.log(JSON.stringify(results));
});
