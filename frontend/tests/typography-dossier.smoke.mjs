import {chromium,expect} from 'playwright/test'
import {writeFile,mkdir} from 'node:fs/promises'
import {journeyHarness} from './support/school-journey-harness.mjs'
const h=await journeyHarness({appRoutes:true}),browser=await chromium.launch({channel:'msedge',headless:true}),errors=[],results=[]
try{
 await mkdir('../work/typography',{recursive:true})
 for(const role of ['ADMIN','STAFF','STUDENT']){
  const page=await h.session(browser,errors)
  await page.route('**/api/thong-bao?*',r=>r.fulfill({json:{data:{items:[],chua_doc:0,pagination:{last_page:1}}}}))
  const path=role==='ADMIN'?'/admin/ho-so/1':'/'+(role==='STAFF'?'staff':'hoc-sinh')+'/ho-so/1/tien-do'
  await page.goto(h.origin+path+'?role='+role);await expect(page.locator('.dossier-timeline>.timeline-list>.timeline-stage')).toHaveCount(13)
  for(const tab of ['progress','documents','contract','history','info']){
   const control=page.locator('[role=tab][data-tab="'+tab+'"]');if(!await control.count())continue
   await control.click();await page.waitForLoadState('networkidle')
   if(tab==='progress'){await page.locator('#buoc-04>details>summary').click();await expect(page.locator('#buoc-04 .journey-panel')).toBeVisible();await page.waitForLoadState('networkidle')}
   for(const width of [1440,390]){
    await page.setViewportSize({width,height:1000})
    const audit=await page.evaluate(()=>{
     const els=[...document.querySelectorAll('#root *')].filter(e=>e.getBoundingClientRect().width&&e.getBoundingClientRect().height&&!e.closest('svg,[aria-hidden=true]')&&[...e.childNodes].some(n=>n.nodeType===3&&n.textContent.trim()))
     return {overflow:document.documentElement.scrollWidth>innerWidth+1,small:els.filter(e=>parseFloat(getComputedStyle(e).fontSize)<13).map(e=>({cls:e.className,tag:e.tagName,parent:e.parentElement.className,text:e.textContent.trim().slice(0,60),size:getComputedStyle(e).fontSize}))}
    });results.push({role,tab,width,...audit})
    await page.screenshot({path:'../work/typography/dossier-'+role+'-'+tab+'-'+width+'.png',fullPage:true})
   }
  }await page.context().close()
 }
 await writeFile('../work/typography/dossier-audit.json',JSON.stringify({results,errors},null,2))
 console.log(JSON.stringify({checks:results.length,errors,issues:results.filter(r=>r.overflow||r.small.length)},null,2))
}finally{await browser.close();await h.close()}
