import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFile,mkdir} from 'node:fs/promises';
import {fileURLToPath} from 'node:url';
import {chromium,expect as baseExpect} from 'playwright/test';
import {contentHarness,password} from './support/content-harness.mjs';
const expect=baseExpect.configure({timeout:15000});
test('Tin tức: form gọn, tạo bài → đăng ngay → website, ảnh và màn hình nhỏ',{timeout:90000},async t=>{
 const h=await contentHarness();t.after(()=>h.close());
 const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close());
 const context=await browser.newContext({viewport:{width:1440,height:1000}});
 await context.route('**/*',r=>new URL(r.request().url()).origin===h.origin?r.continue():r.abort());
 const page=await context.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
 const auth=await h.api('POST','/login',{email:'admin@content.test',password});const token=auth.data.data.token;
 const api=(method,path,body)=>h.api(method,path,body,token);
 await page.goto(h.origin+'/dang-nhap');await page.getByLabel('Email',{exact:true}).fill('admin@content.test');await page.getByLabel('Mật khẩu',{exact:true}).fill(password);await page.getByRole('button',{name:'Đăng nhập',exact:true}).click();await page.waitForURL(h.origin+'/admin');
 await page.goto(h.origin+'/admin/noi-dung/tin-tuc');await page.getByRole('button',{name:'Thêm bài viết',exact:true}).click();
 await expect(page.locator('#post-category,#post-published,#post-slug,#post-summary,#post-status')).toHaveCount(0);
 await page.getByLabel('Tiêu đề *',{exact:true}).fill('Tin HP kiểm thử đăng nhanh');
 const editor=page.locator('#post-content');await editor.fill('Nội dung HP được tóm tắt tự động.');
 await editor.press('Control+End');await editor.press('Enter');await page.getByRole('button',{name:'Tiêu đề phụ H2',exact:true}).click();await page.keyboard.type('Muc noi dung');await page.keyboard.press('Enter');await page.getByRole('button',{name:'Đoạn văn',exact:true}).click();
 const image={name:'hp.png',mimeType:'image/png',buffer:await readFile(new URL('../public/hp-logo.png',import.meta.url))};
 await page.getByLabel('Ảnh đại diện',{exact:true}).setInputFiles(image);
 await page.getByLabel('Chọn ảnh nội dung',{exact:true}).setInputFiles([image,{...image,name:'hp-2.png'}]);await expect(editor.locator('img')).toHaveCount(2);
 const screenshots=new URL('../../work/news-import/screenshots/',import.meta.url);await mkdir(screenshots,{recursive:true});
 await page.screenshot({path:fileURLToPath(new URL('simple-admin.png',screenshots)),fullPage:true});
 const start=Date.now();await page.getByRole('button',{name:'Đăng bài',exact:true}).click();await expect(page.locator('form.hp-news-admin')).toHaveCount(0);
 const post=(await api('GET','/noi-dung/tin-tuc')).data.data.items[0];assert.equal(post.trang_thai,'CONG_KHAI');assert.ok(post.danh_muc_tin_id);assert.ok(post.duong_dan);assert.ok(post.tom_tat.includes('Nội dung HP'));assert.equal(Object.keys(post.anh_noi_dung_urls).length,2);
 assert.ok(Math.abs(new Date(post.xuat_ban_luc).getTime()-start)<15000,'Publish timestamp must be now');
 await expect(page.getByRole('button',{name:'Ẩn bài',exact:true})).toBeVisible();
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:1000});await page.goto(h.origin+'/tin-tuc');await expect(page.locator('.hp-news-card h2')).toHaveText(post.tieu_de);await expect(page.locator('select')).toHaveCount(0);
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
  await page.screenshot({path:fileURLToPath(new URL('simple-list-'+width+'.png',screenshots)),fullPage:true});
  await page.getByRole('link',{name:post.tieu_de,exact:true}).click();await expect(page.locator('.hp-news-article h1')).toHaveText(post.tieu_de);await expect(page.locator('.hp-news-article h2')).toHaveText('Muc noi dung');
  await expect(page.locator('.hp-news-article img')).toHaveCount(3);
  for(const img of await page.locator('.hp-news-article img').all()){await img.scrollIntoViewIfNeeded();await expect.poll(()=>img.evaluate(i=>i.complete&&i.naturalWidth>0)).toBe(true);}
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
 }
 assert.deepEqual(errors,[]);
});
