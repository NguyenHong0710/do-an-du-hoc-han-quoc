import { useId } from 'react'

// Minh họa hiện có; màu kế thừa từ theme.css.
export default function SeoulIllustration({ label = 'Minh họa thành phố Seoul' }) {
  const skyId = useId()
  const windowsId = useId()
  return (<svg className="seoul-art" role="img" aria-label={label} preserveAspectRatio="xMidYMid slice" xmlns="http://www.w3.org/2000/svg" width="640" height="580" viewBox="0 0 640 580" fill="none">
  <defs><linearGradient id={skyId} x2="0" y2="1"><stop stopColor="var(--art-sky)"/><stop offset="1" stopColor="var(--art-horizon)"/></linearGradient><pattern id={windowsId} width="19" height="24" patternUnits="userSpaceOnUse"><rect x="6" y="8" width="5" height="9" rx="1" fill="var(--art-windows)" opacity=".8"/></pattern></defs>
  <rect width="640" height="580" fill={`url(#${skyId})`}/><circle cx="452" cy="155" r="66" fill="var(--art-sun)"/>
  <path d="M0 296 126 164 251 300 345 215 513 343 640 242V500H0Z" fill="var(--art-mountain-far)"/><path d="m0 359 180-113 151 90 132-113 177 133v153H0Z" fill="var(--art-mountain-near)"/>
  <path d="M409 298h12l-2-109h-8Z" fill="var(--art-roof)"/><path d="M397 185h35l-5 14h-25Z" fill="var(--art-roof)"/><path d="M403 175h24v10h-24z" fill="var(--art-windows)"/><path d="M412 145h6v30h-6zM414 114h2v31h-2z" fill="var(--art-roof)"/>
  <g fill="var(--art-buildings)"><path d="M30 324h52v129H30zM105 348h45v105h-45zM167 310h57v143h-57zM245 352h49v101h-49zM313 325h43v128h-43zM374 337h41v116h-41zM448 313h53v140h-53zM521 350h40v103h-40zM584 298h56v155h-56z"/></g>
  <g fill={`url(#${windowsId})`}><path d="M30 324h52v129H30zM105 348h45v105h-45zM167 310h57v143h-57zM245 352h49v101h-49zM313 325h43v128h-43zM448 313h53v140h-53zM584 298h56v155h-56z"/></g>
  <path d="M0 437c112-25 201 42 301 11s219-22 339 4v128H0Z" fill="var(--art-water)"/><path d="M0 477c150-15 227 43 365 13s190-19 275 2" stroke="var(--art-windows)" strokeWidth="3"/>
  <path d="M0 543c167-69 307-46 449-17s157-2 191-14v68H0Z" fill="var(--art-land)"/>
  <path d="M103 454h184v54H103z" fill="var(--art-wall)"/><path d="M119 451h10v57h-10zM184 451h10v57h-10zM260 451h10v57h-10z" fill="var(--art-wood)"/>
  <path d="M77 455c35-10 71-34 114-68 38 34 83 58 121 68-57 8-173 8-235 0Z" fill="var(--art-roof)"/><path d="M109 437c37-13 63-31 82-50 29 26 59 43 92 50" stroke="var(--art-roof-line)" strokeWidth="5"/>
  <path d="M139 472h24v36h-24zM213 472h25v36h-25z" fill="var(--art-door)"/><path d="M89 510h213v10H89zM77 520h238v9H77z" fill="var(--art-steps)"/>
  <g fill="var(--art-trees)"><circle cx="49" cy="485" r="24"/><circle cx="28" cy="508" r="25"/><circle cx="575" cy="498" r="36"/><circle cx="617" cy="518" r="35"/></g>
  <g stroke="var(--art-windows)" strokeWidth="2" strokeLinecap="round"><path d="m122 109 8 5 8-5m16 18 8 5 8-5M333 101h20m-10-10v20"/></g>
</svg>)
}
