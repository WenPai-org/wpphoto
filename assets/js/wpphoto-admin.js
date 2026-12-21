/**
 * WPPhoto (文派图库) Tier A admin shared runtime & icon rendering geometry.
 *
 * Exposes `window.WPPhotoAdmin` for modular tab controllers:
 * - `wpphoto-gallery.js` (Tab 1: 图库)
 * - `wpphoto-favicon.js` (Tab 2: 图标)
 * - `wpphoto-toolbox.js` (Tab 4: 工具)
 */
(function () {
  'use strict';

  var cfg = window.wpphotoAdminConfig || {};

  function restFetch(path, options) {
    var base = (cfg.restBase || '/wp-json/wpphoto/v1').replace(/\/$/, '');
    var opts = Object.assign(
      {
        credentials: 'same-origin',
        headers: {
          'X-WP-Nonce': cfg.restNonce || '',
          'Content-Type': 'application/json',
        },
      },
      options || {}
    );
    return window.fetch(base + path, opts).then(function (res) {
      return res
        .json()
        .catch(function () { return null; })
        .then(function (data) {
          if (!res.ok) {
            var msg = data && typeof data.message === 'string' && data.message
              ? data.message
              : '暂时无法完成请求，请稍后重试。';
            throw new Error(msg);
          }
          return data;
        });
    });
  }

  function escapeText(str) {
    var d = document.createElement('div');
    d.textContent = str == null ? '' : String(str);
    return d.innerHTML;
  }

  function resolveAssetUrl(url) {
    if (!url || typeof url !== 'string') {
      return '';
    }
    if (/^https?:\/\//i.test(url)) {
      return url;
    }
    var base = (cfg.motuBaseUrl || 'https://photos.motucloud.com').replace(/\/$/, '');
    return url.charAt(0) === '/' ? base + url : base + '/' + url;
  }

  function formatLicense(lic) {
    if (!lic) {
      return 'CC BY 4.0';
    }
    if (typeof lic === 'string') {
      return lic;
    }
    return lic.shortLabel || lic.spdxId || lic.label || 'CC BY 4.0';
  }

  function formatBytes(bytes) {
    var n = Number(bytes) || 0;
    if (n < 1024) {
      return n + ' B';
    }
    if (n < 1048576) {
      return (n / 1024).toFixed(1) + ' KB';
    }
    return (n / 1048576).toFixed(2) + ' MB';
  }

  function setButtonBusy(btn, busy, busyLabel, idleLabel) {
    if (!btn) {
      return;
    }
    if (busy) {
      btn.disabled = true;
      btn.setAttribute('aria-busy', 'true');
      if (busyLabel) {
        btn.textContent = busyLabel;
      }
    } else {
      btn.disabled = false;
      btn.removeAttribute('aria-busy');
      if (idleLabel) {
        btn.textContent = idleLabel;
      }
    }
  }

  function notify(msg, tone) {
    if (typeof window.wenpaiToast === 'function') {
      window.wenpaiToast(msg, tone || 'ok');
    }
  }

  function normalizeHex(raw) {
    var s = String(raw || '').trim();
    if (/^#[0-9a-fA-F]{6}$/.test(s)) {
      return s.toUpperCase();
    }
    if (/^#[0-9a-fA-F]{3}$/.test(s)) {
      return ('#' + s.charAt(1) + s.charAt(1) + s.charAt(2) + s.charAt(2) + s.charAt(3) + s.charAt(3)).toUpperCase();
    }
    return '';
  }

  function shiftHex(hex, delta) {
    var c = (normalizeHex(hex) || '#3858E9').slice(1);
    var r = Math.max(0, Math.min(255, parseInt(c.slice(0, 2), 16) + delta));
    var g = Math.max(0, Math.min(255, parseInt(c.slice(2, 4), 16) + delta));
    var b = Math.max(0, Math.min(255, parseInt(c.slice(4, 6), 16) + delta));
    var to2 = function (n) {
      var h = n.toString(16).toUpperCase();
      return h.length < 2 ? '0' + h : h;
    };
    return '#' + to2(r) + to2(g) + to2(b);
  }

  function relativeLuminance(hex) {
    var c = (normalizeHex(hex) || '#3858E9').slice(1);
    var chans = [
      parseInt(c.slice(0, 2), 16) / 255,
      parseInt(c.slice(2, 4), 16) / 255,
      parseInt(c.slice(4, 6), 16) / 255,
    ].map(function (v) {
      return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
    });
    return 0.2126 * chans[0] + 0.7152 * chans[1] + 0.0722 * chans[2];
  }

  function computeContrast(bgHex, bgMode) {
    if (bgMode === 'transparent') {
      var lumFg = relativeLuminance(bgHex);
      var ratioWhite = (Math.max(1.0, lumFg) + 0.05) / (Math.min(1.0, lumFg) + 0.05);
      return {
        fg: bgHex,
        ratio: ratioWhite,
        pill: ratioWhite >= 7 ? '极高对比' : ratioWhite >= 4.5 ? '对比达标' : ratioWhite >= 3 ? '图形达标' : '对比偏低',
        state: ratioWhite >= 3 ? 'ok' : 'warn',
      };
    }
    var lumBg = relativeLuminance(bgHex);
    var vsWhite = 1.05 / (lumBg + 0.05);
    var darkLum = relativeLuminance('#1E1E1E');
    var vsDark = (Math.max(lumBg, darkLum) + 0.05) / (Math.min(lumBg, darkLum) + 0.05);
    var fg = vsWhite >= vsDark ? '#FFFFFF' : '#1E1E1E';
    var best = Math.max(vsWhite, vsDark);
    return {
      fg: fg,
      ratio: best,
      pill: best >= 7 ? '极高对比' : best >= 4.5 ? '对比达标' : best >= 3 ? '图形达标' : '对比偏低',
      state: best >= 3 ? 'ok' : 'warn',
    };
  }

  function drawCanvasContainerPath(ctx, shape, inset) {
    var ins = inset || 0;
    var side = 512 - 2 * ins;
    ctx.beginPath();
    if (shape === 'circle') {
      ctx.arc(256, 256, 256 - ins, 0, Math.PI * 2);
    } else if (shape === 'square') {
      ctx.rect(ins, ins, side, side);
    } else if (shape === 'shield') {
      ctx.moveTo(256, 20);
      ctx.lineTo(460, 92);
      ctx.lineTo(460, 244);
      ctx.bezierCurveTo(460, 374, 372, 462, 256, 496);
      ctx.bezierCurveTo(140, 462, 52, 374, 52, 244);
      ctx.lineTo(52, 92);
      ctx.closePath();
    } else {
      var r = 112;
      ctx.moveTo(ins + r, ins);
      ctx.arcTo(ins + side, ins, ins + side, ins + side, r);
      ctx.arcTo(ins + side, ins + side, ins, ins + side, r);
      ctx.arcTo(ins, ins + side, ins, ins, r);
      ctx.arcTo(ins, ins, ins + side, ins, r);
      ctx.closePath();
    }
  }

  function buildCompositeSvg(state, displayPx) {
    var px = displayPx || 512;
    var info = computeContrast(state.bgColor, state.bgMode);
    var fg = info.fg;
    var defs = '';
    var fill = 'none';

    if (state.bgMode === 'solid') {
      fill = state.bgColor;
    } else if (state.bgMode === 'gradient') {
      var gradId = 'wpphoto-bg-grad-' + px;
      defs = '<defs><linearGradient id="' + gradId + '" x1="0%" y1="0%" x2="100%" y2="100%">' +
        '<stop offset="0%" stop-color="' + shiftHex(state.bgColor, 26) + '"/>' +
        '<stop offset="100%" stop-color="' + shiftHex(state.bgColor, -28) + '"/></linearGradient></defs>';
      fill = 'url(#' + gradId + ')';
    }

    var strokeAttrs = '';
    if (state.strokeOn) {
      var sCol = state.bgMode === 'transparent' ? state.bgColor : fg;
      var sOp = state.bgMode === 'transparent' ? '0.35' : '0.28';
      strokeAttrs = ' stroke="' + sCol + '" stroke-opacity="' + sOp + '" stroke-width="14"';
    }

    var bgEl = '';
    if (state.bgMode !== 'transparent' || state.strokeOn) {
      var ins = state.strokeOn ? 7 : 0;
      var side = 512 - 2 * ins;
      if (state.shape === 'circle') {
        bgEl = '<circle cx="256" cy="256" r="' + (state.strokeOn ? 245 : 256) + '" fill="' + fill + '"' + strokeAttrs + '/>';
      } else if (state.shape === 'square') {
        bgEl = '<rect x="' + ins + '" y="' + ins + '" width="' + side + '" height="' + side + '" rx="0" fill="' + fill + '"' + strokeAttrs + '/>';
      } else if (state.shape === 'shield') {
        bgEl = '<path d="M256 20 L460 92 V244 C460 374 372 462 256 496 C140 462 52 374 52 244 V92 Z" fill="' + fill + '"' + strokeAttrs + ' stroke-linejoin="round"/>';
      } else {
        bgEl = '<rect x="' + ins + '" y="' + ins + '" width="' + side + '" height="' + side + '" rx="112" fill="' + fill + '"' + strokeAttrs + '/>';
      }
    }

    var usable = 512 * (1 - 2 * (state.padPct / 100));
    var inner = '';
    if (state.mode === 'text') {
      var chars = (state.textChar || '文').slice(0, 2);
      var fontSize = Math.round(usable * (chars.length > 1 ? 0.56 : 0.72));
      var baselineY = Math.round(256 + fontSize * 0.34);
      inner = '<text x="256" y="' + baselineY + '" text-anchor="middle" font-family="sans-serif" font-size="' + fontSize + '" fill="' + fg + '">' + escapeText(chars) + '</text>';
    } else {
      var tmp = document.createElement('div');
      tmp.innerHTML = state.svgMarkup;
      var svgEl = tmp.querySelector('svg');
      var vb = (svgEl && svgEl.getAttribute('viewBox')) || state.viewBox || '0 0 24 24';
      var vbParts = vb.split(/[\s,]+/).map(Number);
      var vbW = vbParts[2] > 0 ? vbParts[2] : 24;
      var vbH = vbParts[3] > 0 ? vbParts[3] : 24;
      var scale = Math.min(usable / vbW, usable / vbH);
      var tx = (512 - vbW * scale) / 2;
      var ty = (512 - vbH * scale) / 2;
      var body = svgEl ? svgEl.innerHTML.replace(/currentColor/gi, fg) : '';
      var rootFill = svgEl ? (svgEl.getAttribute('fill') || '').toLowerCase() : '';
      var rootStroke = svgEl ? (svgEl.getAttribute('stroke') || '').toLowerCase() : '';
      var isStrokeIcon =
        rootFill === 'none' ||
        (rootStroke !== '' && rootStroke !== 'none') ||
        (/\bstroke\s*=/i.test(body) && /\bfill\s*=\s*["']none["']/i.test(body));
      var strokeAttr = isStrokeIcon ? ' stroke="' + fg + '" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"' : '';
      var fillAttr = isStrokeIcon ? ' fill="none"' : ' fill="' + fg + '"';
      inner = '<g transform="translate(' + tx.toFixed(2) + ',' + ty.toFixed(2) + ') scale(' + scale.toFixed(4) + ')"' + fillAttr + strokeAttr + '>' + body + '</g>';
    }

    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" width="' + px + '" height="' + px + '">' + defs + bgEl + inner + '</svg>';
  }

  function buildImageCanvasDataUrl(state) {
    var img = state.loadedImg;
    if (!img) {
      return '';
    }
    var canvas = document.createElement('canvas');
    canvas.width = 512;
    canvas.height = 512;
    var ctx = canvas.getContext('2d');
    if (!ctx) {
      return state.imageUrl;
    }

    var info = computeContrast(state.bgColor, state.bgMode);
    ctx.save();
    drawCanvasContainerPath(ctx, state.shape, 0);
    ctx.clip();

    if (state.bgMode === 'solid') {
      ctx.fillStyle = state.bgColor;
      ctx.fillRect(0, 0, 512, 512);
    } else if (state.bgMode === 'gradient') {
      var grad = ctx.createLinearGradient(0, 0, 512, 512);
      grad.addColorStop(0, shiftHex(state.bgColor, 26));
      grad.addColorStop(1, shiftHex(state.bgColor, -28));
      ctx.fillStyle = grad;
      ctx.fillRect(0, 0, 512, 512);
    }

    var padPx = Math.round(512 * (state.padPct / 100));
    var destSide = Math.max(64, 512 - 2 * padPx);
    var srcSide = Math.min(img.naturalWidth || 512, img.naturalHeight || 512);
    var sx = Math.max(0, Math.round(((img.naturalWidth || srcSide) - srcSide) / 2));
    var sy = Math.max(0, Math.round(((img.naturalHeight || srcSide) - srcSide) / 2));
    ctx.drawImage(img, sx, sy, srcSide, srcSide, padPx, padPx, destSide, destSide);
    ctx.restore();

    if (state.strokeOn) {
      ctx.save();
      drawCanvasContainerPath(ctx, state.shape, 7);
      ctx.strokeStyle = state.bgMode === 'transparent' ? state.bgColor : info.fg;
      ctx.globalAlpha = state.bgMode === 'transparent' ? 0.35 : 0.28;
      ctx.lineWidth = 14;
      ctx.lineJoin = 'round';
      ctx.stroke();
      ctx.restore();
    }

    return canvas.toDataURL('image/png');
  }

  function initSharedControls() {
    // 1. Shared inline API key panel (works on both Overview and Gallery tabs).
    var keyBox = document.getElementById('wpphoto-inline-key-box');
    if (keyBox) {
      var keyInput = document.getElementById('wpphoto-inline-key-input');
      var keySave = document.getElementById('wpphoto-inline-key-save');
      var keyStatus = document.getElementById('wpphoto-inline-key-status');
      document.addEventListener('click', function (ev) {
        var toggle = ev.target && ev.target.closest ? ev.target.closest('#wpphoto-toggle-key-box') : null;
        if (!toggle) { return; }
        ev.preventDefault();
        keyBox.hidden = !keyBox.hidden;
        if (!keyBox.hidden && keyInput) { keyInput.focus(); }
      });
      if (keySave && keyInput) {
        keySave.addEventListener('click', function () {
          var val = keyInput.value.trim();
          setButtonBusy(keySave, true, '校验中');
          if (keyStatus) { keyStatus.textContent = '正在保存并校验密钥'; }
          restFetch('/quota', { method: 'POST', body: JSON.stringify({ api_key: val }) })
            .then(function (data) {
              setButtonBusy(keySave, false, '', '保存并校验');
              var inlineEl = document.getElementById('wpphoto-quota-inline');
              if (inlineEl && data) {
                inlineEl.textContent = '今日高清剩余 ' + Number(data.daily_remaining || 0) + ' / ' + Number(data.daily_cap || 5) + ' 张';
              }
              if (val && data && data.key_valid === false) {
                if (keyStatus) { keyStatus.textContent = '密钥格式已保存，但在线校验未通过，请确认密钥有效。'; }
                notify('密钥在线校验未通过，请确认密钥是否已失效。', 'warn');
              } else {
                cfg.hasApiKey = Boolean(val);
                if (keyStatus) {
                  keyStatus.textContent = val
                    ? '密钥校验通过，已解锁更高站内额度与 4K 原图导入。'
                    : '已清除密钥并切回免费模式。';
                }
                keyBox.hidden = true;
                notify(val ? 'API 密钥已生效，站内图库与图标额度已提升。' : '已清除 API 密钥。');
                if (document.querySelector('[data-wpphoto-overview]')) {
                  window.setTimeout(function () { window.location.reload(); }, 500);
                }
              }
            })
            .catch(function (err) {
              setButtonBusy(keySave, false, '', '保存并校验');
              if (keyStatus) { keyStatus.textContent = (err && err.message) || '校验失败，请检查密钥格式。'; }
              notify((err && err.message) || '密钥保存失败。', 'bad');
            });
        });
      }
    }

    // 2. Settings 4K original key guard: show instant warning & prevent blind save without a key.
    var settingsForm = document.querySelector('[data-wpphoto-settings-form]');
    if (settingsForm) {
      var variantRadios = settingsForm.querySelectorAll('input[name="wpphoto_settings[default_variant]"]');
      var variantRow = document.getElementById('wenpai-f-wpphoto_settings-default_variant');
      if (variantRadios.length > 0 && variantRow) {
        var hintBox = document.createElement('div');
        hintBox.className = 'wpphoto-picker-hint';
        hintBox.id = 'wpphoto-4k-key-hint';
        hintBox.hidden = true;
        var advLink = cfg.advGalleryUrl
          ? ' <a href="' + escapeText(cfg.advGalleryUrl) + '">前往填写密钥</a>'
          : '';
        var devLink = !cfg.hideLinks && cfg.developersUrl
          ? ' · <a href="' + escapeText(cfg.developersUrl) + '" target="_blank" rel="noopener noreferrer">获取免费密钥 ↗</a>'
          : '';
        hintBox.innerHTML =
          '站内直接导入 4K 原图需先配置 API 密钥，前往墨图图库网页下载原图不受影响。' + advLink + devLink;
        var ctrlCol = variantRow.querySelector('.wenpai-field-ctrl, div:last-child') || variantRow;
        ctrlCol.appendChild(hintBox);

        var hasValidKeyNow = function () {
          if (cfg.hasApiKey) { return true; }
          var keyField = settingsForm.querySelector('input[name="wpphoto_settings[motu_api_key]"]');
          var typed = keyField ? String(keyField.value || '').trim() : '';
          return typed.indexOf('mp_live_') === 0 && typed.length >= 16;
        };
        var sync4kGuard = function () {
          var checked = settingsForm.querySelector('input[name="wpphoto_settings[default_variant]"]:checked');
          var visible = Boolean(checked && (!checked.closest || !checked.closest('[hidden]')));
          var needsKey = Boolean(visible && checked.value === 'original' && !hasValidKeyNow());
          hintBox.hidden = !needsKey;
          return needsKey;
        };
        variantRadios.forEach(function (r) { r.addEventListener('change', sync4kGuard); });
        var keyFieldEl = settingsForm.querySelector('input[name="wpphoto_settings[motu_api_key]"]');
        if (keyFieldEl) { keyFieldEl.addEventListener('input', sync4kGuard); }
        settingsForm.addEventListener('submit', function (ev) {
          if (sync4kGuard()) {
            ev.preventDefault();
            notify('请先填写有效的 API 密钥，再将默认尺寸设为 4K 原图。', 'warn');
            hintBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
          }
        });
        sync4kGuard();
      }
    }
  }

  window.WPPhotoAdmin = {
    cfg: cfg,
    restFetch: restFetch,
    escapeText: escapeText,
    resolveAssetUrl: resolveAssetUrl,
    formatLicense: formatLicense,
    formatBytes: formatBytes,
    setButtonBusy: setButtonBusy,
    notify: notify,
    iconMath: {
      normalizeHex: normalizeHex,
      shiftHex: shiftHex,
      computeContrast: computeContrast,
      buildCompositeSvg: buildCompositeSvg,
      buildImageCanvasDataUrl: buildImageCanvasDataUrl,
    },
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initSharedControls);
  } else {
    initSharedControls();
  }
})();
