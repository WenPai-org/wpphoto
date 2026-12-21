/**
 * WPPhoto (文派图库) Tier A admin interactive controller.
 *
 * Connects:
 * 1. Tab 1 (`图库`): live `GET /wpphoto/v1/{daily,search}` & `POST /wpphoto/v1/import`.
 * 2. Tab 2 (`图标`): live commercial vector icon search (`api.motucloud.com/api/v1/search`),
 *    local image/SVG upload preview, on-demand Cravatar check, shape/bg switches &
 *    `POST /wpphoto/v1/site-icon`.
 * 3. Tab 3 (`设置`): AJAX MotuPhotos connection test button (handled via kit settings JS).
 */
(function () {
  'use strict';

  var cfg = window.wpphotoAdminConfig || {};

  function restFetch(path, options) {
    var base = (cfg.restBase || '').replace(/\/$/, '');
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
      return res.json().then(function (data) {
        if (!res.ok) {
          throw new Error((data && data.message) || '请求失败（HTTP ' + res.status + '）');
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
      return 'CC BY 4.0 · 可商用';
    }
    if (typeof lic === 'string') {
      return lic;
    }
    var shortName = lic.shortLabel || lic.spdxId || lic.label || 'CC BY 4.0';
    return shortName.indexOf('可商用') === -1 ? shortName + ' · 可商用' : shortName;
  }

  function notify(msg) {
    if (typeof window.wenpaiToast === 'function') {
      window.wenpaiToast(msg);
    }
  }

  /* =====================================================================
   * Tab 1: 图库（发现精选 live 检索 + 今日一图 + 一键导入媒体库）
   * ===================================================================== */
  function initGallery() {
    var root = document.querySelector('[data-wpphoto-gallery-root]');
    var grid = document.getElementById('wpphoto-gallery-grid');
    if (!root || !grid || cfg.offlineMode) {
      return;
    }

    var qInput = document.getElementById('wpphoto-gallery-q');
    var searchBtn = document.getElementById('wpphoto-gallery-search-btn');
    var statusEl = document.getElementById('wpphoto-gallery-status');
    var dailyEl = document.getElementById('wpphoto-daily-banner');
    var errorEl = document.getElementById('wpphoto-gallery-error');

    function selectedUse() {
      var checked = root.querySelector('input[name="wpphoto_gallery_use"]:checked');
      var val = checked ? checked.value : 'all';
      return val === 'all' ? '' : val;
    }

    function importPhoto(slug, btn) {
      if (!slug || !btn) {
        return;
      }
      var originalLabel = btn.textContent;
      btn.disabled = true;
      btn.textContent = '正在导入…';

      restFetch('/import', {
        method: 'POST',
        body: JSON.stringify({
          slug: slug,
          variant: cfg.defaultVariant || 'preview_1920',
        }),
      })
        .then(function (data) {
          var reused = Boolean(data && data.reused);
          btn.textContent = reused ? '已复用附件' : '已入库';
          btn.className = 'btn btn-ghost btn-sm';
          btn.disabled = false;
          notify(reused ? '该素材已在媒体库中，已直接复用现有附件。' : '素材已零外链导入本站媒体库。');
        })
        .catch(function (err) {
          btn.textContent = originalLabel;
          btn.disabled = false;
          notify(err && err.message ? err.message : '导入失败，请稍后重试。');
        });
    }

    function renderDaily(data) {
      var today = data && data.today ? data.today : null;
      var p = (today && today.asset) || (data && data.photo) || null;
      if (!dailyEl || !p || !p.slug) {
        return;
      }
      var thumb = resolveAssetUrl(p.previewUrl || p.thumbUrl || '');
      var slug = p.slug || '';
      var title = p.titleZh || p.title || p.titleEn || '今日一图';
      var desc =
        (p.aiMeta && p.aiMeta.descriptionZh) ||
        (today && today.curatorNote) ||
        p.description ||
        '高清可商用实拍，支持零外链一键转存至本站媒体库。';
      var license = formatLicense(p.license);
      var indexText = p.motuIndex ? '墨图指数 ' + p.motuIndex + ' · ' : '';
      var dim = p.width && p.height ? ' · ' + p.width + '×' + p.height : '';

      dailyEl.innerHTML =
        '<div class="wpphoto-picker-grid__daily-media">' +
        (thumb ? '<img src="' + escapeText(thumb) + '" alt="' + escapeText(title) + '">' : '') +
        '</div>' +
        '<div class="wpphoto-picker-grid__daily-body">' +
        '<div>' +
        '<div class="wenpai-row">' + (cfg.pillDailyHtml || '') +
        '<span class="wpphoto-picker-grid__meta">' + escapeText(indexText + license) + '</span></div>' +
        '<h2 class="wpphoto-picker-grid__daily-title">' + escapeText(title) + '</h2>' +
        '<p class="wpphoto-picker-grid__daily-desc">' + escapeText(desc) + '</p>' +
        '</div>' +
        '<div class="wpphoto-picker-grid__foot">' +
        '<span class="wpphoto-picker-grid__meta">motu-' + escapeText(slug) + '.webp' + escapeText(dim) + '</span>' +
        '<button type="button" class="btn btn-secondary btn-sm" data-wpphoto-import="' + escapeText(slug) + '">导入今日一图</button>' +
        '</div>' +
        '</div>';
      dailyEl.hidden = false;

      var dailyBtn = dailyEl.querySelector('[data-wpphoto-import]');
      if (dailyBtn) {
        dailyBtn.addEventListener('click', function () {
          importPhoto(slug, dailyBtn);
        });
      }
    }

    function renderGrid(items) {
      if (!Array.isArray(items) || items.length === 0) {
        grid.innerHTML =
          '<article class="wpphoto-picker-grid__card"><div class="wpphoto-picker-grid__body">' +
          '<span class="wpphoto-picker-grid__title">没有找到匹配的素材</span>' +
          '<span class="wpphoto-picker-grid__meta">可以更换更宽泛的关键词，或切换用途筛选为「全部」。</span>' +
          '</div></article>';
        return;
      }

      grid.innerHTML = items
        .map(function (item) {
          var slug = item.slug || '';
          var title = item.titleZh || item.title || item.titleEn || slug;
          var thumb = resolveAssetUrl(item.thumbUrl || item.previewUrl || '');
          var dim = item.width && item.height ? item.width + '×' + item.height : '1920px WebP';
          var idx = item.motuIndex ? ' · 墨图指数 ' + item.motuIndex : '';
          var lic = formatLicense(item.license);
          var thumbCls = item.transparentRgba ? 'wpphoto-picker-grid__thumb is-contain' : 'wpphoto-picker-grid__thumb';

          return (
            '<article class="wpphoto-picker-grid__card">' +
            '<div class="' + thumbCls + '">' +
            (thumb ? '<img src="' + escapeText(thumb) + '" alt="' + escapeText(title) + '" loading="lazy">' : '') +
            '</div>' +
            '<div class="wpphoto-picker-grid__body">' +
            '<div class="wpphoto-picker-grid__head">' +
            '<span class="wpphoto-picker-grid__title">' + escapeText(title) + '</span>' +
            (cfg.pillSizeHtml || '') +
            '</div>' +
            '<div class="wpphoto-picker-grid__meta">' + escapeText(dim + idx) + '</div>' +
            '<div class="wpphoto-picker-grid__meta">motu-' + escapeText(slug) + '.webp</div>' +
            '<div class="wpphoto-picker-grid__foot">' +
            '<span class="wpphoto-picker-grid__meta">' + escapeText(lic) + '</span>' +
            '<button type="button" class="btn btn-secondary btn-sm" data-wpphoto-import="' + escapeText(slug) + '">导入媒体库</button>' +
            '</div></div></article>'
          );
        })
        .join('');

      grid.querySelectorAll('[data-wpphoto-import]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          importPhoto(btn.getAttribute('data-wpphoto-import'), btn);
        });
      });
    }

    function runSearch() {
      var params = new URLSearchParams();
      params.set('limit', '12');
      var q = qInput ? qInput.value.trim() : '';
      if (q) {
        params.set('q', q);
      } else {
        params.set('category', 'photo');
        params.set('sort', 'quality');
      }
      var use = selectedUse();
      if (use) {
        params.set('use', use);
      }
      if (cfg.commercialSafe) {
        params.set('commercialSafe', '1');
      }
      if (errorEl) {
        errorEl.hidden = true;
      }
      if (statusEl) {
        statusEl.textContent = '正在检索墨图图库…';
      }

      restFetch('/search?' + params.toString(), { method: 'GET' })
        .then(function (data) {
          var items = (data && data.items) || [];
          renderGrid(items);
          if (statusEl) {
            statusEl.textContent = '已加载 ' + items.length + ' 项高清实拍 · 默认 1920px WebP 边缘直取并自动去重。';
          }
        })
        .catch(function () {
          if (errorEl) {
            errorEl.hidden = false;
          }
          if (statusEl) {
            statusEl.textContent = '暂时无法连接墨图图库服务。';
          }
          grid.innerHTML = '';
        });
    }

    if (searchBtn) {
      searchBtn.addEventListener('click', runSearch);
    }
    if (qInput) {
      qInput.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter') {
          ev.preventDefault();
          runSearch();
        }
      });
    }
    root.querySelectorAll('input[name="wpphoto_gallery_use"]').forEach(function (radio) {
      radio.addEventListener('change', runSearch);
    });

    restFetch('/daily', { method: 'GET' }).then(renderDaily).catch(function () {});
    runSearch();
  }

  /* =====================================================================
   * Tab 2: 图标工坊（商用矢量库 live 检索 + 上传图片 + Cravatar 检测 + 写入 site_icon）
   * ===================================================================== */
  function initFaviconStudio() {
    var studio = document.querySelector('[data-wpphoto-favicon-studio]');
    if (!studio) {
      return;
    }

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

    // Snapshot built-in starter set for offline / fallback filtering.
    var starterItems = [];
    if (iconGrid) {
      iconGrid.querySelectorAll('[data-wpphoto-icon-id]').forEach(function (btn) {
        var svg = btn.querySelector('svg');
        starterItems.push({
          id: btn.getAttribute('data-wpphoto-icon-id') || '',
          set: 'lucide',
          name: btn.getAttribute('data-wpphoto-icon-id') || '',
          lic: btn.getAttribute('data-wpphoto-icon-lic') || 'ISC',
          viewBox: (svg && svg.getAttribute('viewBox')) || '0 0 24 24',
          svgHtml: svg ? svg.outerHTML : '',
        });
      });
    }

    var zhFallbackMap = {
      '火箭': 'rocket',
      '指南针': 'compass',
      '图层': 'layers',
      '羽毛': 'feather',
      '相机': 'camera',
      '安全': 'shield',
      '盾': 'shield',
      '地球': 'globe',
      '星': 'sparkles',
      '闪光': 'sparkles',
    };

    var state = {
      mode: 'icon', // 'icon' | 'text' | 'image'
      shape: 'rounded',
      bgMode: 'solid',
      svgMarkup: hero ? hero.innerHTML : '',
      viewBox: '0 0 24 24',
      textChar: textInput ? textInput.value : '文',
      imageUrl: '',
    };

    function refreshPreview() {
      if (!hero || !mini) {
        return;
      }
      hero.classList.remove('is-circle', 'is-square', 'is-transparent');
      if (state.shape === 'circle') {
        hero.classList.add('is-circle');
      } else if (state.shape === 'square') {
        hero.classList.add('is-square');
      }
      if (state.bgMode === 'transparent') {
        hero.classList.add('is-transparent');
      }

      if (state.mode === 'text') {
        var ch = (state.textChar || '文').slice(0, 2);
        hero.textContent = ch;
        mini.textContent = ch.slice(0, 1);
      } else if (state.mode === 'image' && state.imageUrl) {
        hero.innerHTML = '<img src="' + escapeText(state.imageUrl) + '" alt="站点图标预览" width="72" height="72">';
        mini.innerHTML = '<img src="' + escapeText(state.imageUrl) + '" alt="" width="14" height="14">';
      } else {
        hero.innerHTML = state.svgMarkup;
        mini.innerHTML = state.svgMarkup;
      }
    }

    function updateLicenseMeta(text) {
      var metaList = document.getElementById('wpphoto-favicon-meta-list');
      if (!metaList) {
        return;
      }
      var firstDd = metaList.querySelector('dd');
      if (firstDd && firstDd.firstChild) {
        firstDd.firstChild.textContent = text + ' ';
      }
    }

    function sanitizeSvgPreview(rawSvg, viewBox) {
      if (!rawSvg || typeof rawSvg !== 'string') {
        return '';
      }
      // Strip script / foreignObject / iframe / event attributes defensively on client side (server DOMDocument enforces full gate).
      var cleaned = rawSvg
        .replace(/<(script|foreignObject|iframe|object|embed)\b[\s\S]*?<\/\1>/gi, '')
        .replace(/<(script|foreignObject|iframe|object|embed)\b[^>]*\/?>/gi, '')
        .replace(/\son[a-z]+\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+)/gi, '')
        .replace(/javascript\s*:/gi, '');
      if (cleaned.indexOf('<svg') === -1) {
        var vb = viewBox || '0 0 24 24';
        cleaned = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="' + escapeText(vb) + '" width="22" height="22">' + cleaned + '</svg>';
      }
      return cleaned;
    }

    function bindIconGridButtons() {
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
          var iconId = btn.getAttribute('data-wpphoto-icon-id') || 'rocket';
          var iconSet = btn.getAttribute('data-wpphoto-icon-set') || 'lucide';
          var iconLic = btn.getAttribute('data-wpphoto-icon-lic') || 'ISC';
          var svg = btn.querySelector('svg');
          if (svg) {
            state.mode = 'icon';
            state.viewBox = svg.getAttribute('viewBox') || '0 0 24 24';
            state.svgMarkup = svg.outerHTML
              .replace(/width="[^"]*"/, 'width="48"')
              .replace(/height="[^"]*"/, 'height="48"');
            updateLicenseMeta(iconSet + ':' + iconId + ' · ' + iconLic + ' 可商用');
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
        iconGrid.innerHTML = '<p class="description">未找到匹配的商用矢量图标，请更换关键词。</p>';
        return;
      }
      iconGrid.innerHTML = list
        .map(function (item, idx) {
          var cls = 'wpphoto-picker-grid__item' + (idx === 0 ? ' is-selected' : '');
          var safeSvg = sanitizeSvgPreview(item.svgHtml || item.body || '', item.viewBox || '0 0 24 24')
            .replace(/width="[^"]*"/, 'width="22"')
            .replace(/height="[^"]*"/, 'height="22"');
          return (
            '<button type="button" class="' + cls + '" data-wpphoto-icon-id="' + escapeText(item.name || item.id) +
            '" data-wpphoto-icon-set="' + escapeText(item.set || 'lucide') +
            '" data-wpphoto-icon-lic="' + escapeText(item.lic || 'MIT') +
            '" aria-selected="' + (idx === 0 ? 'true' : 'false') + '">' +
            safeSvg +
            '<span>' + escapeText(item.name || item.id) + '</span>' +
            '<span class="wpphoto-picker-grid__lic">' + escapeText(item.lic || 'MIT') + '</span>' +
            '</button>'
          );
        })
        .join('');
      bindIconGridButtons();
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
        var hay = (it.name + ' ' + it.lic).toLowerCase();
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
          iconSearchStatus.textContent = !remoteAllowed
            ? '离线或已关闭远程图标库：已筛选内置商用图标（匹配 ' + localCount + ' 枚）'
            : '已恢复内置商用精选图标';
        }
        return;
      }

      if (iconSearchStatus) {
        iconSearchStatus.textContent = '正在检索商用矢量图标库…';
      }
      if (iconSearchBtn) {
        iconSearchBtn.disabled = true;
      }

      var endpoint = (cfg.motuIconsApi || 'https://api.motucloud.com/api/v1/search') +
        '?q=' + encodeURIComponent(q) + '&palette=false&limit=16&include_svg=1';

      var controller = typeof window.AbortController === 'function' ? new AbortController() : null;
      var timer = controller ? window.setTimeout(function () { controller.abort(); }, 6000) : null;

      window.fetch(endpoint, {
        mode: 'cors',
        credentials: 'omit',
        signal: controller ? controller.signal : undefined,
      })
        .then(function (res) {
          if (!res.ok) {
            throw new Error('HTTP ' + res.status);
          }
          return res.json();
        })
        .then(function (data) {
          var icons = (data && Array.isArray(data.icons) ? data.icons : [])
            .filter(function (it) { return it && (it.svg || it.body); })
            .map(function (it) {
              var vb = it.viewBox || ('0 0 ' + (it.width || 24) + ' ' + (it.height || 24));
              return {
                id: it.id || it.name,
                set: it.set || 'motuicons',
                name: it.name || it.id,
                lic: (it.license && (it.license.spdx || it.license.title)) || 'MIT',
                viewBox: vb,
                svgHtml: it.svg || ('<svg xmlns="http://www.w3.org/2000/svg" viewBox="' + vb + '" width="22" height="22">' + it.body + '</svg>'),
              };
            });

          if (icons.length > 0) {
            renderIconGrid(icons);
            if (iconSearchStatus) {
              iconSearchStatus.textContent = '已加载 ' + icons.length + ' 枚可商用矢量图标（已自动过滤非商用协议）';
            }
          } else {
            var fallbackCount = filterStarterIcons(q);
            if (iconSearchStatus) {
              iconSearchStatus.textContent = '未命中远程图标，已回退内置图标（匹配 ' + fallbackCount + ' 枚）';
            }
          }
        })
        .catch(function () {
          var fallbackCount = filterStarterIcons(q);
          if (iconSearchStatus) {
            iconSearchStatus.textContent = '远程图标库暂不可达，已自动回退内置商用图标（匹配 ' + fallbackCount + ' 枚）';
          }
        })
        .finally(function () {
          if (timer) window.clearTimeout(timer);
          if (iconSearchBtn) iconSearchBtn.disabled = false;
        });
    }

    bindIconGridButtons();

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
          if (!dataUrl) {
            return;
          }
          state.mode = 'image';
          state.imageUrl = dataUrl;
          updateLicenseMeta('本地上传图片 · ' + f.name);
          refreshPreview();
        };
        reader.readAsDataURL(f);
      });
    }

    // Pre-fill from Media Library row action `?attachment_id=`.
    if (cfg.prefillAttachment) {
      state.mode = 'image';
      state.imageUrl = cfg.prefillAttachment;
      updateLicenseMeta('媒体库已选附件');
      refreshPreview();
    }

    if (cravatarBtn) {
      cravatarBtn.addEventListener('click', function () {
        var statusList = document.getElementById('wpphoto-cravatar-status-list');
        var dds = statusList ? statusList.querySelectorAll('dd') : [];
        var targetDd = dds.length > 1 ? dds[1] : null;
        if (cfg.offlineMode || cfg.apiCravatarProbe === false) {
          if (targetDd) {
            targetDd.textContent = '当前已开启离线模式或已关闭按需检测。';
          }
          return;
        }
        var rawUrl = cravatarDomain ? cravatarDomain.value.trim() : (cfg.siteUrl || '');
        var host = '';
        try {
          host = new URL(rawUrl).hostname;
        } catch (e) {
          host = rawUrl.replace(/^https?:\/\//i, '').split('/')[0];
        }
        if (!host) {
          if (targetDd) targetDd.textContent = '请输入有效的站点域名。';
          return;
        }
        cravatarBtn.disabled = true;
        cravatarBtn.textContent = '检测中…';
        var probeImg = new Image();
        var done = function (ok) {
          cravatarBtn.disabled = false;
          cravatarBtn.textContent = '检测同步状态';
          if (targetDd) {
            targetDd.textContent = ok
              ? '已响应：' + host + ' 镜像图标可正常读取'
              : '暂未命中镜像缓存或网络受限（本地站点图标不受影响）';
          }
        };
        probeImg.onload = function () { done(true); };
        probeImg.onerror = function () { done(false); };
        probeImg.src = 'https://cravatar.com/favicon/' + encodeURIComponent(host) + '?s=64&t=' + Date.now();
      });
    }

    if (textInput) {
      textInput.addEventListener('input', function () {
        state.mode = 'text';
        state.textChar = textInput.value || '文';
        updateLicenseMeta('本地系统字体生成 · 原创无外链');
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

    function buildCompositeSvg() {
      var bg = state.bgMode === 'transparent' ? 'none' : '#3858E9';
      var fg = state.bgMode === 'transparent' ? '#3858E9' : '#FFFFFF';
      var rx = state.shape === 'circle' ? '256' : state.shape === 'square' ? '0' : '96';
      var inner = '';

      if (state.mode === 'text') {
        inner =
          '<text x="256" y="316" text-anchor="middle" font-family="sans-serif" font-size="220" fill="' +
          fg +
          '">' +
          escapeText((state.textChar || '文').slice(0, 2)) +
          '</text>';
      } else {
        var tmp = document.createElement('div');
        tmp.innerHTML = state.svgMarkup;
        var svgEl = tmp.querySelector('svg');
        var vb = (svgEl && svgEl.getAttribute('viewBox')) || state.viewBox || '0 0 24 24';
        var vbParts = vb.split(/[\s,]+/).map(Number);
        var vbW = vbParts[2] > 0 ? vbParts[2] : 24;
        var vbH = vbParts[3] > 0 ? vbParts[3] : 24;
        var scale = Math.min(288 / vbW, 288 / vbH);
        var tx = Math.round((512 - vbW * scale) / 2);
        var ty = Math.round((512 - vbH * scale) / 2);
        var body = svgEl ? svgEl.innerHTML.replace(/currentColor/gi, fg) : '';
        var strokeAttr = svgEl && svgEl.getAttribute('stroke') ? ' stroke="' + fg + '"' : '';
        var fillAttr = svgEl && svgEl.getAttribute('fill') === 'none' ? ' fill="none"' : ' fill="' + fg + '"';
        inner =
          '<g transform="translate(' + tx + ',' + ty + ') scale(' + scale.toFixed(4) + ')"' +
          fillAttr + strokeAttr +
          ' stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' +
          body +
          '</g>';
      }

      return (
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" width="512" height="512">' +
        (bg !== 'none' ? '<rect width="512" height="512" rx="' + rx + '" fill="' + bg + '"/>' : '') +
        inner +
        '</svg>'
      );
    }

    function renderPngDataUrl(svgText) {
      return new Promise(function (resolve, reject) {
        var img = new Image();
        var blobUrl = '';
        img.crossOrigin = 'anonymous';
        img.onload = function () {
          var canvas = document.createElement('canvas');
          canvas.width = 512;
          canvas.height = 512;
          var ctx = canvas.getContext('2d');
          if (state.mode === 'image') {
            if (state.bgMode !== 'transparent') {
              ctx.fillStyle = '#3858E9';
              ctx.fillRect(0, 0, 512, 512);
            }
            var side = Math.min(img.naturalWidth || 512, img.naturalHeight || 512);
            var sx = Math.max(0, Math.round(((img.naturalWidth || side) - side) / 2));
            var sy = Math.max(0, Math.round(((img.naturalHeight || side) - side) / 2));
            ctx.drawImage(img, sx, sy, side, side, 0, 0, 512, 512);
          } else {
            ctx.drawImage(img, 0, 0, 512, 512);
          }
          if (blobUrl) {
            URL.revokeObjectURL(blobUrl);
          }
          resolve(canvas.toDataURL('image/png'));
        };
        img.onerror = function () {
          if (blobUrl) {
            URL.revokeObjectURL(blobUrl);
          }
          reject(new Error('无法生成 512px PNG'));
        };
        if (state.mode === 'image' && state.imageUrl) {
          img.src = state.imageUrl;
        } else {
          var blob = new Blob([svgText], { type: 'image/svg+xml;charset=utf-8' });
          blobUrl = URL.createObjectURL(blob);
          img.src = blobUrl;
        }
      });
    }

    if (applyBtn) {
      applyBtn.addEventListener('click', function () {
        var svgText = state.mode === 'image' ? '' : buildCompositeSvg();
        applyBtn.disabled = true;
        applyBtn.textContent = '正在写入本站…';
        renderPngDataUrl(svgText)
          .then(function (pngDataUrl) {
            return restFetch('/site-icon', {
              method: 'POST',
              body: JSON.stringify({
                png_data_url: pngDataUrl,
                svg_markup: svgText,
                theme_color: '#3858E9',
              }),
            });
          })
          .then(function () {
            applyBtn.disabled = false;
            applyBtn.textContent = '设为本站图标';
            if (feedback) {
              feedback.textContent = '已成功写入 WordPress site_icon 与矢量 favicon.svg。';
            }
            notify('站点图标已更新生效。');
          })
          .catch(function (err) {
            applyBtn.disabled = false;
            applyBtn.textContent = '设为本站图标';
            if (feedback) {
              feedback.textContent = err && err.message ? err.message : '写入失败，请重试。';
            }
          });
      });
    }

    if (downloadBtn) {
      downloadBtn.addEventListener('click', function () {
        if (state.mode === 'image') {
          renderPngDataUrl('').then(function (pngDataUrl) {
            var a = document.createElement('a');
            a.href = pngDataUrl;
            a.download = 'site-icon-512.png';
            a.click();
            if (feedback) feedback.textContent = '已下载 512px PNG 图标。';
          });
          return;
        }
        var svgText = buildCompositeSvg();
        var blob = new Blob([svgText], { type: 'image/svg+xml;charset=utf-8' });
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = 'site-icon.svg';
        a.click();
        URL.revokeObjectURL(url);
        if (feedback) {
          feedback.textContent = '已下载矢量 site-icon.svg。';
        }
      });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      initGallery();
      initFaviconStudio();
    });
  } else {
    initGallery();
    initFaviconStudio();
  }
})();
