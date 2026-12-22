/**
 * WPPhoto Block Editor & Media Library direct MotuPhotos Picker.
 *
 * - Injects a native monochrome icon-only button into Gutenberg's top toolbar
 *   matching WP core `+`/Undo/Redo buttons cleanly.
 * - Opens a refined picker modal with quick-use filters, daily HD quota summary,
 *   direct `查看原图` links to `photos.motucloud.com`, and 1-click Media Library import.
 */
(function () {
  'use strict';

  var cfg = window.wpphotoPickerConfig || {};
  if (!cfg || cfg.offline) {
    return;
  }

  var modalEl = null;
  var activeMode = 'inline';
  var activeContext = 'media'; // 'editor' | 'media'
  var activeUse = '';
  var lastSearchLoaded = false;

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
      return res.json().then(function (data) {
        if (!res.ok) {
          throw new Error((data && data.message) || '暂时无法完成请求，请稍后重试。');
        }
        return data;
      });
    });
  }

  function escapeHtml(str) {
    var d = document.createElement('div');
    d.textContent = str == null ? '' : String(str);
    return d.innerHTML;
  }

  function expectedOrigin() {
    try {
      return new URL(cfg.motuBaseUrl || 'https://photos.motucloud.com').origin;
    } catch (e) {
      return 'https://photos.motucloud.com';
    }
  }

  function formatQuotaBadge(q) {
    if (!q || typeof q.daily_cap === 'undefined') {
      return '';
    }
    return '今日高清剩余 ' + Number(q.daily_remaining || 0) + ' / ' + Number(q.daily_cap || 5) + ' 张';
  }

  function updateQuotaPill(q) {
    if (!modalEl || !q) {
      return;
    }
    var el = modalEl.querySelector('#wpphoto-picker-quota');
    if (el) {
      el.textContent = formatQuotaBadge(q);
    }
  }

  function setStatus(text) {
    if (!modalEl) return;
    var el = modalEl.querySelector('#wpphoto-picker-status');
    if (el) {
      el.textContent = text;
    }
  }

  function applyImportedAttachment(imported) {
    if (!imported || !imported.attachment_id) {
      return;
    }
    if (imported.quota) {
      updateQuotaPill(imported.quota);
    }

    if (
      activeContext === 'editor' &&
      window.wp &&
      window.wp.data &&
      window.wp.blocks &&
      typeof window.wp.data.dispatch === 'function'
    ) {
      var editorDispatch = window.wp.data.dispatch('core/block-editor') || window.wp.data.dispatch('core/editor');
      if (editorDispatch && typeof editorDispatch.insertBlocks === 'function') {
        var block = window.wp.blocks.createBlock('core/image', {
          id: imported.attachment_id,
          url: imported.url || '',
          alt: imported.alt || imported.title || '',
          caption: imported.caption || '',
        });
        editorDispatch.insertBlocks(block);
        var noticeDispatch = window.wp.data.dispatch('core/notices');
        if (noticeDispatch && typeof noticeDispatch.createSuccessNotice === 'function') {
          var noticeMsg = imported.quota_degraded
            ? '今日高清额度已用完，已插入 480px 预览图：' + (imported.title || '配图')
            : '已导入并插入图片：' + (imported.title || '文派图库素材');
          noticeDispatch.createSuccessNotice(noticeMsg, { type: 'snackbar' });
        }
        closeModal();
        return;
      }
    }

    if (window.wp && window.wp.media && window.wp.media.frame) {
      try {
        var frame = window.wp.media.frame;
        var state = frame.state && frame.state();
        var selection = state && state.get && state.get('selection');
        var content = frame.content && frame.content.get && frame.content.get();
        if (content && content.collection && content.collection.props) {
          content.collection.props.set({ ignore: +new Date() });
        }
        if (window.wp.media.attachment && selection) {
          var att = window.wp.media.attachment(imported.attachment_id);
          att.fetch().done(function () {
            selection.reset([att]);
          });
        }
      } catch (e) {
        // Attachment already saved in Media Library.
      }
      closeModal();
      return;
    }

    closeModal();
    if (window.location && /upload\.php/.test(window.location.pathname || '')) {
      window.location.reload();
    }
  }

  function importAndInsert(slug, btn) {
    if (!slug) {
      return;
    }
    var origLabel = btn ? btn.textContent : '';
    if (btn) {
      btn.disabled = true;
      btn.setAttribute('aria-busy', 'true');
      btn.textContent = '导入中';
    }
    setStatus('正在保存图片到本站媒体库');

    restFetch('/import', {
      method: 'POST',
      body: JSON.stringify({
        slug: slug,
        variant: cfg.defaultVariant || 'preview_1280',
      }),
    })
      .then(function (data) {
        setStatus(data && data.reused ? '已复用媒体库已有附件，正在插入图片' : '已保存到本站媒体库，正在插入图片');
        applyImportedAttachment(data);
      })
      .catch(function (err) {
        if (btn) {
          btn.disabled = false;
          btn.removeAttribute('aria-busy');
          btn.textContent = origLabel || '导入选用';
        }
        setStatus((err && err.message) || '暂时无法导入图片，请稍后重试。');
      });
  }

  function runInlineSearch() {
    if (!modalEl) return;
    var input = modalEl.querySelector('#wpphoto-picker-q');
    var grid = modalEl.querySelector('#wpphoto-picker-results');
    if (!grid) return;

    var q = input ? input.value.trim() : '';
    var params = new URLSearchParams();
    params.set('limit', '12');
    if (q) {
      params.set('q', q);
    } else {
      params.set('category', 'photo');
      params.set('sort', 'quality');
    }
    if (activeUse) {
      params.set('use', activeUse);
    }
    if (cfg.commercialSafe) {
      params.set('commercialSafe', '1');
    }

    setStatus('正在检索可商用高清配图');
    restFetch('/search?' + params.toString(), { method: 'GET' })
      .then(function (data) {
        lastSearchLoaded = true;
        var items = (data && data.items) || [];
        if (items.length === 0) {
          grid.innerHTML = '';
          setStatus('未找到匹配图片，请尝试更换关键词或筛选条件。');
          return;
        }
        setStatus('已加载 ' + items.length + ' 张可商用高清配图，点击「导入选用」将图片保存到本站媒体库并插入。');
        var baseUrl = (cfg.motuBaseUrl || 'https://photos.motucloud.com').replace(/\/$/, '');
        grid.innerHTML = items
          .map(function (it) {
            var slug = it.slug || '';
            var title = it.titleZh || it.title || it.titleEn || slug;
            var thumb = it.thumbUrl || it.previewUrl || '';
            var dim = it.width && it.height ? it.width + '×' + it.height : '1920px';
            var lic = (it.license && (it.license.spdxId || it.license.tier)) || 'CC0';
            var webUrl = slug ? baseUrl + '/photo/' + encodeURIComponent(slug) + '?from=wpphoto' : '';
            var origLink = !cfg.hideLinks && webUrl
              ? '<a class="wpphoto-picker-tile__orig" href="' + escapeHtml(webUrl) + '" target="_blank" rel="noopener noreferrer">查看原图</a>'
              : '';
            return (
              '<article class="wpphoto-picker-tile">' +
              '<div class="wpphoto-picker-tile__media">' +
              (thumb ? '<img class="wpphoto-picker-tile__img" src="' + escapeHtml(thumb) + '" alt="' + escapeHtml(title) + '" loading="lazy">' : '') +
              '</div>' +
              '<div class="wpphoto-picker-tile__body">' +
              '<div class="wpphoto-picker-tile__title" title="' + escapeHtml(title) + '">' + escapeHtml(title) + '</div>' +
              '<div class="wpphoto-picker-tile__foot">' +
              '<span class="wpphoto-picker-tile__meta">' + escapeHtml(dim + ' · ' + lic) + '</span>' +
              '<div class="wpphoto-picker-tile__btns">' +
              origLink +
              '<button type="button" class="button button-primary button-small" data-wpphoto-pick="' + escapeHtml(slug) + '">导入选用</button>' +
              '</div></div></div></article>'
            );
          })
          .join('');

        grid.querySelectorAll('[data-wpphoto-pick]').forEach(function (btn) {
          btn.addEventListener('click', function () {
            importAndInsert(btn.getAttribute('data-wpphoto-pick'), btn);
          });
        });
      })
      .catch(function (err) {
        setStatus((err && err.message) || '暂时无法连接在线图库服务，请稍后重试。');
      });
  }

  function switchModalMode(mode) {
    if (!modalEl) return;
    activeMode = mode === 'iframe' ? 'iframe' : 'inline';
    var inlineWrap = modalEl.querySelector('#wpphoto-picker-inline');
    var frameEl = modalEl.querySelector('#wpphoto-picker-frame');
    var btnInline = modalEl.querySelector('#wpphoto-mode-inline');
    var btnIframe = modalEl.querySelector('#wpphoto-mode-iframe');

    if (activeMode === 'iframe') {
      if (inlineWrap) inlineWrap.hidden = true;
      if (frameEl) {
        if (!frameEl.getAttribute('src') && cfg.pickerUrl) {
          frameEl.setAttribute('src', cfg.pickerUrl);
        }
        frameEl.hidden = false;
      }
    } else {
      if (frameEl) frameEl.hidden = true;
      if (inlineWrap) inlineWrap.hidden = false;
      if (!lastSearchLoaded) {
        runInlineSearch();
      }
    }
    if (btnInline) btnInline.classList.toggle('is-active', activeMode === 'inline');
    if (btnIframe) btnIframe.classList.toggle('is-active', activeMode === 'iframe');
  }

  function ensureModal() {
    if (modalEl) {
      return modalEl;
    }
    modalEl = document.createElement('div');
    modalEl.className = 'wpphoto-picker-backdrop';
    modalEl.hidden = true;
    modalEl.setAttribute('role', 'dialog');
    modalEl.setAttribute('aria-modal', 'true');
    modalEl.setAttribute('aria-label', cfg.buttonLabel || '从文派图库选图');

    var quotaBadge = formatQuotaBadge(cfg.quota);
    modalEl.innerHTML =
      '<div class="wpphoto-picker-dialog">' +
      '<div class="wpphoto-picker-bar">' +
      '<div class="wpphoto-picker-bar__lead">' +
      '<h2 class="wpphoto-picker-bar__title">' + escapeHtml(cfg.buttonLabel || '从文派图库选图') + '</h2>' +
      (quotaBadge ? '<span class="wpphoto-picker-bar__quota" id="wpphoto-picker-quota">' + escapeHtml(quotaBadge) + '</span>' : '') +
      '</div>' +
      '<div class="wpphoto-picker-bar__actions">' +
      '<div class="wpphoto-picker-seg" role="tablist">' +
      '<button type="button" class="wpphoto-picker-seg__btn is-active" id="wpphoto-mode-inline">站内检索</button>' +
      '<button type="button" class="wpphoto-picker-seg__btn" id="wpphoto-mode-iframe">完整选图器</button>' +
      '</div>' +
      '<button type="button" class="wpphoto-picker-close" id="wpphoto-picker-close" aria-label="关闭">关闭</button>' +
      '</div></div>' +
      '<div class="wpphoto-picker-body">' +
      '<div class="wpphoto-picker-inline" id="wpphoto-picker-inline">' +
      '<div class="wpphoto-picker-search">' +
      '<input type="search" class="wpphoto-picker-search__input" id="wpphoto-picker-q" placeholder="搜索可商用高清实拍，如 极简 / 建筑 / 办公桌面 / 山脉">' +
      '<div class="wpphoto-picker-chips" id="wpphoto-picker-chips">' +
      '<button type="button" class="wpphoto-picker-chip is-active" data-use="">精选</button>' +
      '<button type="button" class="wpphoto-picker-chip" data-use="web_hero">首屏</button>' +
      '<button type="button" class="wpphoto-picker-chip" data-use="web_inline">配图</button>' +
      '<button type="button" class="wpphoto-picker-chip" data-use="dark">深色</button>' +
      '</div>' +
      '<button type="button" class="button button-primary" id="wpphoto-picker-go">搜索</button>' +
      '</div>' +
      '<p class="wpphoto-picker-status" id="wpphoto-picker-status">准备就绪。</p>' +
      '<div class="wpphoto-picker-results" id="wpphoto-picker-results"></div>' +
      '</div>' +
      '<iframe class="wpphoto-picker-frame" id="wpphoto-picker-frame" title="墨图选图器" hidden></iframe>' +
      '</div></div>';

    document.body.appendChild(modalEl);

    modalEl.addEventListener('click', function (ev) {
      if (ev.target === modalEl) {
        closeModal();
      }
    });
    modalEl.querySelector('#wpphoto-picker-close').addEventListener('click', closeModal);
    modalEl.querySelector('#wpphoto-mode-inline').addEventListener('click', function () { switchModalMode('inline'); });
    modalEl.querySelector('#wpphoto-mode-iframe').addEventListener('click', function () { switchModalMode('iframe'); });
    modalEl.querySelector('#wpphoto-picker-go').addEventListener('click', runInlineSearch);
    modalEl.querySelector('#wpphoto-picker-q').addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter') {
        ev.preventDefault();
        runInlineSearch();
      }
    });
    modalEl.querySelectorAll('#wpphoto-picker-chips [data-use]').forEach(function (chip) {
      chip.addEventListener('click', function () {
        activeUse = chip.getAttribute('data-use') || '';
        modalEl.querySelectorAll('#wpphoto-picker-chips [data-use]').forEach(function (c) {
          c.classList.toggle('is-active', c === chip);
        });
        runInlineSearch();
      });
    });

    return modalEl;
  }

  function openModal(context) {
    activeContext = context === 'editor' ? 'editor' : 'media';
    var el = ensureModal();
    el.hidden = false;
    switchModalMode(activeMode);
  }

  function closeModal() {
    if (modalEl) {
      modalEl.hidden = true;
    }
  }

  window.addEventListener('message', function (ev) {
    if (!modalEl || modalEl.hidden) {
      return;
    }
    if (ev.origin !== expectedOrigin()) {
      return;
    }
    var payload = ev.data;
    if (!payload || typeof payload !== 'object') {
      return;
    }
    var slug = '';
    if (payload.type === 'motu-picker:select' && payload.slug) {
      slug = String(payload.slug);
    } else if (payload.photo && payload.photo.slug) {
      slug = String(payload.photo.slug);
    } else if (payload.asset && payload.asset.slug) {
      slug = String(payload.asset.slug);
    } else if (typeof payload.slug === 'string' && payload.slug) {
      slug = payload.slug;
    }
    if (slug) {
      importAndInsert(slug, null);
    }
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && modalEl && !modalEl.hidden) {
      closeModal();
    }
  });

  function injectButtons() {
    var label = cfg.buttonLabel || '从文派图库选图';

    // A. Gutenberg Block Editor top toolbar: native monochrome icon-only button matching Undo/Redo/Outline.
    var editorToolbar = document.querySelector('.editor-header__toolbar, .edit-post-header-toolbar');
    if (editorToolbar && !editorToolbar.querySelector('.wpphoto-picker-trigger')) {
      var edBtn = document.createElement('button');
      edBtn.type = 'button';
      edBtn.className = 'components-button has-icon wpphoto-picker-trigger';
      edBtn.setAttribute('aria-label', label);
      edBtn.setAttribute('title', label);
      edBtn.innerHTML =
        '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
        '<rect x="3" y="4" width="18" height="16" rx="3"/>' +
        '<circle cx="8.5" cy="9.5" r="1.5"/>' +
        '<path d="M21 15.5l-4.5-4.5-5.5 5.5-2.5-2.5L3 19"/>' +
        '</svg>';
      edBtn.addEventListener('click', function () { openModal('editor'); });
      editorToolbar.appendChild(edBtn);
    }

    // B. Media Library `upload.php` page header action.
    var pageAction = document.querySelector('body.upload-php .wrap .page-title-action');
    if (pageAction && !document.querySelector('.wpphoto-picker-upload-trigger')) {
      var upBtn = document.createElement('button');
      upBtn.type = 'button';
      upBtn.className = 'page-title-action wpphoto-picker-upload-trigger';
      upBtn.textContent = label;
      upBtn.addEventListener('click', function () { openModal('media'); });
      pageAction.parentNode.insertBefore(upBtn, pageAction.nextSibling);
    }

    // C. WordPress Media Modal toolbar.
    var mediaToolbars = document.querySelectorAll('.media-modal .media-toolbar-secondary');
    for (var i = 0; i < mediaToolbars.length; i += 1) {
      var bar = mediaToolbars[i];
      if (!bar.querySelector('.wpphoto-picker-modal-trigger')) {
        var mBtn = document.createElement('button');
        mBtn.type = 'button';
        mBtn.className = 'button wpphoto-picker-modal-trigger';
        mBtn.textContent = label;
        mBtn.addEventListener('click', function () { openModal('media'); });
        bar.appendChild(mBtn);
      }
    }
  }

  function boot() {
    injectButtons();
    if (typeof window.MutationObserver === 'function' && document.body) {
      var timer = null;
      var obs = new MutationObserver(function () {
        if (timer) return;
        timer = window.setTimeout(function () {
          timer = null;
          injectButtons();
        }, 250);
      });
      obs.observe(document.body, { childList: true, subtree: true });
    }
  }

  window.wpphotoOpenPicker = openModal;
  window.wpphotoPickerInternal = {
    cfg: cfg,
    restFetch: restFetch,
    escapeHtml: escapeHtml,
    importAndInsert: importAndInsert,
    setStatus: setStatus,
    ensureModal: ensureModal,
    getModal: function () { return modalEl; },
    getContext: function () { return activeContext; },
    switchModalMode: switchModalMode,
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
