import{c as e,j as c,d as o}from"./wordpress-admin-DGp-wMCY.js";import{s as d}from"./collaborator-dashboard-D-beL_cU.js";import{A as p}from"./arrow-right-C6YdBgGF.js";/**
 * @license lucide-react v0.469.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const m=e("ArrowDownRight",[["path",{d:"m7 7 10 10",key:"1fmybs"}],["path",{d:"M17 7v10H7",key:"6fjiku"}]]);/**
 * @license lucide-react v0.469.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const h=e("ArrowUpRight",[["path",{d:"M7 7h10v10",key:"1tivn9"}],["path",{d:"M7 17 17 7",key:"1vkiza"}]]);/**
 * @license lucide-react v0.469.0 - ISC
 *
 * This source code is licensed under the ISC license.
 * See the LICENSE file in the root directory of this source tree.
 */const g=e("ShoppingCart",[["circle",{cx:"8",cy:"21",r:"1",key:"jimo8o"}],["circle",{cx:"19",cy:"21",r:"1",key:"13723u"}],["path",{d:"M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12",key:"9zh506"}]]),x={up:"text-green-700 dark:text-green-400",down:"text-red-700 dark:text-red-400",same:"text-muted-foreground"};function f({change:t,prefix:r,tone:n="meaningful",className:i=""}){const a=t.direction==="up"?h:t.direction==="down"?m:p,s=n==="meaningful"?x[t.direction]:"text-muted-foreground";return c("p",{className:`flex items-start gap-1 text-xs ${s} ${i}`.trim(),children:[o(a,{className:"mt-px h-3.5 w-3.5 shrink-0","aria-hidden":"true"}),o("span",{children:r?`${r}, ${t.text}`:d(t.text)})]})}export{f as C,g as S};
