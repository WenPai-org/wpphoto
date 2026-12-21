/**
 * Live HTML5 Canvas watermark preview & Media Library Logo picker on WPPhoto Settings -> Preupload.
 *
 * Strictly zero external requests; draws a neutral studio landscape sample and updates
 * immediately as the admin switches text/logo mode, watermark text, logo URL, layout, or opacity.
 */
(function () {
  'use strict';

  var cfg = window.wpphotoAdminConfig || {};
  var OPT = 'wpphoto_settings';

  function byName(key) {
    return document.querySelectorAll('[name="' + OPT + '[' + key + ']"]');
  }

  function getCheckedVal(key, fallback) {
    var nodes = byName(key);
    for (var i = 0; i < nodes.length; i += 1) {
      if (nodes[i].checked) {
        return nodes[i].value;
      }
    }
    return fallback;
  }

  function getTextVal(key) {
    var nodes = byName(key);
    return nodes.length ? String(nodes[0].value || '').trim() : '';
  }

  function isToggleOn(key) {
    var nodes = byName(key);
    for (var i = 0; i < nodes.length; i += 1) {
      if (nodes[i].type === 'checkbox') {
        return Boolean(nodes[i].checked);
      }
    }
    return false;
  }

  function findFieldRow(key) {
    var nodes = byName(key);
    return nodes.length ? nodes[0].closest('.wenpai-field') : null;
  }

  function drawSampleBackdrop(ctx, w, h) {
    var sky = ctx.createLinearGradient(0, 0, 0, h);
    sky.addColorStop(0, '#2c4668');
    sky.addColorStop(0.55, '#6d8aa8');
    sky.addColorStop(1, '#d2c2ad');
    ctx.fillStyle = sky;
    ctx.fillRect(0, 0, w, h);

    ctx.fillStyle = 'rgba(255, 244, 224, 0.35)';
    ctx.beginPath();
    ctx.arc(w * 0.76, h * 0.28, 34, 0, Math.PI * 2);
    ctx.fill();

    ctx.fillStyle = '#364d63';
    ctx.beginPath();
    ctx.moveTo(0, h * 0.72);
    ctx.lineTo(w * 0.24, h * 0.46);
    ctx.lineTo(w * 0.52, h * 0.66);
    ctx.lineTo(w * 0.78, h * 0.42);
    ctx.lineTo(w, h * 0.62);
    ctx.lineTo(w, h);
    ctx.lineTo(0, h);
    ctx.closePath();
    ctx.fill();

    ctx.fillStyle = '#1f2f3f';
    ctx.beginPath();
    ctx.moveTo(0, h * 0.84);
    ctx.lineTo(w * 0.34, h * 0.66);
    ctx.lineTo(w * 0.68, h * 0.8);
    ctx.lineTo(w, h * 0.7);
    ctx.lineTo(w, h);
    ctx.lineTo(0, h);
    ctx.closePath();
    ctx.fill();
  }

  function drawText(ctx, w, h, text, mode, opacity) {
    var size = Math.max(14, Math.round(h * 0.068));
    ctx.save();
    ctx.font = '500 ' + size + 'px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
    ctx.fillStyle = 'rgba(255, 255, 255, ' + opacity.toFixed(2) + ')';
    ctx.strokeStyle = 'rgba(0, 0, 0, ' + Math.min(0.45, opacity * 0.55).toFixed(2) + ')';
    ctx.lineWidth = 1.25;

    if (mode === 'center') {
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.strokeText(text, w / 2, h / 2);
      ctx.fillText(text, w / 2, h / 2);
    } else if (mode === 'tile') {
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      var tileOp = Math.max(0.12, opacity * 0.72);
      ctx.fillStyle = 'rgba(255, 255, 255, ' + tileOp.toFixed(2) + ')';
      ctx.strokeStyle = 'rgba(0, 0, 0, ' + (tileOp * 0.5).toFixed(2) + ')';
      var stepX = Math.max(120, Math.round(ctx.measureText(text).width + size * 2.4));
      var stepY = Math.max(76, Math.round(size * 3.8));
      ctx.translate(w / 2, h / 2);
      ctx.rotate(-Math.PI / 6);
      var span = Math.ceil(Math.sqrt(w * w + h * h));
      for (var y = -span; y <= span; y += stepY) {
        for (var x = -span; x <= span; x += stepX) {
          ctx.strokeText(text, x, y);
          ctx.fillText(text, x, y);
        }
      }
    } else {
      var pad = 16;
      ctx.textAlign = 'right';
      ctx.textBaseline = 'bottom';
      ctx.strokeText(text, w - pad, h - pad);
      ctx.fillText(text, w - pad, h - pad);
    }
    ctx.restore();
  }

  function drawLogo(ctx, w, h, img, mode, opacity) {
    var nw = img.naturalWidth || img.width || 1;
    var nh = img.naturalHeight || img.height || 1;
    var maxSide = Math.round(h * (mode === 'center' ? 0.3 : 0.22));
    var ratio = Math.min(maxSide / nw, maxSide / nh);
    var dw = Math.max(18, Math.round(nw * ratio));
    var dh = Math.max(18, Math.round(nh * ratio));

    ctx.save();
    ctx.globalAlpha = opacity;
    if (mode === 'center') {
      ctx.drawImage(img, (w - dw) / 2, (h - dh) / 2, dw, dh);
    } else if (mode === 'tile') {
      ctx.globalAlpha = Math.max(0.12, opacity * 0.72);
      var stepX = Math.max(96, Math.round(dw * 2.2));
      var stepY = Math.max(76, Math.round(dh * 2.2));
      ctx.translate(w / 2, h / 2);
      ctx.rotate(-Math.PI / 6);
      var span = Math.ceil(Math.sqrt(w * w + h * h));
      for (var y = -span; y <= span; y += stepY) {
        for (var x = -span; x <= span; x += stepX) {
          ctx.drawImage(img, x - dw / 2, y - dh / 2, dw, dh);
        }
      }
    } else {
      ctx.drawImage(img, w - dw - 16, h - dh - 16, dw, dh);
    }
    ctx.restore();
  }

  document.addEventListener('DOMContentLoaded', function () {
    var wrap = document.getElementById('wpphoto-watermark-preview-wrap');
    var canvas = document.getElementById('wpphoto-watermark-preview-canvas');
    var metaEl = document.getElementById('wpphoto-watermark-preview-meta');
    if (!wrap || !canvas || !canvas.getContext) {
      return;
    }

    var ctx = canvas.getContext('2d');
    var logoCache = { url: '', img: null, failed: false };
    var modeLabels = { corner: '右下角标', tile: '斜向平铺', center: '居中半透' };

    function syncVisibility() {
      var enabled = isToggleOn('preupload_watermark');
      var type = getCheckedVal('watermark_type', 'text');
      wrap.hidden = !enabled;
      var textRow = findFieldRow('watermark_text');
      var logoRow = findFieldRow('watermark_logo_url');
      if (textRow) {
        textRow.hidden = !enabled || type !== 'text';
      }
      if (logoRow) {
        logoRow.hidden = !enabled || type !== 'logo';
      }
      return enabled;
    }

    function renderPreview() {
      if (!syncVisibility()) {
        return;
      }
      var type = getCheckedVal('watermark_type', 'text');
      var mode = getCheckedVal('watermark_mode', 'corner');
      var opPct = Math.min(85, Math.max(10, parseInt(getTextVal('watermark_opacity'), 10) || 38));
      var opacity = opPct / 100;
      var text = getTextVal('watermark_text') || cfg.siteName || '文派图库';
      var logoUrl = getTextVal('watermark_logo_url') || cfg.siteIconUrl || '';

      drawSampleBackdrop(ctx, canvas.width, canvas.height);

      if (type === 'logo' && logoUrl) {
        if (logoCache.url === logoUrl && logoCache.img) {
          drawLogo(ctx, canvas.width, canvas.height, logoCache.img, mode, opacity);
          if (metaEl) {
            metaEl.textContent = '图片 Logo · ' + (modeLabels[mode] || mode) + ' · 不透明度 ' + opPct + '%';
          }
          return;
        }
        var img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = function () {
          logoCache = { url: logoUrl, img: img, failed: false };
          renderPreview();
        };
        img.onerror = function () {
          logoCache = { url: logoUrl, img: null, failed: true };
          drawSampleBackdrop(ctx, canvas.width, canvas.height);
          drawText(ctx, canvas.width, canvas.height, text, mode, opacity);
          if (metaEl) {
            metaEl.textContent = 'Logo 地址暂不可读取，已回退文字预览（建议使用本站媒体库图片）';
          }
        };
        img.src = logoUrl;
        return;
      }

      drawText(ctx, canvas.width, canvas.height, text, mode, opacity);
      if (metaEl) {
        metaEl.textContent = (type === 'logo' ? '未选 Logo，暂按文字回退' : '文字水印') + ' · ' + (modeLabels[mode] || mode) + ' · 不透明度 ' + opPct + '%';
      }
    }

    var watched = ['preupload_watermark', 'watermark_type', 'watermark_text', 'watermark_logo_url', 'watermark_mode', 'watermark_opacity'];
    watched.forEach(function (key) {
      var nodes = byName(key);
      for (var i = 0; i < nodes.length; i += 1) {
        nodes[i].addEventListener('input', renderPreview);
        nodes[i].addEventListener('change', function () {
          renderPreview();
          window.setTimeout(renderPreview, 0);
        });
      }
    });

    function setLogoUrl(url) {
      var logoInputs = byName('watermark_logo_url');
      if (logoInputs.length) {
        logoInputs[0].value = url;
        logoInputs[0].dispatchEvent(new Event('input', { bubbles: true }));
        logoInputs[0].dispatchEvent(new Event('change', { bubbles: true }));
      }
      var typeRadios = byName('watermark_type');
      for (var i = 0; i < typeRadios.length; i += 1) {
        if (typeRadios[i].value === 'logo') {
          typeRadios[i].checked = true;
          typeRadios[i].dispatchEvent(new Event('change', { bubbles: true }));
        }
      }
      logoCache = { url: '', img: null, failed: false };
      renderPreview();
    }

    var pickBtn = document.getElementById('wpphoto-wm-pick-logo');
    if (pickBtn) {
      pickBtn.addEventListener('click', function () {
        if (!window.wp || !window.wp.media) {
          if (metaEl) {
            metaEl.textContent = '媒体选择器尚未就绪，可直接在上方粘贴本站 Logo 图片地址。';
          }
          return;
        }
        var frame = window.wp.media({
          title: '选择水印 Logo 图片',
          button: { text: '设为水印 Logo' },
          library: { type: 'image' },
          multiple: false,
        });
        frame.on('select', function () {
          var sel = frame.state().get('selection').first();
          var data = sel && typeof sel.toJSON === 'function' ? sel.toJSON() : null;
          if (data && data.url) {
            setLogoUrl(data.url);
          }
        });
        frame.open();
      });
    }

    var siteIconBtn = document.getElementById('wpphoto-wm-use-site-icon');
    if (siteIconBtn) {
      siteIconBtn.addEventListener('click', function () {
        var iconUrl = siteIconBtn.getAttribute('data-site-icon') || '';
        if (iconUrl) {
          setLogoUrl(iconUrl);
        }
      });
    }

    renderPreview();
  });
})();
