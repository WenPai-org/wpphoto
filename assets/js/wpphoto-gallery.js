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
      if (titleEl) {
        titleEl.textContent = title;
      }
      if (metaEl) {
        metaEl.textContent = meta;
      }
      if (actBtn) {
        actBtn.hidden = !activeSlug;
        actBtn.disabled = false;
        actBtn.removeAttribute('aria-busy');
        actBtn.textContent = '导入媒体库';
      }
      if (editLink) {
        editLink.hidden = !editUrl;
        if (editUrl) {
          editLink.href = editUrl;
        }
      }

      if (typeof dialog.showModal === 'function') {
        if (!dialog.open) {
          dialog.showModal();
        }
      } else {
        dialog.setAttribute('open', 'open');
      }
    }

    if (closeBtn) {
      closeBtn.addEventListener('click', closeDialog);
    }

    dialog.addEventListener('click', function (ev) {
      if (ev.target === dialog) {
        closeDialog();
      }
    });

    if (actBtn && typeof onImportSlug === 'function') {
      actBtn.addEventListener('click', function () {
        if (activeSlug) {
          onImportSlug(activeSlug, actBtn);
        }
      });
    }

    document.addEventListener('click', function (ev) {
      var trigger = ev.target && ev.target.closest ? ev.target.closest('[data-wpphoto-preview]') : null;
      if (!trigger) {
        return;
      }
      ev.preventDefault();
      openDialog(trigger);
    });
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
          variant: cfg.defaultVariant || 'preview_1920',
        }),
      })
      .then(function (data) {
        var reused = Boolean(data && data.reused);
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
          link.rel = 'noopener';
          link.textContent = '查看媒体';
          btn.parentNode.replaceChild(link, btn);
        } else {
          core.setButtonBusy(btn, false, '', reused ? '查看媒体' : '已导入');
          btn.className = 'btn btn-ghost btn-sm';
        }
        core.notify(reused ? '媒体库已有该图片，可直接点击查看媒体。' : '图片已保存到本站媒体库。');
      })
      .catch(function (err) {
        core.setButtonBusy(btn, false, '', origLabel);
        core.notify((err && err.message) || '暂时无法导入图片，请稍后重试。', 'bad');
      });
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
    var dailyEl = document.getElementById('wpphoto-daily-banner');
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

    function renderDaily(data) {
      var today = data && data.today ? data.today : null;
      var p = (today && today.asset) || (data && data.photo) || null;
      if (!dailyEl || !p || !p.slug) {
        return;
      }
      var preview = core.resolveAssetUrl(p.previewUrl || p.thumbUrl || '');
      var slug = p.slug || '';
      var title = p.titleZh || p.title || p.titleEn || '今日精选配图';
      var desc =
        (p.aiMeta && p.aiMeta.descriptionZh) ||
        (today && today.curatorNote) ||
        p.description ||
        '可商用高清实拍配图，支持一键保存到本站媒体库。';
      var license = core.formatLicense(p.license);
      var dim = p.width && p.height ? p.width + '×' + p.height : '1920px';
      var meta = dim + ' · ' + license;

      dailyEl.innerHTML =
        '<button type="button" class="wpphoto-picker-grid__daily-media" data-wpphoto-preview="' +
        core.escapeText(preview) +
        '" data-wpphoto-title="' +
        core.escapeText(title) +
        '" data-wpphoto-meta="' +
        core.escapeText(meta) +
        '" data-wpphoto-slug="' +
        core.escapeText(slug) +
        '" aria-label="' +
        core.escapeText(title) +
        '">' +
        (preview ? '<img src="' + core.escapeText(preview) + '" alt="' + core.escapeText(title) + '">' : '') +
        '</button>' +
        '<div class="wpphoto-picker-grid__daily-body">' +
        '<div>' +
        '<div class="wenpai-row">' +
        (cfg.pillDailyHtml || '') +
        '<span class="wpphoto-picker-grid__meta">' +
        core.escapeText(license) +
        '</span></div>' +
        '<h2 class="wpphoto-picker-grid__daily-title">' +
        core.escapeText(title) +
        '</h2>' +
        '<p class="wpphoto-picker-grid__daily-desc">' +
        core.escapeText(desc) +
        '</p>' +
        '</div>' +
        '<div class="wpphoto-picker-grid__foot">' +
        '<span class="wpphoto-picker-grid__meta">' +
        core.escapeText(dim) +
        '</span>' +
        '<button type="button" class="btn btn-secondary btn-sm" data-wpphoto-import="' +
        core.escapeText(slug) +
        '">导入图片</button>' +
        '</div></div>';
      dailyEl.hidden = false;
    }

    function cardHtml(item) {
      var slug = item.slug || '';
      var title = item.titleZh || item.title || item.titleEn || '精选图片';
      var thumb = core.resolveAssetUrl(item.thumbUrl || item.previewUrl || '');
      var preview = core.resolveAssetUrl(item.previewUrl || item.thumbUrl || '');
      var dim = item.width && item.height ? item.width + '×' + item.height : '1920px';
      var lic = core.formatLicense(item.license);
      var meta = dim + ' · ' + lic;
      var thumbCls = item.transparentRgba ? 'wpphoto-picker-grid__thumb is-contain' : 'wpphoto-picker-grid__thumb';

      return (
        '<article class="wpphoto-picker-grid__card">' +
        '<button type="button" class="' +
        thumbCls +
        '" data-wpphoto-preview="' +
        core.escapeText(preview) +
        '" data-wpphoto-title="' +
        core.escapeText(title) +
        '" data-wpphoto-meta="' +
        core.escapeText(meta) +
        '" data-wpphoto-slug="' +
        core.escapeText(slug) +
        '" aria-label="' +
        core.escapeText(title) +
        '">' +
        (thumb ? '<img src="' + core.escapeText(thumb) + '" alt="' + core.escapeText(title) + '" loading="lazy">' : '') +
        '</button>' +
        '<div class="wpphoto-picker-grid__body">' +
        '<div class="wpphoto-picker-grid__foot">' +
        '<span class="wpphoto-picker-grid__title" title="' +
        core.escapeText(title) +
        '">' +
        core.escapeText(title) +
        '</span>' +
        '<button type="button" class="btn btn-secondary btn-sm" data-wpphoto-import="' +
        core.escapeText(slug) +
        '">导入</button>' +
        '</div></div></article>'
      );
    }

    function runSearch(append) {
      currentPage = append ? currentPage + 1 : 1;
      var params = new URLSearchParams();
      params.set('limit', String(PAGE_SIZE));
      params.set('page', String(currentPage));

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
      if (append && moreBtn) {
        core.setButtonBusy(moreBtn, true, '正在加载');
      } else if (statusEl) {
        statusEl.textContent = '正在搜索图片';
      }

      core
        .restFetch('/search?' + params.toString(), { method: 'GET' })
        .then(function (data) {
          var items = (data && Array.isArray(data.items) && data.items) || [];
          if (!append) {
            loadedCount = 0;
            if (items.length === 0) {
              grid.innerHTML =
                '<article class="wpphoto-picker-grid__card"><div class="wpphoto-picker-grid__body">' +
                '<span class="wpphoto-picker-grid__title">未找到匹配的图片</span>' +
                '<span class="wpphoto-picker-grid__meta">请尝试更宽泛的关键词，或将筛选条件切换为「全部」。</span>' +
                '</div></article>';
              if (moreWrap) {
                moreWrap.hidden = true;
              }
              if (statusEl) {
                statusEl.textContent = '未找到匹配结果。';
              }
              return;
            }
            grid.innerHTML = items.map(cardHtml).join('');
          } else if (items.length > 0) {
            grid.insertAdjacentHTML('beforeend', items.map(cardHtml).join(''));
          }

          loadedCount += items.length;
          var hasMore = items.length >= PAGE_SIZE;
          if (moreWrap) {
            moreWrap.hidden = !hasMore;
          }
          if (moreBtn) {
            core.setButtonBusy(moreBtn, false, '', '加载更多图片');
          }
          if (statusEl) {
            statusEl.textContent = '已展示 ' + loadedCount + ' 张高清配图，点击图片可放大预览。';
          }
        })
        .catch(function () {
          if (moreBtn) {
            core.setButtonBusy(moreBtn, false, '', '加载更多图片');
          }
          if (!append) {
            grid.innerHTML = '';
            if (moreWrap) {
              moreWrap.hidden = true;
            }
          }
          if (errorEl) {
            errorEl.hidden = false;
          }
          if (statusEl) {
            statusEl.textContent = '暂时无法连接在线图库服务，请稍后重试。';
          }
        });
    }

    document.addEventListener('click', function (ev) {
      var btn = ev.target && ev.target.closest ? ev.target.closest('[data-wpphoto-import]') : null;
      if (!btn) {
        return;
      }
      importPhoto(btn.getAttribute('data-wpphoto-import'), btn);
    });

    if (searchBtn) {
      searchBtn.addEventListener('click', function () {
        runSearch(false);
      });
    }
    if (qInput) {
      qInput.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter') {
          ev.preventDefault();
          runSearch(false);
        }
      });
    }
    root.querySelectorAll('input[name="wpphoto_gallery_use"]').forEach(function (radio) {
      radio.addEventListener('change', function () {
        runSearch(false);
      });
    });
    if (moreBtn) {
      moreBtn.addEventListener('click', function () {
        runSearch(true);
      });
    }

    core
      .restFetch('/daily', { method: 'GET' })
      .then(renderDaily)
      .catch(function () {});
    runSearch(false);
  }

  function boot() {
    initLightbox(importPhoto);
    initDiscover();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
