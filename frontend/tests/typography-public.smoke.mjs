// Read-only audit of real public content at 100% zoom.
import {chromium} from 'playwright/test'
import {mkdir,writeFile} from 'node:fs/promises'
const origin='http://127.0.0.1:5173',out='../work/typography/'
await mkdir(out,{recursive:true})
const browser=await chromium.launch({channel:'msedge',headless:true}),errors=[],results=[]
try{
 const context=await browser.newContext({deviceScaleFactor:1})
 await context.route('**/*',r=>r.request().method()==='GET'&&new URL(r.request().url()).origin===origin?r.continue():r.abort())
 const page=await context.newPage();page.on('pageerror',e=>errors.push(e.message))
 const routes=['/','/gioi-thieu','/truong-hoc','/so-sanh-truong','/dich-vu','/tin-tuc','/lien-he','/dang-nhap','/dang-ky']
 for(const path of ['/truong-hoc','/dich-vu','/tin-tuc']){
  await page.goto(origin+path);await page.waitForLoadState('networkidle',{timeout:5000}).catch(()=>{})
  const href=await page.locator('main a[href^="'+path+'/"]').first().getAttribute('href',{timeout:3000}).catch(()=>null)
  if(href&&!routes.includes(href))routes.push(href)
 }
 const services=await (await context.request.get(origin+'/api/public/dich-vu')).json();for(const item of services.data?.items||[]){if(item.duong_dan){routes.push('/dich-vu/'+item.duong_dan);break}}
 for(const path of routes.filter(p=>!process.argv.includes('--affected')||['/','/gioi-thieu','/truong-hoc','/dang-nhap'].includes(p)||p.startsWith('/dich-vu/'))){for(const width of (process.argv.includes('--affected')?[1440,390,320]:[1440,1024,390,320])){
  await page.setViewportSize({width,height:900});await page.goto(origin+path);await page.waitForLoadState('networkidle',{timeout:5000}).catch(()=>{})
  const result=await page.evaluate(()=>{
   const visible=e=>e.getBoundingClientRect().width&&e.getBoundingClientRect().height&&getComputedStyle(e).visibility!=='hidden'
   const text=e=>[...e.childNodes].some(n=>n.nodeType===3&&n.textContent.trim())
   const all=[...document.querySelectorAll('#root *')].filter(e=>visible(e)&&text(e)&&!e.closest('svg,[aria-hidden=true]'))
   const describe=e=>({parent:e.parentElement.className,tag:e.tagName,cls:e.className,text:e.textContent.trim().slice(0,80),size:getComputedStyle(e).fontSize,family:getComputedStyle(e).fontFamily})
   return {zoom:visualViewport.scale,overflow:document.documentElement.scrollWidth>innerWidth+1,headings:[...document.querySelectorAll('h1')].filter(visible).map(e=>({...describe(e),weight:getComputedStyle(e).fontWeight})),small:all.filter(e=>parseFloat(getComputedStyle(e).fontSize)<13).map(describe),outside:all.filter(e=>e.getBoundingClientRect().right>innerWidth+1||e.getBoundingClientRect().left< -1).slice(0,10).map(describe)}
  });results.push({path,width,...result})
  if(width===1440||width===390)await page.screenshot({path:out+'public-'+path.replaceAll('/','_')+'-'+width+'.png',fullPage:true})
 }}
 await page.goto(origin+'/lien-he');await page.getByRole('button',{name:'Mở Trợ lý AI Du học HP',exact:true}).click()
 for(const width of [1440,390,320]){await page.setViewportSize({width,height:900});await page.screenshot({path:out+'chat-auth-'+width+'.png',fullPage:true});results.push({path:'chat-auth',width,...await page.locator('.hp-ai-panel').evaluate(el=>{const r=el.getBoundingClientRect();return {overflow:r.right>innerWidth+1||r.left<0||r.bottom>innerHeight+1}})})}
 const session=await context.newCDPSession(page);await session.send('DOM.enable');await session.send('CSS.enable')
 await page.evaluate(()=>{const e=document.createElement('p');e.id='font-audit';e.textContent='Tư vấn du học Hàn Quốc · 한국 유학 상담';document.body.append(e)})
 const {root}=await session.send('DOM.getDocument'),{nodeId}=await session.send('DOM.querySelector',{nodeId:root.nodeId,selector:'#font-audit'})
 const fonts=await session.send('CSS.getPlatformFontsForNode',{nodeId});await page.locator('#font-audit').evaluate(e=>e.remove())
 await writeFile(out+(process.argv.includes('--affected')?'public-recheck.json':'public-audit.json'),JSON.stringify({results,errors,fonts},null,2))
 console.log(JSON.stringify({pages:routes,checks:results.length,errors,fonts,issues:results.filter(r=>r.overflow||r.small?.length||r.headings?.some(h=>+h.weight!==700||parseFloat(h.size)<28||parseFloat(h.size)>32)).map(r=>({path:r.path,width:r.width,overflow:r.overflow,small:r.small?.map(e=>({cls:e.cls,parent:e.parent,text:e.text,size:e.size})),outside:r.outside}))},null,2))
}finally{await browser.close()}
