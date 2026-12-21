/**
 * WPPhoto browser-side pre-upload image processor.
 *
 * Performs local HTML5 Canvas resize (`maxEdgePx`), EXIF/GPS stripping,
 * optional watermark drawing (`corner` | `tile` | `center`), and WebP
 * conversion (verified via `toDataURL('image/webp')`) before WordPress
 * Plupload or native file inputs upload the file.
 *
 * Automatically skips `skipFormats` (default GIF & SVG), files < 15KB,
 * and huge images > 25MP without ever blocking uploads.
 */
(function () {
  'use strict';

  var cfg = window.wpphotoPreuploadConfig || {};
  if (!cfg || !cfg.enabled) {
    return;
  }

  var MIN_BYTES = Number(cfg.minBytes) || 15360;
  var MAX_PIXELS = Number(cfg.maxPixels) || 25000000;
  var QUALITY = Math.min(1, Math.max(0.05, Number(cfg.quality) || 0.82));
  var MAX_EDGE_PX = Math.min(8192, Math.max(640, Number(cfg.maxEdgePx) || 2560));
  var SKIP_FORMATS = Array.isArray(cfg.skipFormats) ? cfg.skipFormats.map(function (s) { return String(s).toLowerCase(); }) : ['gif', 'svg'];
  var SUPPORTED_MIMES = {
    'image/jpeg': 'jpg',
    'image/jpg': 'jpg',
    'image/png': 'png',
    'image/webp': 'webp',
    'image/bmp': 'bmp',
  };

  var CAN_WEBP = (function () {
    if (!cfg.webp) {
      return false;
    }
    try {
      var c = document.createElement('canvas');
      c.width = 2;
      c.height = 2;
      return c.toDataURL('image/webp').indexOf('data:image/webp') === 0;
    } catch (e) {
      return false;
    }
  })();

  function isSessionActive() {
    var box = document.getElementById('wpphoto-preupload-active');
    if (box && typeof box.checked === 'boolean') {
      return box.checked;
    }
    return window.wpphotoPreuploadPaused !== true;
  }

  function detectFormat(file) {
    var mime = (file && file.type ? String(file.type) : '').toLowerCase();
    if (mime === 'image/gif') return 'gif';
    if (mime === 'image/svg+xml') return 'svg';
    if (mime === 'image/png') return 'png';
    if (mime === 'image/webp') return 'webp';
    if (mime === 'image/jpeg' || mime === 'image/jpg') return 'jpg';
    var name = (file && file.name ? String(file.name) : '').toLowerCase();
    var m = name.match(/\.([a-z0-9]+)$/);
    return m ? m[1] : '';
  }

  function shouldProcess(file) {
    if (!file || file._wpphotoProcessed || !isSessionActive()) {
      return false;
    }
    if (typeof file.size === 'number' && file.size > 0 && file.size < MIN_BYTES) {
      return false;
    }
    var fmt = detectFormat(file);
    if (!fmt || SKIP_FORMATS.indexOf(fmt) !== -1) {
      return false;
    }
    if (fmt === 'gif' || fmt === 'svg') {
      return false;
    }
    var mime = (file.type || '').toLowerCase();
    if (mime && !SUPPORTED_MIMES[mime]) {
      return false;
    }
    if (!mime && ['jpg', 'jpeg', 'png', 'webp', 'bmp'].indexOf(fmt) === -1) {
      return false;
    }
    return true;
  }

  function loadImageFromFile(file) {
    return new Promise(function (resolve, reject) {
      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () {
        URL.revokeObjectURL(url);
        resolve(img);
      };
      img.onerror = function () {
        URL.revokeObjectURL(url);
        reject(new Error('decode-failed'));
      };
      img.src = url;
    });
  }

  var wmLogoCache = null;

  function loadLogoImage(url) {
    if (!url) {
      return Promise.resolve(null);
    }
    if (wmLogoCache && wmLogoCache.url === url) {
      return wmLogoCache.promise;
    }
    var p = new Promise(function (resolve) {
      var img = new Image();
      img.crossOrigin = 'anonymous';
      img.onload = function () {
        resolve((img.naturalWidth || img.width) > 0 ? img : null);
      };
      img.onerror = function () {
        resolve(null);
      };
      img.src = url;
    });
    wmLogoCache = { url: url, promise: p };
    return p;
  }

  function drawLogoWatermark(ctx, width, height, logoImg, mode, opacity) {
    var nw = logoImg.naturalWidth || logoImg.width || 1;
    var nh = logoImg.naturalHeight || logoImg.height || 1;
    var maxSide = Math.max(36, Math.min(220, Math.round(Math.min(width, height) * (mode === 'center' ? 0.24 : 0.16))));
    var ratio = Math.min(maxSide / nw, maxSide / nh);
    var drawW = Math.max(20, Math.round(nw * ratio));
    var drawH = Math.max(20, Math.round(nh * ratio));

    ctx.save();
    ctx.globalAlpha = opacity;
    if (mode === 'center') {
      ctx.drawImage(logoImg, (width - drawW) / 2, (height - drawH) / 2, drawW, drawH);
    } else if (mode === 'tile') {
      ctx.globalAlpha = Math.max(0.12, opacity * 0.72);
      var stepX = Math.max(160, Math.round(drawW * 2.4));
      var stepY = Math.max(130, Math.round(drawH * 2.4));
      ctx.translate(width / 2, height / 2);
      ctx.rotate(-Math.PI / 6);
      var span = Math.ceil(Math.sqrt(width * width + height * height));
      for (var y = -span; y <= span; y += stepY) {
        for (var x = -span; x <= span; x += stepX) {
          ctx.drawImage(logoImg, x - drawW / 2, y - drawH / 2, drawW, drawH);
        }
      }
    } else {
      var pad = Math.max(16, Math.round(Math.min(width, height) * 0.032));
      ctx.drawImage(logoImg, width - drawW - pad, height - drawH - pad, drawW, drawH);
    }
    ctx.restore();
  }

  function drawTextWatermark(ctx, width, height, text, mode, opacity) {
    if (!text) {
      return;
    }
    var baseSize = Math.max(14, Math.min(48, Math.round(Math.min(width, height) * 0.032)));
    ctx.save();
    ctx.font = '500 ' + baseSize + 'px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
    ctx.fillStyle = 'rgba(255, 255, 255, ' + opacity.toFixed(2) + ')';
    ctx.strokeStyle = 'rgba(0, 0, 0, ' + Math.min(0.45, opacity * 0.55).toFixed(2) + ')';
    ctx.lineWidth = Math.max(1, Math.round(baseSize / 16));

    if (mode === 'center') {
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.strokeText(text, width / 2, height / 2);
      ctx.fillText(text, width / 2, height / 2);
    } else if (mode === 'tile') {
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      var tileOp = Math.max(0.12, opacity * 0.72);
      ctx.fillStyle = 'rgba(255, 255, 255, ' + tileOp.toFixed(2) + ')';
      ctx.strokeStyle = 'rgba(0, 0, 0, ' + (tileOp * 0.5).toFixed(2) + ')';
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

  function replaceExt(name, newExt) {
    var base = String(name || 'image');
    if (/\.[a-z0-9]+$/i.test(base)) {
      return base.replace(/\.[a-z0-9]+$/i, '.' + newExt);
    }
    return base + '.' + newExt;
  }

  function canvasToBlob(canvas, mime, quality) {
    return new Promise(function (resolve) {
      if (typeof canvas.toBlob === 'function') {
        canvas.toBlob(function (blob) {
          resolve(blob || null);
        }, mime, quality);
        return;
      }
      try {
        var dataUrl = canvas.toDataURL(mime, quality);
        var parts = dataUrl.split(',');
        var bin = window.atob(parts[1] || '');
        var bytes = new Uint8Array(bin.length);
        for (var i = 0; i < bin.length; i += 1) {
          bytes[i] = bin.charCodeAt(i);
        }
        resolve(new Blob([bytes], { type: mime }));
      } catch (e) {
        resolve(null);
      }
    });
  }

  function processFile(nativeFile) {
    if (!shouldProcess(nativeFile)) {
      return Promise.resolve({ file: nativeFile, changed: false });
    }

    return loadImageFromFile(nativeFile)
      .then(function (img) {
        var srcW = img.naturalWidth || img.width || 0;
        var srcH = img.naturalHeight || img.height || 0;
        if (srcW <= 0 || srcH <= 0 || srcW * srcH > MAX_PIXELS) {
          return { file: nativeFile, changed: false };
        }

        var targetW = srcW;
        var targetH = srcH;
        var resized = false;
        if (cfg.maxEdge && Math.max(srcW, srcH) > MAX_EDGE_PX) {
          var scale = MAX_EDGE_PX / Math.max(srcW, srcH);
          targetW = Math.max(1, Math.round(srcW * scale));
          targetH = Math.max(1, Math.round(srcH * scale));
          resized = true;
        }

        var srcMime = (nativeFile.type || 'image/jpeg').toLowerCase();
        var targetMime = CAN_WEBP
          ? 'image/webp'
          : (srcMime === 'image/png' ? 'image/png' : 'image/jpeg');
        var wmType = String(cfg.watermarkType || 'text');
        var wmOpacity = Math.min(0.85, Math.max(0.1, Number(cfg.watermarkOpacity) || 0.38));
        var wantWatermark = Boolean(cfg.watermark && ((wmType === 'logo' && cfg.watermarkLogoUrl) || cfg.watermarkText));
        var wantWebp = targetMime === 'image/webp' && srcMime !== 'image/webp';
        var wantStrip = Boolean(cfg.stripExif);

        if (!resized && !wantWebp && !wantStrip && !wantWatermark) {
          return { file: nativeFile, changed: false };
        }

        var canvas = document.createElement('canvas');
        canvas.width = targetW;
        canvas.height = targetH;
        var ctx = canvas.getContext('2d');
        if (!ctx) {
          return { file: nativeFile, changed: false };
        }
        ctx.drawImage(img, 0, 0, targetW, targetH);

        var wmStep = Promise.resolve();
        if (wantWatermark) {
          var wmMode = String(cfg.watermarkMode || 'corner');
          if (wmType === 'logo' && cfg.watermarkLogoUrl) {
            wmStep = loadLogoImage(String(cfg.watermarkLogoUrl)).then(function (logoImg) {
              if (logoImg) {
                drawLogoWatermark(ctx, targetW, targetH, logoImg, wmMode, wmOpacity);
              } else if (cfg.watermarkText) {
                drawTextWatermark(ctx, targetW, targetH, String(cfg.watermarkText), wmMode, wmOpacity);
              }
            });
          } else {
            drawTextWatermark(ctx, targetW, targetH, String(cfg.watermarkText), wmMode, wmOpacity);
          }
        }

        return wmStep.then(function () {
          return canvasToBlob(canvas, targetMime, QUALITY);
        }).then(function (blob) {
          if (!blob || !blob.size) {
            return { file: nativeFile, changed: false };
          }
          // If only same-format recompression without resize/watermark/EXIF strip, keep original if larger.
          if (!resized && !wantWatermark && !wantStrip && targetMime === srcMime && blob.size >= nativeFile.size) {
            return { file: nativeFile, changed: false };
          }
          var outName = targetMime === 'image/webp'
            ? replaceExt(nativeFile.name, 'webp')
            : (targetMime === 'image/jpeg' && srcMime === 'image/bmp'
              ? replaceExt(nativeFile.name, 'jpg')
              : nativeFile.name);
          var outFile = new File([blob], outName, {
            type: targetMime,
            lastModified: Date.now(),
          });
          outFile._wpphotoProcessed = true;
          return {
            file: outFile,
            changed: true,
            savedBytes: Math.max(0, (nativeFile.size || 0) - blob.size),
          };
        });
      })
      .catch(function () {
        // Never block WordPress uploads on client canvas errors.
        return { file: nativeFile, changed: false };
      });
  }

  function updateSummarySavings(savedBytes, count) {
    if (!count) {
      return;
    }
    var summaryEl = document.getElementById('wpphoto-media-preupload-summary');
    if (summaryEl && savedBytes > 0) {
      var kb = Math.round(savedBytes / 1024);
      summaryEl.textContent = '已完成 ' + count + ' 张本地预处理（本次节省约 ' + kb + ' KB）';
    }
    try {
      window.dispatchEvent(new CustomEvent('wpphoto:preupload-done', {
        detail: { count: count, savedBytes: savedBytes },
      }));
    } catch (e) {
      // Ignore CustomEvent issues in legacy browsers.
    }
  }

  function bindPluploadInstance(uploader) {
    if (!uploader || uploader._wpphotoPreuploadBound || typeof uploader.bind !== 'function') {
      return;
    }
    uploader._wpphotoPreuploadBound = true;

    uploader.bind('FilesAdded', function (up, files) {
      if (!Array.isArray(files) || files.length === 0 || !isSessionActive()) {
        return;
      }

      var pending = files.filter(function (plFile) {
        var nativeFile = plFile && typeof plFile.getNative === 'function' ? plFile.getNative() : null;
        return Boolean(nativeFile && shouldProcess(nativeFile));
      });
      if (pending.length === 0) {
        return;
      }

      if (typeof up.stop === 'function') {
        up.stop();
      }

      var totalSaved = 0;
      var processedCount = 0;

      Promise.all(
        pending.map(function (plFile) {
          var nativeFile = plFile.getNative();
          return processFile(nativeFile).then(function (result) {
            if (!result || !result.changed || !result.file) {
              return;
            }
            processedCount += 1;
            totalSaved += result.savedBytes || 0;
            var replaced = false;
            try {
              var src = typeof plFile.getSource === 'function' ? plFile.getSource() : null;
              if (src && typeof src.setSource === 'function') {
                src.setSource(result.file);
                plFile.name = result.file.name;
                plFile.type = result.file.type;
                plFile.size = result.file.size;
                plFile.origSize = result.file.size;
                replaced = true;
              }
            } catch (e) {
              replaced = false;
            }
            if (!replaced && typeof up.removeFile === 'function' && typeof up.addFile === 'function') {
              up.removeFile(plFile);
              up.addFile(result.file, result.file.name);
            }
          });
        })
      ).then(function () {
        updateSummarySavings(totalSaved, processedCount);
        if (typeof up.start === 'function') {
          up.start();
        }
      });
    }, null, 1);
  }

  function hookWpUploader() {
    if (window.uploader && typeof window.uploader.bind === 'function') {
      bindPluploadInstance(window.uploader);
    }
    if (window.wp && window.wp.Uploader && !window.wp.Uploader._wpphotoPatched) {
      window.wp.Uploader._wpphotoPatched = true;
      var OrigInit = window.wp.Uploader.prototype.init;
      window.wp.Uploader.prototype.init = function () {
        var res = OrigInit ? OrigInit.apply(this, arguments) : undefined;
        if (this.uploader) {
          bindPluploadInstance(this.uploader);
        }
        return res;
      };
    }
  }

  function hookNativeFileInputs() {
    var input = document.querySelector('input[type="file"][name="async-upload"]');
    if (!input || input._wpphotoBound || typeof window.DataTransfer !== 'function') {
      return;
    }
    input._wpphotoBound = true;
    input.addEventListener('change', function () {
      if (!input.files || input.files.length === 0 || !isSessionActive()) {
        return;
      }
      var list = Array.prototype.slice.call(input.files);
      if (!list.some(shouldProcess)) {
        return;
      }
      var totalSaved = 0;
      var count = 0;
      Promise.all(list.map(processFile)).then(function (results) {
        var dt = new DataTransfer();
        results.forEach(function (res, idx) {
          var f = res && res.file ? res.file : list[idx];
          if (res && res.changed) {
            count += 1;
            totalSaved += res.savedBytes || 0;
          }
          dt.items.add(f);
        });
        input.files = dt.files;
        updateSummarySavings(totalSaved, count);
      });
    });
  }

  function boot() {
    hookWpUploader();
    hookNativeFileInputs();
    // Classic media-new.php initializes `window.uploader` on DOM ready.
    window.setTimeout(hookWpUploader, 400);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
