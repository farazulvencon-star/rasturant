import{y as s,n as u}from"./vendor-router-Bjp_sEmf.js";function l(t){return String(t??"").replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;").replace(/'/g,"&#039;")}function p(t){return t.trim().replace(/[\\/:*?"<>|]+/g,"-").replace(/\s+/g,"-")||"table-qr-code"}function w(t){const r=t.match(/^data:([^;,]+)(;base64)?,(.*)$/);if(!r)return null;const a=r[1]||"image/png",c=!!r[2],n=r[3]||"",e=c?window.atob(n):window.decodeURIComponent(n),o=new Uint8Array(e.length);for(let i=0;i<e.length;i+=1)o[i]=e.charCodeAt(i);return window.URL.createObjectURL(new Blob([o],{type:a}))}function g(t,r){return`
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>${l(s(r.title))}</title>
  <style>
    @page {
      margin: 14mm;
    }

    * {
      box-sizing: border-box;
    }

    html,
    body {
      margin: 0;
      color: #172033;
      font-family: Inter, Arial, sans-serif;
    }

    body {
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }

    .qr-print {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 12px;
      padding: 8mm 0;
      text-align: center;
      page-break-inside: avoid;
    }

    .qr-print__title {
      margin: 0;
      font-size: 22px;
      font-weight: 800;
      line-height: 1.2;
    }

    .qr-print__image {
      display: block;
      width: 250px;
      height: 250px;
      margin-block: 4px;
    }
  </style>
</head>
<body>
  <main class="qr-print">
    <h1 class="qr-print__title">${l(s(r.title))}</h1>
    <img class="qr-print__image" data-print-qr alt="${l(s(r.title))}" src="${l(t)}">
  </main>
</body>
</html>`}async function f(t){for(let r=0;r<20;r+=1){await u();const a=t?.querySelector("img[src]");if(a?.src)return a;await new Promise(c=>window.setTimeout(c,50))}throw new Error("qr_image_unavailable")}function y(t){const r=t?.querySelector("img[src]"),a=r?.currentSrc||r?.src;if(!a)throw new Error("qr_image_unavailable");return a}async function m(t){t.complete&&t.naturalWidth>0||await new Promise((r,a)=>{let c=0;const n=()=>{window.clearTimeout(c),t.removeEventListener("load",e),t.removeEventListener("error",o)},e=()=>{n(),r()},o=()=>{n(),a(new Error("qr_image_load_failed"))};t.addEventListener("load",e,{once:!0}),t.addEventListener("error",o,{once:!0}),c=window.setTimeout(()=>{n(),a(new Error("qr_image_load_timeout"))},3e3)})}function h(t){const r=async()=>{const n=await f(t.element.value);return await m(n),n.currentSrc||n.src};return{downloadQrCode:()=>{const n=y(t.element.value),e=document.createElement("a"),o=w(n);e.href=o||n,e.download=`${p(s(t.fileName))}.png`,document.body.append(e),e.click(),e.remove(),o&&window.setTimeout(()=>window.URL.revokeObjectURL(o),3e4)},printQrCode:async()=>{const n=await r(),e=document.createElement("iframe");e.setAttribute("aria-hidden","true"),e.style.position="fixed",e.style.insetBlockStart="-10000px",e.style.insetInlineStart="0",e.style.inlineSize="420px",e.style.blockSize="640px",e.style.opacity="0",e.style.pointerEvents="none",document.body.append(e);const o=e.contentDocument,i=e.contentWindow;if(!o||!i)throw e.remove(),new Error("qr_print_frame_unavailable");o.open(),o.write(g(n,t)),o.close();const d=o.querySelector("[data-print-qr]");d&&await m(d),i.focus(),i.addEventListener("afterprint",()=>e.remove(),{once:!0}),i.print(),window.setTimeout(()=>e.remove(),6e4)}}}export{h as u};
