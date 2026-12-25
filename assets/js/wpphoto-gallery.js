/**
 * WPPhoto (文派图库) Tab 1 (`图库`) interactive controller.
 *
 * Features:
 * - Clean minimal photo cards (`图 + 标题 + 尺寸/许可 + 导入按钮`, zero filename clutter)
 * - "加载更多图片" pagination (`page` cursor append)
 * - Native `<dialog>` lightbox preview for Discover, Daily Pick, and Imported views
 */
(function () {
  'use strict';

  var core = window.WPPhotoAdmin;
  if (!core) {
    return;
  }

  var cfg = core.cfg;
  var PAGE_SIZE = 12;

  function initLightbox(onImportSlug) {
    var dialog = document.getElementById('wpphoto-lightbox-dialog');
    if (!dialog) {
      return;
    }
    var imgEl = document.getElementById('wpphoto-lightbox-img');
    var titleEl = document.getElementById('wpphoto-lightbox-title');
    var metaEl = document.getElementById('wpphoto-lightbox-meta');
    var actBtn = document.getElementById('wpphoto-lightbox-action');
    var editLink = document.getElementById('wpphoto-lightbox-edit');
    var webLink = document.getElementById('wpphoto-lightbox-web');
    var closeBtn = document.getElementById('wpphoto-lightbox-close');
    var lastTrigger = null;
    var activeSlug = '';

    function closeDialog() {
      if (typeof dialog.close === 'function' && dialog.open) {
        dialog.close();
      } else {
        dialog.removeAttribute('open');
      }
      if (lastTrigger && typeof lastTrigger.focus === 'function') {
        lastTrigger.focus();
      }
    }

    function openDialog(trigger) {
      var src = trigger.getAttribute('data-wpphoto-preview') || '';
      if (!src || !imgEl) {
        return;
      }
      lastTrigger = trigger;
      activeSlug = trigger.getAttribute('data-wpphoto-slug') || '';
      var title = trigger.getAttribute('data-wpphoto-title') || '图片预览';
      var meta = trigger.getAttribute('data-wpphoto-meta') || '';
      var editUrl = trigger.getAttribute('data-wpphoto-edit') || '';

      imgEl.src = src;
      imgEl.alt = title;
      if (titleEl) titleEl.textContent = title;
      if (metaEl) metaEl.textContent = meta;
      if (actBtn) {
        actBtn.hidden = !activeSlug;
        actBtn.disabled = false;
        actBtn.removeAttribute('aria-busy');
        actBtn.textContent = '导入媒体库';
      }
      if (editLink) {
        editLink.hidden = !editUrl;
        if (editUrl) editLink.href = editUrl;
      }
      if (webLink) {
        var webUrl = activeSlug && cfg.motuBaseUrl ? cfg.motuBaseUrl + '/photo/' + encodeURIComponent(activeSlug) + '?from=wpphoto' : '';
        webLink.hidden = !webUrl;
        if (webUrl) webLink.href = webUrl;
      }
      if (typeof dialog.showModal === 'function') {
        if (!dialog.open) dialog.showModal();
      } else {
        dialog.setAttribute('open', 'open');
      }
    }

    if (closeBtn) closeBtn.addEventListener('click', closeDialog);
    dialog.addEventListener('click', function (ev) { if (ev.target === dialog) closeDialog(); });
    if (actBtn && typeof onImportSlug === 'function') {
      actBtn.addEventListener('click', function () { if (activeSlug) onImportSlug(activeSlug, actBtn); });
    }
    document.addEventListener('click', function (ev) {
      var trigger = ev.target && ev.target.closest ? ev.target.closest('[data-wpphoto-preview]') : null;
      if (!trigger) return;
      ev.preventDefault();
      openDialog(trigger);
    });
  }

  function updateQuotaBanner(quota, degraded) {
    if (!quota) {
      return;
    }
    var rem = Number(quota.daily_remaining || 0);
    var cap = Number(quota.daily_cap || 5);
    var inlineEl = document.getElementById('wpphoto-quota-inline');
    if (inlineEl) {
      inlineEl.textContent = '今日高清剩余 ' + rem + ' / ' + cap + ' 张';
    }
    var notice = document.getElementById('wpphoto-quota-notice');
    if (!notice) {
      return;
    }
    var span = notice.querySelector('span');
    if (!span) {
      return;
    }
    if (degraded || rem <= 0) {
      var text = '今日免费高清额度已用完（' + cap + '/' + cap + '），继续导入将自动保存 480px 轻量预览图，访问官网原图不限。';
      var devLink = !cfg.hideLinks && quota.developers_url
        ? ' <a href="' + core.escapeText(quota.developers_url) + '" target="_blank" rel="noopener noreferrer">获取免费密钥 ↗</a>'
        : '';
      span.innerHTML = core.escapeText(text) + devLink;
    }
  }

  function importPhoto(slug, btn) {
    if (!slug || !btn) {
      return;
    }
    var origLabel = btn.textContent || '导入图片';
    core.setButtonBusy(btn, true, '正在导入');

    core
      .restFetch('/import', {
        method: 'POST',
        body: JSON.stringify({
          slug: slug,
          variant: cfg.defaultVariant || 'preview_1280',
        }),
      })
      .then(function (data) {
        var reused = Boolean(data && data.reused);
        var degraded = Boolean(data && data.quota_degraded);
        var offloaded = Boolean(data && data.wpsss_offloaded);
        var driver = (data && data.wpsss_driver) || '对象存储';
        var attId = data && data.attachment_id ? Number(data.attachment_id) : 0;
        var editUrl = attId > 0 && cfg.mediaEditBase ? cfg.mediaEditBase + String(attId) : '';
        if (editUrl && btn.id === 'wpphoto-lightbox-action') {
          core.setButtonBusy(btn, false, '', reused ? '已在媒体库' : '已导入');
          btn.hidden = true;
          var lbEdit = document.getElementById('wpphoto-lightbox-edit');
          if (lbEdit) {
            lbEdit.href = editUrl;
            lbEdit.hidden = false;
          }
        } else if (editUrl && btn.parentNode) {
          var link = document.createElement('a');
          link.className = 'btn btn-ghost btn-sm';
          link.href = editUrl;
          link.target = '_blank';
          link.rel = 'noopener noreferrer';
          link.textContent = '查看媒体';
          btn.parentNode.replaceChild(link, btn);
        } else {
          core.setButtonBusy(btn, false, '', reused ? '查看媒体' : '已导入');
          btn.className = 'btn btn-ghost btn-sm';
        }
        if (data && data.quota) {
          updateQuotaBanner(data.quota, degraded);
        }
        var origKeyReq = Boolean(data && data.original_key_required);
        if (degraded) {
          core.notify('今日高清额度已用完，已为你导入 480px 轻量预览图；点击预览可前往官网免费下载原图。', 'warn');
        } else if (origKeyReq) {
          core.notify('4K 原图需要填写 API 密钥，本次已为你自动导入 1920px 高清版本。', 'warn');
        } else if (reused) {
          core.notify('媒体库已有该图片，可直接点击查看媒体。');
        } else if (offloaded) {
          core.notify('图片已存入媒体库并同步至云存储（' + driver + '）。');
        } else {
          core.notify('图片已保存到本站媒体库。');
        }
      })
      .catch(function (err) {
        core.setButtonBusy(btn, false, '', origLabel);
        core.notify((err && err.message) || '暂时无法导入图片，请稍后重试。', 'bad');
      });
  }

  function initInlineKeyBox() {
    var box = document.getElementById('wpphoto-inline-key-box');
    var input = document.getElementById('wpphoto-inline-key-input');
    var saveBtn = document.getElementById('wpphoto-inline-key-save');
    var stEl = document.getElementById('wpphoto-inline-key-status');
    if (!box) {
      return;
    }
    document.addEventListener('click', function (ev) {
      var toggle = ev.target && ev.target.closest ? ev.target.closest('#wpphoto-toggle-key-box') : null;
      if (!toggle) {
        return;
      }
      ev.preventDefault();
      box.hidden = !box.hidden;
      if (!box.hidden && input) {
        input.focus();
      }
    });
    if (saveBtn && input) {
      saveBtn.addEventListener('click', function () {
        var val = input.value.trim();
        core.setButtonBusy(saveBtn, true, '校验中');
        if (stEl) {
          stEl.textContent = '正在保存并校验密钥';
        }
        core
          .restFetch('/quota', {
            method: 'POST',
            body: JSON.stringify({ api_key: val }),
          })
          .then(function (data) {
            core.setButtonBusy(saveBtn, false, '', '保存并校验');
            updateQuotaBanner(data, false);
            if (val && data && data.key_valid === false) {
              if (stEl) { stEl.textContent = '密钥格式已保存，但在线校验未通过，请确认密钥有效。'; }
              core.notify('密钥在线校验未通过，请确认密钥是否已失效。', 'warn');
            } else {
              if (stEl) { stEl.textContent = val ? '密钥校验通过，已解锁更高站内额度与 4K 原图导入。' : '已清除密钥并切回免费模式。'; }
              box.hidden = true;
              core.notify(val ? 'API 密钥已生效，每日高清额度已提升。' : '已清除 API 密钥。');
            }
          })
          .catch(function (err) {
            core.setButtonBusy(saveBtn, false, '', '保存并校验');
            if (stEl) { stEl.textContent = (err && err.message) || '校验失败，请检查密钥格式。'; }
            core.notify((err && err.message) || '密钥保存失败。', 'bad');
          });
      });
    }
  }

  function renderPhotoCardHtml(item, idx) {
    var slug = item.slug || '';
    var title = item.titleZh || item.title || item.titleEn || '精选图片';
    var thumb = core.resolveAssetUrl(item.thumbUrl || item.previewUrl || '');
    var preview = core.resolveAssetUrl(item.previewUrl || item.thumbUrl || '');
    var dim = item.width && item.height ? item.width + '×' + item.height : '1920px';
    var lic = core.formatLicense(item.license);
    var meta = dim + ' · ' + lic;
    var thumbCls = item.transparentRgba ? 'wpphoto-picker-grid__thumb is-contain' : 'wpphoto-picker-grid__thumb';
    var eager = typeof idx === 'number' && idx < 6;
    return (
      '<article class="wpphoto-picker-grid__card">' +
      '<button type="button" class="' + thumbCls + '" data-wpphoto-preview="' + core.escapeText(preview) +
      '" data-wpphoto-title="' + core.escapeText(title) + '" data-wpphoto-meta="' + core.escapeText(meta) +
      '" data-wpphoto-slug="' + core.escapeText(slug) + '" aria-label="' + core.escapeText(title) + '">' +
      (thumb ? '<img src="' + core.escapeText(thumb) + '" alt="' + core.escapeText(title) + '" loading="' + (eager ? 'eager' : 'lazy') + '"' + (eager ? ' fetchpriority="high"' : '') + ' decoding="async">' : '') +
      '</button><div class="wpphoto-picker-grid__body"><div class="wpphoto-picker-grid__foot">' +
      '<span class="wpphoto-picker-grid__title" title="' + core.escapeText(title) + '">' + core.escapeText(title) + '</span>' +
      '<button type="button" class="btn btn-secondary btn-sm" data-wpphoto-import="' + core.escapeText(slug) + '">导入</button>' +
      '</div></div></article>'
    );
  }

  function readLocalDiscover() {
    try {
      var raw = window.localStorage.getItem('wpphoto_disc_v1_' + (cfg.commercialSafe ? 'safe' : 'all'));
      if (!raw) return null;
      var parsed = JSON.parse(raw);
      if (!parsed || !Array.isArray(parsed.items) || !parsed.items.length) return null;
      if (Date.now() - Number(parsed.ts || 0) > 1800000) return null;
      return parsed.items;
    } catch (e) { return null; }
  }

  function writeLocalDiscover(items) {
    try {
      if (!Array.isArray(items) || !items.length) return;
      var compact = items.slice(0, PAGE_SIZE).map(function (it) {
        return {
          slug: it.slug || '', titleZh: it.titleZh || '', titleEn: it.titleEn || '',
          thumbUrl: it.thumbUrl || '', previewUrl: it.previewUrl || '',
          width: it.width || 0, height: it.height || 0,
          transparentRgba: Boolean(it.transparentRgba), license: it.license || {}
        };
      });
      window.localStorage.setItem('wpphoto_disc_v1_' + (cfg.commercialSafe ? 'safe' : 'all'), JSON.stringify({ ts: Date.now(), items: compact }));
    } catch (e) { /* ignore quota errors */ }
  }

  function initDiscover() {
    var root = document.querySelector('[data-wpphoto-gallery-root]');
    var grid = document.getElementById('wpphoto-gallery-grid');
    if (!root || !grid || cfg.offlineMode) {
      return;
    }

    var qInput = document.getElementById('wpphoto-gallery-q');
    var searchBtn = document.getElementById('wpphoto-gallery-search-btn');
    var statusEl = document.getElementById('wpphoto-gallery-status');
    var errorEl = document.getElementById('wpphoto-gallery-error');
    var moreWrap = document.getElementById('wpphoto-gallery-more-wrap');
    var moreBtn = document.getElementById('wpphoto-gallery-more-btn');

    var currentPage = 1;
    var loadedCount = 0;

    function selectedUse() {
      var checked = root.querySelector('input[name="wpphoto_gallery_use"]:checked');
      var val = checked ? checked.value : 'all';
      return val === 'all' ? '' : val;
    }

    function runSearch(append, silent) {
      currentPage = append ? currentPage + 1 : 1;
      var params = new URLSearchParams();
      params.set('limit', String(PAGE_SIZE));
      params.set('page', String(currentPage));

      var q = qInput ? qInput.value.trim() : '';
      var use = selectedUse();
      var isDefaultFirst = !append && !q && !use;
      if (q) {
        params.set('q', q);
      } else {
        params.set('category', 'photo');
        params.set('sort', 'quality');
      }
      if (use) { params.set('use', use); }
      if (cfg.commercialSafe) { params.set('commercialSafe', '1'); }
      if (errorEl) { errorEl.hidden = true; }
      if (append && moreBtn) {
        core.setButtonBusy(moreBtn, true, '正在加载');
      } else if (!silent && statusEl) {
        statusEl.textContent = '正在搜索图片';
      }

      core
        .restFetch('/search?' + params.toString(), { method: 'GET' })
        .then(function (data) {
          var items = (data && Array.isArray(data.items) && data.items) || [];
          if (isDefaultFirst && items.length) { writeLocalDiscover(items); }
          if (!append) {
            loadedCount = 0;
            if (items.length === 0) {
              if (!silent) {
                grid.innerHTML =
                  '<article class="wpphoto-picker-grid__card"><div class="wpphoto-picker-grid__body">' +
                  '<span class="wpphoto-picker-grid__title">未找到匹配的图片</span>' +
                  '<span class="wpphoto-picker-grid__meta">请尝试更宽泛的关键词，或将筛选条件切换为「全部」。</span>' +
                  '</div></article>';
                if (moreWrap) { moreWrap.hidden = true; }
                if (statusEl) { statusEl.textContent = '未找到匹配结果。'; }
              }
              return;
            }
            grid.innerHTML = items.map(function (it, i) { return renderPhotoCardHtml(it, i); }).join('');
          } else if (items.length > 0) {
            grid.insertAdjacentHTML('beforeend', items.map(function (it) { return renderPhotoCardHtml(it, 99); }).join(''));
          }

          loadedCount += items.length;
          if (moreWrap) { moreWrap.hidden = items.length < PAGE_SIZE; }
          if (moreBtn) { core.setButtonBusy(moreBtn, false, '', '加载更多图片'); }
          if (statusEl) { statusEl.textContent = '已展示 ' + loadedCount + ' 张高清配图，点击图片可放大预览。'; }
        })
        .catch(function () {
          if (moreBtn) { core.setButtonBusy(moreBtn, false, '', '加载更多图片'); }
          if (silent) { return; }
          if (!append) {
            grid.innerHTML = '';
            if (moreWrap) { moreWrap.hidden = true; }
          }
          if (errorEl) { errorEl.hidden = false; }
          if (statusEl) { statusEl.textContent = '暂时无法连接在线图库服务，请稍后重试。'; }
        });
    }

    if (searchBtn) searchBtn.addEventListener('click', function () { runSearch(false, false); });
    if (qInput) {
      qInput.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter') { ev.preventDefault(); runSearch(false, false); }
      });
    }
    root.querySelectorAll('input[name="wpphoto_gallery_use"]').forEach(function (radio) {
      radio.addEventListener('change', function () { runSearch(false, false); });
    });
    if (moreBtn) moreBtn.addEventListener('click', function () { runSearch(true, false); });

    if (grid.getAttribute('data-wpphoto-ssr') === '1') {
      loadedCount = grid.querySelectorAll('.wpphoto-picker-grid__card:not(.is-skeleton)').length;
      if (grid.getAttribute('data-wpphoto-stale') === '1') {
        runSearch(false, true);
      }
    } else {
      var cachedLocal = readLocalDiscover();
      if (cachedLocal && cachedLocal.length) {
        grid.innerHTML = cachedLocal.map(function (it, i) { return renderPhotoCardHtml(it, i); }).join('');
        loadedCount = cachedLocal.length;
        if (moreWrap) { moreWrap.hidden = cachedLocal.length < PAGE_SIZE; }
        if (statusEl) { statusEl.textContent = '已展示 ' + loadedCount + ' 张高清配图，点击图片可放大预览。'; }
        runSearch(false, true);
      } else {
        runSearch(false, false);
      }
    }
  }

  function initRecommended() {
    var root = document.querySelector('[data-wpphoto-recommended-root]');
    var grid = document.getElementById('wpphoto-gallery-grid');
    if (!root || !grid || cfg.offlineMode) return;

    var metaEl = document.getElementById('wpphoto-site-profile-meta');
    var refreshBtn = document.getElementById('wpphoto-rec-refresh-profile');
    var moreWrap = document.getElementById('wpphoto-gallery-more-wrap');
    var moreBtn = document.getElementById('wpphoto-gallery-more-btn');
    var currentPage = 1;

    function selectedUse() {
      var checked = root.querySelector('input[name="wpphoto_rec_use"]:checked');
      var val = checked ? checked.value : 'all';
      return val === 'all' ? '' : val;
    }

    function loadPicks(append, refreshProfile) {
      currentPage = append ? currentPage + 1 : 1;
      var params = new URLSearchParams({ limit: String(PAGE_SIZE), page: String(currentPage) });
      var use = selectedUse();
      if (use) params.set('use', use);
      if (refreshProfile) params.set('refresh', '1');
      if (append && moreBtn) core.setButtonBusy(moreBtn, true, '正在加载');
      else if (refreshProfile && refreshBtn) core.setButtonBusy(refreshBtn, true, '刷新中');

      core
        .restFetch('/intelligence/site-picks?' + params.toString(), { method: 'GET' })
        .then(function (data) {
          if (refreshBtn) core.setButtonBusy(refreshBtn, false, '', '刷新推荐');
          if (moreBtn) core.setButtonBusy(moreBtn, false, '', '加载更多推荐');
          if (data && data.profile && metaEl) {
            var p = data.profile;
            var kws = Array.isArray(p.keywords) && p.keywords.length ? '（' + p.keywords.join(' · ') + '）' : '';
            metaEl.textContent = (p.summary || p.industry || '已按本站风格匹配高清配图') + kws;
          }
          var items = (data && Array.isArray(data.items) && data.items) || [];
          if (!append) {
            grid.innerHTML = items.length
              ? items.map(renderPhotoCardHtml).join('')
              : '<article class="wpphoto-picker-grid__card"><div class="wpphoto-picker-grid__body"><span class="wpphoto-picker-grid__title">暂无匹配推荐</span><span class="wpphoto-picker-grid__meta">请尝试切换版位或点击刷新推荐。</span></div></article>';
          } else if (items.length) {
            grid.insertAdjacentHTML('beforeend', items.map(renderPhotoCardHtml).join(''));
          }
          if (moreWrap) moreWrap.hidden = items.length < PAGE_SIZE;
          if (refreshProfile) core.notify('已刷新推荐结果。');
        })
        .catch(function (err) {
          if (refreshBtn) core.setButtonBusy(refreshBtn, false, '', '刷新推荐');
          if (moreBtn) core.setButtonBusy(moreBtn, false, '', '加载更多推荐');
          core.notify((err && err.message) || '暂时无法加载智能推荐，请稍后重试。', 'bad');
        });
    }

    root.querySelectorAll('input[name="wpphoto_rec_use"]').forEach(function (radio) {
      radio.addEventListener('change', function () { loadPicks(false, false); });
    });
    if (refreshBtn) refreshBtn.addEventListener('click', function () { loadPicks(false, true); });
    if (moreBtn) moreBtn.addEventListener('click', function () { loadPicks(true, false); });
    loadPicks(false, false);
  }

  function boot() {
    initLightbox(importPhoto);
    initInlineKeyBox();
    document.addEventListener('click', function (ev) {
      var btn = ev.target && ev.target.closest ? ev.target.closest('[data-wpphoto-import]') : null;
      if (btn) importPhoto(btn.getAttribute('data-wpphoto-import'), btn);
    });
    initDiscover();
    initRecommended();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
