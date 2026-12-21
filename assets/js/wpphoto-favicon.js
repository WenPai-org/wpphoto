/**
 * WPPhoto (文派图库) Tab 2 (`图标`) Site Icon Studio controller.
 */
(function () {
  'use strict';
  var core = window.WPPhotoAdmin;
  if (!core || !core.iconMath) { return; }
  var cfg = core.cfg;
  var iconMath = core.iconMath;

  function initFaviconStudio() {
    var studio = document.querySelector('[data-wpphoto-favicon-studio]');
    if (!studio) { return; }

    var hero = document.getElementById('wpphoto-favicon-hero');
    var mini = document.getElementById('wpphoto-favicon-mini');
    var feedback = document.getElementById('wpphoto-favicon-feedback');
    var applyBtn = document.getElementById('wpphoto-favicon-apply-btn');
    var downloadBtn = document.getElementById('wpphoto-favicon-download-btn');
    var textInput = document.getElementById('wpphoto-icon-text');
    var iconGrid = document.getElementById('wpphoto-icon-grid');
    var iconQuery = document.getElementById('wpphoto-icon-q');
    var iconSearchBtn = document.getElementById('wpphoto-icon-search-btn');
    var iconSearchStatus = document.getElementById('wpphoto-icon-search-status');
    var uploadInput = document.getElementById('wpphoto-icon-upload');
    var cravatarBtn = document.getElementById('wpphoto-cravatar-check-btn');
    var cravatarDomain = document.getElementById('wpphoto-cravatar-domain');
    var colorPicker = document.getElementById('wpphoto-favicon-color-picker');
    var colorHex = document.getElementById('wpphoto-favicon-color-hex');
    var padSlider = document.getElementById('wpphoto-favicon-padding');
    var padValEl = document.getElementById('wpphoto-favicon-padding-val');
    var strokeBox = document.getElementById('wpphoto-favicon-stroke');
    var contrastRatioEl = document.getElementById('wpphoto-favicon-contrast-ratio');
    var contrastPillEl = document.getElementById('wpphoto-favicon-contrast-pill');
    var foldDescEl = studio.querySelector('.wenpai-fold__desc');

    var starterItems = [];
    if (iconGrid) {
      iconGrid.querySelectorAll('[data-wpphoto-icon-id]').forEach(function (btn) {
        var svg = btn.querySelector('svg');
        starterItems.push({
          id: btn.getAttribute('data-wpphoto-icon-id') || '',
          label: btn.getAttribute('data-wpphoto-icon-label') || btn.getAttribute('data-wpphoto-icon-id') || '',
          set: '内置矢量图标',
          lic: btn.getAttribute('data-wpphoto-icon-lic') || 'ISC',
          viewBox: (svg && svg.getAttribute('viewBox')) || '0 0 24 24',
          svgHtml: svg ? svg.outerHTML : '',
        });
      });
    }

    var zhFallbackMap = {
      '火箭': 'rocket', '指南针': 'compass', '图层': 'layers', '羽毛': 'feather',
      '相机': 'camera', '安全': 'shield', '护盾': 'shield', '盾': 'shield',
      '地球': 'globe', '星': 'sparkles', '星芒': 'sparkles',
    };

    var state = {
      mode: 'icon',
      shape: 'rounded',
      bgMode: 'solid',
      bgColor: '#3858E9',
      padPct: 18,
      strokeOn: false,
      svgMarkup: starterItems[0] ? starterItems[0].svgHtml : '',
      viewBox: '0 0 24 24',
      textChar: textInput ? textInput.value : '文',
      imageUrl: '',
      loadedImg: null,
    };

    function updateContrastAndSummary() {
      var info = iconMath.computeContrast(state.bgColor, state.bgMode);
      if (contrastRatioEl) {
        contrastRatioEl.textContent = info.ratio.toFixed(1) + ':1';
      }
      if (contrastPillEl) {
        contrastPillEl.textContent = info.pill;
        contrastPillEl.className = 'pill ' + info.state;
      }
      if (foldDescEl) {
        foldDescEl.textContent = '主色 ' + state.bgColor + ' · 留白 ' + state.padPct + '% · ' + (state.strokeOn ? '细描边' : '无描边');
      }
    }

    function refreshPreview() {
      updateContrastAndSummary();
      if (!hero || !mini) {
        return;
      }
      if (state.mode === 'image' && state.loadedImg) {
        var url = iconMath.buildImageCanvasDataUrl(state);
        hero.innerHTML = '<img src="' + core.escapeText(url) + '" alt="站点图标预览" width="96" height="96">';
        mini.innerHTML = '<img src="' + core.escapeText(url) + '" alt="" width="16" height="16">';
        return;
      }
      hero.innerHTML = iconMath.buildCompositeSvg(state, 96);
      mini.innerHTML = iconMath.buildCompositeSvg(state, 16);
    }

    function updateSourceMeta(text) {
      var metaList = document.getElementById('wpphoto-favicon-meta-list');
      var firstVal = metaList ? metaList.querySelector('.wenpai-status-list__val, dd') : null;
      if (firstVal && firstVal.firstChild) {
        firstVal.firstChild.textContent = text + ' ';
      }
    }

    function sanitizeSvgPreview(rawSvg, viewBox) {
      if (!rawSvg || typeof rawSvg !== 'string') {
        return '';
      }
      var cleaned = rawSvg
        .replace(/<(script|foreignObject|iframe|object|embed)\b[\s\S]*?<\/\1>/gi, '')
        .replace(/<(script|foreignObject|iframe|object|embed)\b[^>]*\/?>/gi, '')
        .replace(/\son[a-z]+\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+)/gi, '')
        .replace(/javascript\s*:/gi, '');
      if (cleaned.indexOf('<svg') === -1) {
        cleaned = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="' + core.escapeText(viewBox || '0 0 24 24') + '" width="22" height="22">' + cleaned + '</svg>';
      }
      return cleaned;
    }

    function bindIconButtons() {
      if (!iconGrid) {
        return;
      }
      iconGrid.querySelectorAll('[data-wpphoto-icon-id]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          iconGrid.querySelectorAll('[data-wpphoto-icon-id]').forEach(function (b) {
            b.classList.remove('is-selected');
            b.setAttribute('aria-selected', 'false');
          });
          btn.classList.add('is-selected');
          btn.setAttribute('aria-selected', 'true');
          var label = btn.getAttribute('data-wpphoto-icon-label') || btn.getAttribute('data-wpphoto-icon-id') || '图标';
          var iconSet = btn.getAttribute('data-wpphoto-icon-set') || '内置矢量图标';
          var iconLic = btn.getAttribute('data-wpphoto-icon-lic') || 'ISC';
          var svg = btn.querySelector('svg');
          if (svg) {
            state.mode = 'icon';
            state.viewBox = svg.getAttribute('viewBox') || '0 0 24 24';
            state.svgMarkup = svg.outerHTML;
            updateSourceMeta(iconSet + ' ' + label + ' · ' + iconLic);
            refreshPreview();
          }
        });
      });
    }

    function renderIconGrid(list) {
      if (!iconGrid) {
        return;
      }
      if (!Array.isArray(list) || list.length === 0) {
        iconGrid.innerHTML = '<p class="description">未找到匹配的矢量图标，请尝试其他关键词。</p>';
        return;
      }
      iconGrid.innerHTML = list.map(function (item, idx) {
        var cls = 'wpphoto-picker-grid__item' + (idx === 0 ? ' is-selected' : '');
        var disp = item.label || item.name || item.id;
        var safeSvg = sanitizeSvgPreview(item.svgHtml || item.body || '', item.viewBox || '0 0 24 24')
          .replace(/width="[^"]*"/, 'width="22"')
          .replace(/height="[^"]*"/, 'height="22"');
        return '<button type="button" class="' + cls + '" data-wpphoto-icon-id="' + core.escapeText(item.id) +
          '" data-wpphoto-icon-label="' + core.escapeText(disp) +
          '" data-wpphoto-icon-set="' + core.escapeText(item.set || '商用图标库') +
          '" data-wpphoto-icon-lic="' + core.escapeText(item.lic || 'MIT') +
          '" aria-selected="' + (idx === 0 ? 'true' : 'false') + '">' +
          safeSvg + '<span>' + core.escapeText(disp) + '</span>' +
          '<span class="wpphoto-picker-grid__lic">' + core.escapeText(item.lic || 'MIT') + '</span></button>';
      }).join('');
      bindIconButtons();
    }

    function filterStarterIcons(rawQuery) {
      var q = String(rawQuery || '').trim().toLowerCase();
      if (!q) {
        renderIconGrid(starterItems);
        return starterItems.length;
      }
      var terms = [q];
      Object.keys(zhFallbackMap).forEach(function (zh) {
        if (q.indexOf(zh) !== -1) {
          terms.push(zhFallbackMap[zh]);
        }
      });
      var matched = starterItems.filter(function (it) {
        var hay = (it.id + ' ' + it.label + ' ' + it.lic).toLowerCase();
        return terms.some(function (t) { return hay.indexOf(t) !== -1; });
      });
      renderIconGrid(matched.length > 0 ? matched : starterItems);
      return matched.length;
    }

    function runIconSearch() {
      var q = iconQuery ? iconQuery.value.trim() : '';
      var remoteAllowed = !cfg.offlineMode && cfg.apiMotuicons !== false;
      if (!remoteAllowed || !q) {
        var localCount = filterStarterIcons(q);
        if (iconSearchStatus) {
          iconSearchStatus.textContent = !remoteAllowed ? '离线状态下已匹配内置图标 ' + localCount + ' 枚' : '当前显示内置精选图标';
        }
        return;
      }

      if (iconSearchStatus) {
        iconSearchStatus.textContent = '正在搜索商用矢量图标';
      }
      core.setButtonBusy(iconSearchBtn, true, '正在搜索');

      var endpoint = (cfg.motuIconsApi || 'https://api.motucloud.com/api/v1/search') + '?q=' + encodeURIComponent(q) + '&palette=false&limit=16&include_svg=1';
      var controller = typeof window.AbortController === 'function' ? new AbortController() : null;
      var timer = controller ? window.setTimeout(function () { controller.abort(); }, 6000) : null;

      window.fetch(endpoint, { mode: 'cors', credentials: 'omit', signal: controller ? controller.signal : undefined })
        .then(function (res) {
          if (!res.ok) {
            throw new Error('search-failed');
          }
          return res.json();
        })
        .then(function (data) {
          var icons = (data && Array.isArray(data.icons) ? data.icons : [])
            .filter(function (it) { return it && (it.svg || it.body); })
            .map(function (it) {
              var vb = it.viewBox || '0 0 ' + (it.width || 24) + ' ' + (it.height || 24);
              return {
                id: it.id || it.name,
                label: it.name || it.id,
                set: it.set || '商用图标库',
                lic: (it.license && (it.license.spdx || it.license.title)) || 'MIT',
                viewBox: vb,
                svgHtml: it.svg || '<svg xmlns="http://www.w3.org/2000/svg" viewBox="' + vb + '" width="22" height="22">' + it.body + '</svg>',
              };
            });
          if (icons.length > 0) {
            renderIconGrid(icons);
            if (iconSearchStatus) {
              iconSearchStatus.textContent = '已找到 ' + icons.length + ' 枚可商用矢量图标';
            }
          } else {
            var fbCount = filterStarterIcons(q);
            if (iconSearchStatus) {
              iconSearchStatus.textContent = '未找到在线匹配项，已显示内置图标（' + fbCount + ' 枚）';
            }
          }
        })
        .catch(function () {
          var fbCount = filterStarterIcons(q);
          if (iconSearchStatus) {
            iconSearchStatus.textContent = '暂时无法连接在线图标库，已回退内置图标（' + fbCount + ' 枚）';
          }
        })
        .finally(function () {
          if (timer) {
            window.clearTimeout(timer);
          }
          core.setButtonBusy(iconSearchBtn, false, '', '搜索图标');
        });
    }

    function loadUploadedImage(srcUrl, labelText) {
      var img = new Image();
      img.crossOrigin = 'anonymous';
      img.onload = function () {
        state.mode = 'image';
        state.imageUrl = srcUrl;
        state.loadedImg = img;
        updateSourceMeta(labelText);
        refreshPreview();
      };
      img.src = srcUrl;
    }

    bindIconButtons();
    if (iconSearchBtn) {
      iconSearchBtn.addEventListener('click', runIconSearch);
    }
    if (iconQuery) {
      iconQuery.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter') {
          ev.preventDefault();
          runIconSearch();
        }
      });
    }
    if (uploadInput) {
      uploadInput.addEventListener('change', function () {
        var f = uploadInput.files && uploadInput.files[0];
        if (!f) {
          return;
        }
        var reader = new FileReader();
        reader.onload = function (ev) {
          var dataUrl = ev.target && typeof ev.target.result === 'string' ? ev.target.result : '';
          if (dataUrl) {
            loadUploadedImage(dataUrl, '本地上传图形 · ' + f.name);
          }
        };
        reader.readAsDataURL(f);
      });
    }
    if (cfg.prefillAttachment) {
      loadUploadedImage(cfg.prefillAttachment, '媒体库已选图片');
    }
    if (textInput) {
      textInput.addEventListener('input', function () {
        state.mode = 'text';
        state.textChar = textInput.value || '文';
        updateSourceMeta('系统无衬线字体原创生成');
        refreshPreview();
      });
    }

    studio.querySelectorAll('input[name="wpphoto_shape"]').forEach(function (r) {
      r.addEventListener('change', function () {
        state.shape = r.value;
        refreshPreview();
      });
    });
    studio.querySelectorAll('input[name="wpphoto_bg_mode"]').forEach(function (r) {
      r.addEventListener('change', function () {
        state.bgMode = r.value;
        refreshPreview();
      });
    });

    if (colorPicker) {
      colorPicker.addEventListener('input', function () {
        var hex = iconMath.normalizeHex(colorPicker.value);
        if (hex) {
          state.bgColor = hex;
          if (colorHex) {
            colorHex.value = hex;
          }
          refreshPreview();
        }
      });
    }
    if (colorHex) {
      colorHex.addEventListener('input', function () {
        var hex = iconMath.normalizeHex(colorHex.value);
        if (hex) {
          state.bgColor = hex;
          if (colorPicker) {
            colorPicker.value = hex.toLowerCase();
          }
          refreshPreview();
        }
      });
    }
    if (padSlider) {
      padSlider.addEventListener('input', function () {
        state.padPct = Math.max(10, Math.min(30, Number(padSlider.value) || 18));
        if (padValEl) {
          padValEl.textContent = state.padPct + '%';
        }
        refreshPreview();
      });
    }
    if (strokeBox) {
      strokeBox.addEventListener('change', function () {
        state.strokeOn = Boolean(strokeBox.checked);
        refreshPreview();
      });
    }

    if (cravatarBtn) {
      cravatarBtn.addEventListener('click', function () {
        var statusList = document.getElementById('wpphoto-cravatar-status-list');
        var vals = statusList ? statusList.querySelectorAll('.wenpai-status-list__val, dd') : [];
        var targetEl = vals.length > 1 ? vals[1] : null;
        if (cfg.offlineMode || cfg.apiCravatarProbe === false) {
          if (targetEl) {
            targetEl.textContent = '当前处于离线模式或已停用在线检测。';
          }
          return;
        }
        var rawUrl = cravatarDomain ? cravatarDomain.value.trim() : cfg.siteUrl || '';
        var host = '';
        try {
          host = new URL(rawUrl).hostname;
        } catch (e) {
          host = rawUrl.replace(/^https?:\/\//i, '').split('/')[0];
        }
        if (!host) {
          if (targetEl) {
            targetEl.textContent = '请填写有效的网站域名后再试。';
          }
          return;
        }
        core.setButtonBusy(cravatarBtn, true, '正在检测');
        var probe = new Image();
        var finish = function (ok) {
          core.setButtonBusy(cravatarBtn, false, '', '检测同步状态');
          if (targetEl) {
            targetEl.textContent = ok
              ? '已同步：' + host + ' 图标镜像可正常访问'
              : '暂未命中初认镜像缓存，本站本地站点图标不受影响';
          }
        };
        probe.onload = function () { finish(true); };
        probe.onerror = function () { finish(false); };
        probe.src = 'https://cravatar.com/favicon/' + encodeURIComponent(host) + '?s=64&t=' + Date.now();
      });
    }

    function renderPngDataUrl(svgText) {
      if (state.mode === 'image' && state.loadedImg) {
        return Promise.resolve(iconMath.buildImageCanvasDataUrl(state));
      }
      return new Promise(function (resolve, reject) {
        var blob = new Blob([svgText], { type: 'image/svg+xml;charset=utf-8' });
        var blobUrl = URL.createObjectURL(blob);
        var img = new Image();
        img.onload = function () {
          var canvas = document.createElement('canvas');
          canvas.width = 512;
          canvas.height = 512;
          var ctx = canvas.getContext('2d');
          ctx.drawImage(img, 0, 0, 512, 512);
          URL.revokeObjectURL(blobUrl);
          resolve(canvas.toDataURL('image/png'));
        };
        img.onerror = function () {
          URL.revokeObjectURL(blobUrl);
          reject(new Error('暂时无法生成 512px PNG 图标，请重试。'));
        };
        img.src = blobUrl;
      });
    }

    if (applyBtn) {
      applyBtn.addEventListener('click', function () {
        var svgText = state.mode === 'image' ? '' : iconMath.buildCompositeSvg(state, 512);
        core.setButtonBusy(applyBtn, true, '正在保存');
        renderPngDataUrl(svgText)
          .then(function (pngDataUrl) {
            return core.restFetch('/site-icon', {
              method: 'POST',
              body: JSON.stringify({ png_data_url: pngDataUrl, svg_markup: svgText, theme_color: state.bgColor }),
            });
          })
          .then(function () {
            core.setButtonBusy(applyBtn, false, '', '设为站点图标');
            if (feedback) {
              feedback.textContent = '站点图标已保存并应用到当前网站。';
            }
            core.notify('站点图标已更新生效。');
          })
          .catch(function (err) {
            core.setButtonBusy(applyBtn, false, '', '设为站点图标');
            if (feedback) {
              feedback.textContent = (err && err.message) || '暂时无法保存站点图标，请稍后重试。';
            }
          });
      });
    }

    if (downloadBtn) {
      downloadBtn.addEventListener('click', function () {
        var svgText = state.mode === 'image' ? '' : iconMath.buildCompositeSvg(state, 512);
        renderPngDataUrl(svgText).then(function (pngDataUrl) {
          var aPng = document.createElement('a');
          aPng.href = pngDataUrl;
          aPng.download = 'site-icon-512.png';
          aPng.click();

          if (svgText) {
            var blob = new Blob([svgText], { type: 'image/svg+xml;charset=utf-8' });
            var url = URL.createObjectURL(blob);
            var aSvg = document.createElement('a');
            aSvg.href = url;
            aSvg.download = 'site-icon.svg';
            aSvg.click();
            window.setTimeout(function () { URL.revokeObjectURL(url); }, 500);
          }
          if (feedback) {
            feedback.textContent = svgText ? '已下载 512px PNG 与矢量 SVG 图标文件。' : '已下载 512px PNG 图标文件。';
          }
        });
      });
    }

    refreshPreview();
  }

  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', initFaviconStudio); } else { initFaviconStudio(); }
})();
