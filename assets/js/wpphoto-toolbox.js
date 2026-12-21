/**
 * WPPhoto (文派图库) Tab 4 (`工具`) browser-local batch image & SVG workbench.
 *
 * Performs 100% browser-side processing without uploading to external servers:
 * - `compress`: local compression preserving original format (JPEG / WebP / PNG) + strip GPS/camera info
 * - `webp`: batch WebP transcoding
 * - `resize`: max-edge proportional scaling + strip GPS/camera info
 * - `watermark`: batch corner / tiled / centered text watermark
 * - `svg`: DOMParser whitelist sanitization + optional monochrome hex replacement
 * Supports individual or batch local download and direct WP REST Media Library upload.
 */
(function () {
  'use strict';

  var core = window.WPPhotoAdmin;
  if (!core) {
    return;
  }

  var MAX_BATCH = 20;
  var ALLOWED_SVG_TAGS = {
    svg: true, g: true, defs: true, symbol: true, use: true, title: true, desc: true,
    path: true, circle: true, ellipse: true, rect: true, line: true, polyline: true,
    polygon: true, lineargradient: true, radialgradient: true, stop: true, clippath: true,
    mask: true, pattern: true, text: true, tspan: true,
  };

  function replaceExt(name, ext) {
    var base = String(name || 'image');
    return /\.[a-z0-9]+$/i.test(base) ? base.replace(/\.[a-z0-9]+$/i, '.' + ext) : base + '.' + ext;
  }

  function loadImage(file) {
    return new Promise(function (resolve, reject) {
      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () { URL.revokeObjectURL(url); resolve(img); };
      img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('暂时无法读取该图片文件，请检查图片是否损坏。')); };
      img.src = url;
    });
  }

  function drawWatermark(ctx, width, height, text, pos) {
    if (!text) {
      return;
    }
    var baseSize = Math.max(14, Math.min(48, Math.round(Math.min(width, height) * 0.034)));
    ctx.save();
    ctx.font = '400 ' + baseSize + 'px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
    ctx.fillStyle = 'rgba(255, 255, 255, 0.56)';
    ctx.strokeStyle = 'rgba(0, 0, 0, 0.28)';
    ctx.lineWidth = Math.max(1, Math.round(baseSize / 16));

    if (pos === 'center') {
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.strokeText(text, width / 2, height / 2);
      ctx.fillText(text, width / 2, height / 2);
    } else if (pos === 'tile') {
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillStyle = 'rgba(255, 255, 255, 0.3)';
      ctx.strokeStyle = 'rgba(0, 0, 0, 0.16)';
      var stepX = Math.max(220, Math.round(ctx.measureText(text).width + baseSize * 3));
      var stepY = Math.max(140, Math.round(baseSize * 5));
      ctx.translate(width / 2, height / 2);
      ctx.rotate(-Math.PI / 6);
      var span = Math.ceil(Math.sqrt(width * width + height * height));
      for (var y = -span; y <= span; y += stepY) {
        for (var x = -span; x <= span; x += stepX) {
          ctx.strokeText(text, x, y);
          ctx.fillText(text, x, y);
        }
      }
    } else {
      var pad = Math.max(14, Math.round(baseSize * 0.9));
      ctx.textAlign = 'right';
      ctx.textBaseline = 'bottom';
      ctx.strokeText(text, width - pad, height - pad);
      ctx.fillText(text, width - pad, height - pad);
    }
    ctx.restore();
  }

  function sanitizeAndRecolorSvg(rawText, recolorOn, targetHex) {
    var cleanedInput = String(rawText || '')
      .replace(/^\uFEFF/, '')
      .replace(/<\?[\s\S]*?\?>/g, '')
      .replace(/<!DOCTYPE[\s\S]*?>/gi, '')
      .replace(/<!ENTITY[\s\S]*?>/gi, '');
    var doc = new DOMParser().parseFromString(cleanedInput, 'image/svg+xml');
    var root = doc.documentElement;
    if (!root || root.nodeName.toLowerCase() !== 'svg' || doc.querySelector('parsererror')) {
      throw new Error('暂时无法解析该 SVG 文件，请检查文件内容是否完整。');
    }

    var removedCount = 0;
    function walkNode(el) {
      if (el.attributes) {
        var rmAttrs = [];
        for (var a = 0; a < el.attributes.length; a += 1) {
          var attr = el.attributes[a];
          var aname = attr.name.toLowerCase();
          var aval = String(attr.value || '');
          if (aname.indexOf('on') === 0 || /javascript\s*:|vbscript\s*:|data\s*:\s*text\/html/i.test(aval)) {
            rmAttrs.push(attr.name);
          } else if (recolorOn && targetHex && (aname === 'fill' || aname === 'stroke') && aval !== 'none' && aval.indexOf('url(') !== 0) {
            el.setAttribute(attr.name, targetHex);
          }
        }
        rmAttrs.forEach(function (n) { el.removeAttribute(n); removedCount += 1; });
      }
      for (var i = el.childNodes.length - 1; i >= 0; i -= 1) {
        var child = el.childNodes[i];
        if (child.nodeType === 8 || child.nodeType === 7) {
          el.removeChild(child);
        } else if (child.nodeType === 1) {
          var tag = child.localName ? child.localName.toLowerCase() : child.nodeName.toLowerCase();
          if (!ALLOWED_SVG_TAGS[tag]) {
            el.removeChild(child);
            removedCount += 1;
          } else {
            walkNode(child);
          }
        }
      }
    }

    walkNode(root);
    if (!root.getAttribute('xmlns')) {
      root.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
    }
    if (recolorOn && targetHex) {
      if (root.getAttribute('stroke') && root.getAttribute('stroke') !== 'none') {
        root.setAttribute('stroke', targetHex);
      } else if (root.getAttribute('fill') !== 'none') {
        root.setAttribute('fill', targetHex);
      }
    }
    return { svg: new XMLSerializer().serializeToString(root), removed: removedCount };
  }

  function initToolbox() {
    var box = document.querySelector('[data-wpphoto-toolbox]');
    if (!box) {
      return;
    }

    var bitmapParams = document.getElementById('wpphoto-tool-params-bitmap');
    var wmParams = document.getElementById('wpphoto-tool-params-watermark');
    var svgParams = document.getElementById('wpphoto-tool-params-svg');
    var qualityInput = document.getElementById('wpphoto-tool-quality');
    var qualityVal = document.getElementById('wpphoto-tool-quality-val');
    var maxEdgeInput = document.getElementById('wpphoto-tool-max-edge');
    var wmTextInput = document.getElementById('wpphoto-tool-wm-text');
    var svgRecolorBox = document.getElementById('wpphoto-tool-svg-recolor');
    var svgColorHex = document.getElementById('wpphoto-tool-svg-hex');
    var dropzone = document.getElementById('wpphoto-tool-dropzone');
    var fileInput = document.getElementById('wpphoto-tool-files');
    var statusEl = document.getElementById('wpphoto-tool-status');
    var resultsEl = document.getElementById('wpphoto-tool-results');
    var actionsEl = document.getElementById('wpphoto-tool-actions');
    var uploadAllBtn = document.getElementById('wpphoto-tool-upload-all');
    var reprocessBtn = document.getElementById('wpphoto-tool-reprocess');
    var downloadAllBtn = document.getElementById('wpphoto-tool-download-all');
    var clearBtn = document.getElementById('wpphoto-tool-clear');
    var lbDialog = document.getElementById('wpphoto-batch-lightbox');
    var lbImg = document.getElementById('wpphoto-batch-lb-img');
    var lbTitle = document.getElementById('wpphoto-batch-lb-title');
    var lbMeta = document.getElementById('wpphoto-batch-lb-meta');
    var lbClose = document.getElementById('wpphoto-batch-lb-close');

    var sourceFiles = [];
    var processedItems = [];

    function currentMode() {
      var r = box.querySelector('input[name="wpphoto_tool_mode"]:checked');
      return r ? r.value : 'compress';
    }

    function currentWmPos() {
      var r = box.querySelector('input[name="wpphoto_tool_wm_pos"]:checked');
      return r ? r.value : 'corner';
    }

    function syncModePanels() {
      var mode = currentMode();
      if (bitmapParams) { bitmapParams.hidden = mode === 'svg'; }
      if (wmParams) { wmParams.hidden = mode !== 'watermark'; }
      if (svgParams) { svgParams.hidden = mode !== 'svg'; }
    }

    function processSingleFile(file) {
      var mode = currentMode();
      var isSvg = file.type === 'image/svg+xml' || /\.svg$/i.test(file.name);

      if (isSvg || mode === 'svg') {
        if (!isSvg) {
          return Promise.reject(new Error('SVG 净化模式仅支持选择 .svg 矢量文件。'));
        }
        return file.text().then(function (rawText) {
          var hex = svgColorHex && /^#[0-9A-Fa-f]{6}$/.test(svgColorHex.value.trim()) ? svgColorHex.value.trim().toUpperCase() : '#3858E9';
          var res = sanitizeAndRecolorSvg(rawText, Boolean(svgRecolorBox && svgRecolorBox.checked), hex);
          var blob = new Blob([res.svg], { type: 'image/svg+xml;charset=utf-8' });
          return {
            name: replaceExt(file.name, 'svg'),
            origBytes: file.size || rawText.length,
            outBytes: blob.size,
            mime: 'image/svg+xml',
            svgMarkup: res.svg,
            dataUrl: '',
            previewUrl: 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(res.svg),
            note: res.removed > 0 ? '已清理 ' + res.removed + ' 处风险属性或节点' : '已通过白名单净化',
            uploaded: false,
          };
        });
      }

      var quality = Math.min(0.95, Math.max(0.5, (Number(qualityInput && qualityInput.value) || 82) / 100));
      var maxEdge = Math.min(8192, Math.max(320, Number(maxEdgeInput && maxEdgeInput.value) || 1920));

      return loadImage(file).then(function (img) {
        var srcW = img.naturalWidth || img.width || 1;
        var srcH = img.naturalHeight || img.height || 1;
        var dstW = srcW;
        var dstH = srcH;
        if (Math.max(srcW, srcH) > maxEdge) {
          var ratio = maxEdge / Math.max(srcW, srcH);
          dstW = Math.max(1, Math.round(srcW * ratio));
          dstH = Math.max(1, Math.round(srcH * ratio));
        }

        var canvas = document.createElement('canvas');
        canvas.width = dstW;
        canvas.height = dstH;
        var ctx = canvas.getContext('2d');
        ctx.drawImage(img, 0, 0, dstW, dstH);

        if (mode === 'watermark') {
          var wmText = wmTextInput ? wmTextInput.value.trim() : '';
          drawWatermark(ctx, dstW, dstH, wmText || '版权所有', currentWmPos());
        }

        var targetMime = 'image/jpeg';
        var ext = 'jpg';
        if (mode === 'webp' || file.type === 'image/webp') {
          targetMime = 'image/webp';
          ext = 'webp';
        } else if (file.type === 'image/png' && mode !== 'compress') {
          targetMime = 'image/png';
          ext = 'png';
        } else if (file.type === 'image/png') {
          targetMime = core.cfg.hostWebp !== false ? 'image/webp' : 'image/png';
          ext = targetMime === 'image/webp' ? 'webp' : 'png';
        }

        var dataUrl = canvas.toDataURL(targetMime, quality);
        if (targetMime === 'image/webp' && dataUrl.indexOf('data:image/webp') !== 0) {
          targetMime = 'image/jpeg';
          ext = 'jpg';
          dataUrl = canvas.toDataURL(targetMime, quality);
        }

        var b64Part = dataUrl.split(',')[1] || '';
        var outBytes = Math.round((b64Part.length * 3) / 4);
        var savedPct = file.size > outBytes ? Math.round(((file.size - outBytes) / file.size) * 100) : 0;

        return {
          name: replaceExt(file.name, ext),
          origBytes: file.size || outBytes,
          outBytes: outBytes,
          mime: targetMime,
          svgMarkup: '',
          dataUrl: dataUrl,
          previewUrl: dataUrl,
          note: dstW + '×' + dstH + (savedPct > 0 ? ' · 节省 ' + savedPct + '%' : ' · 已清除位置信息'),
          uploaded: false,
        };
      });
    }

    function downloadItem(item) {
      if (item.svgMarkup) {
        var blob = new Blob([item.svgMarkup], { type: 'image/svg+xml;charset=utf-8' });
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = item.name;
        a.click();
        window.setTimeout(function () { URL.revokeObjectURL(url); }, 400);
        return;
      }
      var link = document.createElement('a');
      link.href = item.dataUrl;
      link.download = item.name;
      link.click();
    }

    function uploadItem(item, btn) {
      if (item.uploaded) {
        return Promise.resolve();
      }
      core.setButtonBusy(btn, true, '正在存入');
      return core.restFetch('/upload-local', {
        method: 'POST',
        body: JSON.stringify({ filename: item.name, data_url: item.dataUrl || '', svg_markup: item.svgMarkup || '' }),
      }).then(function (res) {
        item.uploaded = true;
        if (btn) {
          core.setButtonBusy(btn, false, '', '已存媒体库');
          btn.className = 'btn btn-ghost btn-sm';
          btn.disabled = true;
        }
        return res;
      }).catch(function (err) {
        core.setButtonBusy(btn, false, '', '存入媒体库');
        core.notify((err && err.message) || '暂时无法存入媒体库，请稍后重试。', 'bad');
        throw err;
      });
    }

    function openBatchPreview(item) {
      if (!lbDialog || !lbImg || !item) {
        return;
      }
      lbImg.src = item.previewUrl;
      lbImg.alt = item.name;
      if (lbTitle) { lbTitle.textContent = item.name; }
      if (lbMeta) { lbMeta.textContent = core.formatBytes(item.origBytes) + ' → ' + core.formatBytes(item.outBytes) + ' · ' + item.note; }
      if (typeof lbDialog.showModal === 'function') {
        if (!lbDialog.open) { lbDialog.showModal(); }
      } else {
        lbDialog.setAttribute('open', 'open');
      }
    }

    function closeBatchDialog() {
      if (!lbDialog) { return; }
      if (typeof lbDialog.close === 'function' && lbDialog.open) { lbDialog.close(); } else { lbDialog.removeAttribute('open'); }
    }
    if (lbClose && lbDialog) {
      lbClose.addEventListener('click', closeBatchDialog);
      lbDialog.addEventListener('click', function (ev) { if (ev.target === lbDialog) { closeBatchDialog(); } });
    }

    function renderResults() {
      if (!resultsEl || !actionsEl) { return; }
      if (processedItems.length === 0) {
        resultsEl.hidden = true;
        actionsEl.hidden = true;
        resultsEl.innerHTML = '';
        return;
      }
      resultsEl.hidden = false;
      actionsEl.hidden = false;
      resultsEl.innerHTML = processedItems.map(function (it, idx) {
        var sizeLine = core.formatBytes(it.origBytes) + ' → ' + core.formatBytes(it.outBytes) + ' · ' + it.note;
        return '<div class="wpphoto-batch-list__row"><div class="wpphoto-batch-list__lead">' +
          '<button type="button" class="wpphoto-batch-list__thumb-btn" data-wpphoto-batch-preview="' + idx + '" aria-label="点击查看大图预览">' +
          '<img class="wpphoto-batch-list__thumb" src="' + core.escapeText(it.previewUrl) + '" alt="' + core.escapeText(it.name) + '"></button>' +
          '<div><span class="wpphoto-picker-grid__title">' + core.escapeText(it.name) + '</span>' +
          '<div class="wpphoto-picker-grid__meta">' + core.escapeText(sizeLine) + ' · 点击缩略图看全图</div></div></div>' +
          '<div class="wenpai-row"><button type="button" class="btn btn-secondary btn-sm" data-wpphoto-batch-dl="' + idx + '">下载文件</button>' +
          '<button type="button" class="btn btn-primary btn-sm" data-wpphoto-batch-up="' + idx + '">存入媒体库</button></div></div>';
      }).join('');
    }
    function runBatch(files, replaceAll) {
      var list = Array.prototype.slice.call(files || []).slice(0, MAX_BATCH);
      if (list.length === 0) { return; }
      if (statusEl) { statusEl.textContent = '正在本地处理 ' + list.length + ' 个文件'; }
      Promise.all(list.map(function (f) {
        return processSingleFile(f).catch(function (err) {
          core.notify((err && err.message) || '部分文件无法处理，已自动跳过。', 'bad');
          return null;
        });
      })).then(function (items) {
        var valid = items.filter(Boolean);
        processedItems = replaceAll ? valid : processedItems.concat(valid).slice(0, MAX_BATCH);
        renderResults();
        if (statusEl) { statusEl.textContent = '已完成本地处理，当前队列共 ' + processedItems.length + ' 个文件（点击缩略图可看完整效果）。'; }
      });
    }
    function handleFiles(fileList) {
      var incoming = Array.prototype.slice.call(fileList || []).slice(0, MAX_BATCH);
      if (incoming.length === 0) { return; }
      sourceFiles = sourceFiles.concat(incoming).slice(0, MAX_BATCH);
      runBatch(incoming, false);
    }
    box.querySelectorAll('input[name="wpphoto_tool_mode"]').forEach(function (r) { r.addEventListener('change', syncModePanels); });
    if (qualityInput) { qualityInput.addEventListener('input', function () { if (qualityVal) { qualityVal.textContent = qualityInput.value + '%'; } }); }
    if (fileInput) { fileInput.addEventListener('change', function () { handleFiles(fileInput.files); fileInput.value = ''; }); }
    if (dropzone) {
      ['dragenter', 'dragover'].forEach(function (evName) {
        dropzone.addEventListener(evName, function (ev) { ev.preventDefault(); dropzone.classList.add('is-dragover'); });
      });
      ['dragleave', 'drop'].forEach(function (evName) {
        dropzone.addEventListener(evName, function (ev) {
          ev.preventDefault();
          dropzone.classList.remove('is-dragover');
          if (evName === 'drop' && ev.dataTransfer && ev.dataTransfer.files) { handleFiles(ev.dataTransfer.files); }
        });
      });
    }

    resultsEl.addEventListener('click', function (ev) {
      var pvBtn = ev.target.closest('[data-wpphoto-batch-preview]');
      if (pvBtn) {
        var pvIt = processedItems[Number(pvBtn.getAttribute('data-wpphoto-batch-preview'))];
        if (pvIt) { openBatchPreview(pvIt); }
        return;
      }
      var dlBtn = ev.target.closest('[data-wpphoto-batch-dl]');
      if (dlBtn) {
        var it = processedItems[Number(dlBtn.getAttribute('data-wpphoto-batch-dl'))];
        if (it) { downloadItem(it); }
        return;
      }
      var upBtn = ev.target.closest('[data-wpphoto-batch-up]');
      if (upBtn) {
        var upIt = processedItems[Number(upBtn.getAttribute('data-wpphoto-batch-up'))];
        if (upIt) {
          uploadItem(upIt, upBtn).then(function (res) {
            if (res && res.wpsss_offloaded) {
              core.notify('已存入媒体库并同步至云存储（' + (res.wpsss_driver || '对象存储') + '）：' + upIt.name);
            } else {
              core.notify('已存入本站媒体库：' + upIt.name);
            }
          });
        }
      }
    });

    if (reprocessBtn) {
      reprocessBtn.addEventListener('click', function () {
        if (sourceFiles.length > 0) {
          runBatch(sourceFiles, true);
        }
      });
    }
    if (downloadAllBtn) {
      downloadAllBtn.addEventListener('click', function () { processedItems.forEach(downloadItem); });
    }
    if (uploadAllBtn) {
      uploadAllBtn.addEventListener('click', function () {
        core.setButtonBusy(uploadAllBtn, true, '正在存入');
        var buttons = resultsEl.querySelectorAll('[data-wpphoto-batch-up]');
        Promise.all(processedItems.map(function (it, idx) {
          return uploadItem(it, buttons[idx]).catch(function () {});
        })).then(function () {
          core.setButtonBusy(uploadAllBtn, false, '', '全部存入媒体库');
          core.notify('批量文件已存入本站媒体库。');
        });
      });
    }
    if (clearBtn) {
      clearBtn.addEventListener('click', function () {
        sourceFiles = [];
        processedItems = [];
        renderResults();
        if (statusEl) { statusEl.textContent = ''; }
      });
    }

    document.addEventListener('click', function (ev) {
      var cardLink = ev.target && ev.target.closest ? ev.target.closest('a[href^="#wpphoto-tool-mode-"]') : null;
      if (!cardLink) {
        return;
      }
      ev.preventDefault();
      var targetMode = cardLink.getAttribute('href').replace('#wpphoto-tool-mode-', '');
      var radio = box.querySelector('input[name="wpphoto_tool_mode"][value="' + targetMode + '"]');
      if (radio) {
        radio.checked = true;
        syncModePanels();
        var wb = document.getElementById('wpphoto-toolbox-workbench');
        if (wb && typeof wb.scrollIntoView === 'function') {
          wb.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      }
    });

    syncModePanels();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initToolbox);
  } else {
    initToolbox();
  }
})();
