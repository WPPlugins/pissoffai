/* pissoffAI Shuffle: puts scrambled images back together for human visitors. https://pissoffai.com */
(function () {
  if (window.__poaShuffle) return;
  window.__poaShuffle = 1;
  // Marker in the image URL. The width may be followed by a size suffix a platform adds (WordPress -300x200 and -scaled,
  // Shopify _600x), so it only has to end in a non-digit.
  var RE = /\.poa-([0-9a-z]+)-(\d+)x(\d+)-(\d+)(?!\d)/i, G = 4, MAX_PX = 16e6, DONE = "data-poa-done";
  // v2 (stronger plans): .poa2-<seed>-<cols>x<rows>-<W>-<flags>; flags 1 = tiles mirrored, 2 = tiles inverted, 4 = protect.
  var RE2 = /\.poa2-([0-9a-z]+)-(\d+)x(\d+)-(\d+)-([0-9a-z]+)(?![0-9a-z])/i, ANY = /\.poa2?-/i;
  function match(url) { var m = RE.exec(url) || RE2.exec(url); if (m && m[5] === undefined) m[5] = "0"; return m; }

  function rng(a) {
    a = a >>> 0;
    return function () {
      a = (a + 0x6d2b79f5) | 0;
      var t = Math.imul(a ^ (a >>> 15), 1 | a);
      t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
      return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
  }
  function perm(n, seed) {
    var p = [], r = rng(seed), i, j, t;
    for (i = 0; i < n; i++) p[i] = i;
    for (i = n - 1; i > 0; i--) { j = Math.floor(r() * (i + 1)); t = p[i]; p[i] = p[j]; p[j] = t; }
    return p;
  }

  function transforms(n, seed, flags) {
    var r = rng((seed ^ 0x9e3779b9) >>> 0), out = [], i;
    for (i = 0; i < n; i++) out.push({ m: flags & 1 ? Math.floor(r() * 4) : 0, v: flags & 2 ? r() < 0.5 : false });
    return out;
  }
  // flags & 4: no right-click, drag or long-press save on the restored picture. (Screenshots cannot be stopped.)
  function protect(el) {
    if (!el || el.__poaGuard) return;
    el.__poaGuard = 1;
    el.setAttribute("draggable", "false");
    el.style.setProperty("-webkit-touch-callout", "none");
    el.style.setProperty("user-select", "none");
    el.addEventListener("contextmenu", function (e) { e.preventDefault(); });
    el.addEventListener("dragstart", function (e) { e.preventDefault(); });
  }

  // Hide scrambled images until they are fixed, so visitors do not see the mosaic flash (layout space is kept).
  // Failsafe: anything still waiting after 3 s shows as it is. data-poa-wait marks an image we are working on right now.
  try {
    var st = document.createElement("style");
    st.textContent = 'img[src*=".poa-"]:not([' + DONE + ']),img[srcset*=".poa-"]:not([' + DONE + ']),img[src*=".poa2-"]:not([' + DONE + ']),img[srcset*=".poa2-"]:not([' + DONE + ']){visibility:hidden;animation:poa-show 0s 3s forwards}' +
      "img[data-poa-wait]{visibility:hidden!important}@keyframes poa-show{to{visibility:visible}}";
    (document.head || document.documentElement).appendChild(st);
  } catch (e) {}

  // Rebuild the original from a loaded scrambled image. el = the element it is shown in (sizes the output).
  function draw(src, m, el, W, H) {
    var seed = parseInt(m[1], 36) >>> 0, cols = +m[2], rows = +m[3], full = +m[4];
    if (!W || !H || !cols || !rows || !full) return null;
    var k = W / full, g = G * k, slotW = W / cols, slotH = H / rows, tw = slotW - 2 * g, th = slotH - 2 * g;
    if (tw <= 2 || th <= 2) return null;
    // When a CDN shrank the file, its resize filter smears the neighbouring slot a little past the gutter: skip that too.
    var e = k < 1 ? Math.min(0.5, (tw - 2) / 4) : 0;
    // Default: tiles copied 1:1 (crisp). Shown at its own size (flex rows and carousels size from it): keep the delivered
    // width so the layout does not move. Shown much smaller (big uploads, thumbnails): about 2x the shown size is plenty.
    var b = el && el.getBoundingClientRect ? el.getBoundingClientRect() : { width: 0, height: 0 }, dpr = window.devicePixelRatio || 1;
    var need = Math.max(b.width, (b.height * W) / H) * dpr * 2, outW = cols * tw, floor = need > 1024 ? 2048 : 1024;
    if (b.width && Math.abs(b.width - W) < 1.5) outW = W;
    else if (need && outW > Math.max(floor, need)) outW = Math.max(floor, Math.ceil(need));
    var s = outW / (cols * tw);
    if (outW * rows * th * s > MAX_PX) { outW = Math.floor(Math.sqrt(MAX_PX * (cols * tw) / (rows * th))); s = outW / (cols * tw); }
    var cw = Math.round(cols * tw * s), ch = Math.round(rows * th * s);
    var c = document.createElement("canvas");
    c.width = cw;
    c.height = ch;
    var flags = parseInt(m[5] || "0", 36) || 0;
    var ctx = c.getContext("2d"), p = perm(cols * rows, seed), tf = flags & 3 ? transforms(cols * rows, seed, flags) : null;
    if (!ctx) return null;
    ctx.imageSmoothingQuality = s < 0.75 ? "medium" : "high";
    for (var i = 0; i < p.length; i++) {
      var sx = (i % cols) * slotW + g + e, sy = Math.floor(i / cols) * slotH + g + e;
      var dc = p[i] % cols, dr = Math.floor(p[i] / cols);
      // integer tile edges, so neighbouring tiles meet exactly (no half-covered seam pixels)
      var x0 = Math.round((dc * cw) / cols), x1 = Math.round(((dc + 1) * cw) / cols);
      var y0 = Math.round((dr * ch) / rows), y1 = Math.round(((dr + 1) * ch) / rows);
      if (!tf || (!tf[i].m && !tf[i].v)) { ctx.drawImage(src, sx, sy, tw - 2 * e, th - 2 * e, x0, y0, x1 - x0, y1 - y0); continue; }
      var mm = tf[i].m;
      ctx.save();
      ctx.translate(mm & 1 ? x1 : x0, mm & 2 ? y1 : y0);
      ctx.scale(mm & 1 ? -1 : 1, mm & 2 ? -1 : 1);
      ctx.drawImage(src, sx, sy, tw - 2 * e, th - 2 * e, 0, 0, x1 - x0, y1 - y0);
      ctx.restore();
      if (tf[i].v) {
        // undo the colour inversion without reading pixels (works on canvases a non-CORS image has tainted)
        ctx.globalCompositeOperation = "difference";
        ctx.fillStyle = "#fff";
        ctx.fillRect(x0, y0, x1 - x0, y1 - y0);
        ctx.globalCompositeOperation = "source-over";
      }
    }
    return c;
  }

  // Two at a time: a gallery of 30 big photos would otherwise hold 30 full-size pictures in memory at once.
  var queue = [], busy = 0;
  function run(job) { queue.push(job); next(); }
  function next() {
    while (busy < 2 && queue.length) {
      busy++;
      (function (job) {
        var out = false, free = function () { if (!out) { out = true; busy--; next(); } };
        setTimeout(free, 15000); // never let one stuck picture hold up the rest
        try { job(free); } catch (e) { free(); }
      })(queue.shift());
    }
  }

  // Load the picture so its pixels may be read. fetch + createImageBitmap decodes off the main thread (drawing an <img>
  // into a canvas decodes it again on the main thread, which froze phones for seconds on big galleries).
  // cb(source, W, H, release), or cb(null) when the host does not allow CORS.
  function readable(url, cb) {
    if (window.fetch && window.createImageBitmap) {
      fetch(url, { mode: "cors" }).then(function (r) { if (!r.ok) throw r.status; return r.blob(); })
        .then(function (b) { return createImageBitmap(b); })
        .then(function (bm) {
          try { cb(bm, bm.width, bm.height, function () { if (bm.close) bm.close(); }); } catch (e) { if (bm.close) bm.close(); }
        }, function () { cb(null); });
      return;
    }
    var p = new Image();
    p.crossOrigin = "anonymous";
    p.onload = function () { cb(p, p.naturalWidth, p.naturalHeight, function () {}); };
    p.onerror = function () { cb(null); };
    p.src = url;
  }

  function done(el) { el.removeAttribute("data-poa-wait"); el.setAttribute(DONE, ""); }
  var lossless = function (url) { return /\.(png|gif|webp)(?![a-z])/i.test(url.split("?")[0]); };

  // Encode, check the page's CSP allows blob: images, then hand the URL over. Calls no() if anything fails.
  function toUrl(c, url, ok, no) {
    try {
      c.toBlob(function (b) {
        if (!b) return no();
        var u = URL.createObjectURL(b), t = new Image();
        t.onload = function () { ok(u); };
        t.onerror = function () { URL.revokeObjectURL(u); no(); };
        t.src = u;
      }, lossless(url) ? "image/png" : "image/jpeg", 0.92);
    } catch (e) { no(); }
  }

  function fix(img) {
    var url = img.currentSrc || img.src || "", m = match(url);
    if (img.__poaCanvas && img.getAttribute("data-poa") !== url && !/^blob:/.test(url)) unreplace(img);
    if (!m) {
      if (ANY.test((img.getAttribute("src") || "") + (img.getAttribute("srcset") || "")) && img.complete) done(img); // unknown form: show as is
      return;
    }
    if (img.getAttribute("data-poa") === url) return;
    if (!img.complete) return; // the load listener calls us again
    if (!img.naturalWidth) return done(img);
    img.setAttribute("data-poa", url);
    img.setAttribute("data-poa-wait", "");
    run(function (free) {
      readable(url, function (src, W, H, release) {
        // No CORS: draw from a plain copy of the picture (from the cache). The page's <img> will not do: with srcset its
        // naturalWidth is divided by the chosen density, which scrambled the result. The canvas then stands in for the image.
        if (!src) {
          var f = new Image();
          f.onload = function () { var cv = draw(f, m, img, f.naturalWidth, f.naturalHeight); if (cv && parseInt(m[5], 36) & 4) protect(cv); replace(img, cv); free(); };
          f.onerror = function () { done(img); free(); };
          f.src = url;
          return;
        }
        var c = draw(src, m, img, W, H);
        release();
        if (!c) { done(img); return free(); }
        // Best case: keep the <img> and just swap in the fixed picture.
        toUrl(c, url, function (u) {
          free();
          if (img.getAttribute("data-poa") !== url) return URL.revokeObjectURL(u); // the page changed the image meanwhile
          var pic = img.parentNode && img.parentNode.nodeName === "PICTURE" ? img.parentNode : null;
          if (pic) { var ss = pic.getElementsByTagName("source"); while (ss.length) pic.removeChild(ss[0]); } // <source> would win over src
          img.removeAttribute("srcset");
          img.removeAttribute("sizes");
          img.setAttribute("data-poa", u);
          img.src = u;
          if (parseInt(m[5], 36) & 4) protect(img);
          done(img);
        }, function () { free(); if (parseInt(m[5], 36) & 4) protect(c); replace(img, c); });
      });
    });
  }

  // Fallback (no CORS, or the page's CSP blocks blob: images): show a canvas in the image's place.
  // The <img> stays in the page, hidden, so scripts that hold it (React, lightboxes) keep working.
  var shown = [];
  function replace(img, c) {
    if (!c || !img.parentNode) return done(img);
    var cs = getComputedStyle(img), rect = img.getBoundingClientRect();
    c.className = img.className;
    c.style.cssText = img.style.cssText;
    ["display", "verticalAlign", "borderRadius", "boxShadow", "margin", "objectFit", "objectPosition", "float", "filter", "opacity"].forEach(function (k) { c.style[k] = cs[k]; });
    if (c.style.display === "inline") c.style.display = "inline-block";
    c.style.maxWidth = cs.maxWidth === "none" ? "100%" : cs.maxWidth;
    if (rect.width) c.style.width = rect.width + "px";
    // CSS fixes the height (object-fit thumbnails, fixed-height rows): keep it. Otherwise follow the picture.
    var natural = img.naturalHeight && img.naturalWidth ? (rect.width * img.naturalHeight) / img.naturalWidth : 0;
    c.style.height = rect.height && Math.abs(rect.height - natural) > 2 ? rect.height + "px" : "auto";
    c.setAttribute("role", "img");
    if (img.alt) c.setAttribute("aria-label", img.alt);
    if (img.title) c.title = img.title;
    c.setAttribute("data-poa-canvas", "");
    // Clicks on the canvas go to the hidden <img>, so lightbox and gallery handlers still see their image.
    c.addEventListener("click", function (e) { e.stopPropagation(); e.preventDefault(); img.click(); });
    img.__poaCanvas = c;
    img.__poaDisplay = img.style.getPropertyValue("display");
    img.__poaPrio = img.style.getPropertyPriority("display");
    img.parentNode.insertBefore(c, img);
    img.style.setProperty("display", "none", "important");
    shown.push(img);
    done(img);
  }
  function unreplace(img) {
    var c = img.__poaCanvas;
    img.__poaCanvas = null;
    if (c && c.parentNode) c.parentNode.removeChild(c);
    img.style.setProperty("display", img.__poaDisplay || "", img.__poaPrio || "");
    if (!img.__poaDisplay) img.style.removeProperty("display");
  }

  // Inline background images (style="background-image:url(...poa...)"). Stylesheet backgrounds are not reachable.
  function fixBg(el) {
    var bg = el.style.backgroundImage || "", mu = /url\((['"]?)(.*?)\1\)/.exec(bg), url = mu && mu[2], m = url && match(url);
    if (!m || el.getAttribute("data-poa") === url) return;
    el.setAttribute("data-poa", url);
    run(function (free) {
      readable(url, function (src, W, H, release) {
        if (!src) return free();
        var c = draw(src, m, el, W, H);
        release();
        if (!c) return free();
        toUrl(c, url, function (u) { free(); el.style.backgroundImage = bg.replace(mu[0], 'url("' + u + '")'); }, free);
      });
    });
  }

  var queued = false;
  function scan() {
    var imgs = document.getElementsByTagName("img"), i;
    for (i = 0; i < imgs.length; i++) fix(imgs[i]);
    var bgs = document.querySelectorAll('[style*=".poa-"],[style*=".poa2-"]');
    for (i = 0; i < bgs.length; i++) fixBg(bgs[i]);
    // The page removed an image we stood in for: remove our canvas too.
    for (i = shown.length - 1; i >= 0; i--) if (!shown[i].isConnected || !shown[i].__poaCanvas) { if (!shown[i].isConnected) unreplace(shown[i]); shown.splice(i, 1); }
  }
  document.addEventListener("load", function (e) { if (e.target && e.target.tagName === "IMG") fix(e.target); }, true);
  document.addEventListener("error", function (e) { if (e.target && e.target.tagName === "IMG" && ANY.test(e.target.src)) done(e.target); }, true);
  if (document.readyState !== "loading") scan(); else document.addEventListener("DOMContentLoaded", scan);
  if (window.MutationObserver) new MutationObserver(function () { if (!queued) { queued = true; requestAnimationFrame(function () { queued = false; scan(); }); } }).observe(document.documentElement, { subtree: true, childList: true, attributes: true, attributeFilter: ["src", "srcset", "style"] });
})();
