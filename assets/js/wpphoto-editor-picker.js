/**
 * WPPhoto Block Editor & Media Library direct MotuPhotos Picker.
 *
 * Injects a clean `从文派图库选图` trigger into Gutenberg & WordPress Media
 * Library / Media Modal, opens a modal supporting both the live MotuPhotos
 * embed iframe (`postMessage`) and inline WP REST search (`/wpphoto/v1/search`),
 * imports selected assets via `POST /wp-json/wpphoto/v1/import`, and inserts
 * a `core/image` block or selects the imported attachment in Media Library.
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

    // 1. Gutenberg Block Editor: insert a core/image block directly.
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
          noticeDispatch.createSuccessNotice('已导入并插入图片：' + (imported.title || '文派图库素材'), {
            type: 'snackbar',
          });
        }
        closeModal();
        return;
      }
    }

    // 2. WordPress Media Modal: refresh collection & select new attachment.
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
        // Fallback silently; attachment is already imported in Media Library.
      }
      closeModal();
      return;
    }

    // 3. Media Library standalone screen (`upload.php`): reload to show newly imported item.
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
      btn.textContent = '正在导入';
    }
    setStatus('正在保存图片到本站媒体库');

    restFetch('/import', {
      method: 'POST',
      body: JSON.stringify({
        slug: slug,
        variant: cfg.defaultVariant || 'preview_1920',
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
    if (cfg.commercialSafe) {
      params.set('commercialSafe', '1');
    }

    setStatus('正在搜索可商用高清配图');
    restFetch('/search?' + params.toString(), { method: 'GET' })
      .then(function (data) {
        lastSearchLoaded = true;
        var items = (data && data.items) || [];
        if (items.length === 0) {
          grid.innerHTML = '';
          setStatus('未找到匹配图片，请尝试更换关键词。');
          return;
        }
        setStatus('已加载 ' + items.length + ' 张可商用高清配图，点击即可导入本站媒体库并插入。');
        grid.innerHTML = items
          .map(function (it) {
            var slug = it.slug || '';
            var title = it.titleZh || it.title || it.titleEn || slug;
            var thumb = it.thumbUrl || it.previewUrl || '';
            return (
              '<article class="wpphoto-picker-tile">' +
              (thumb ? '<img class="wpphoto-picker-tile__img" src="' + escapeHtml(thumb) + '" alt="' + escapeHtml(title) + '" loading="lazy">' : '') +
              '<div class="wpphoto-picker-tile__foot">' +
              '<span class="wpphoto-picker-tile__name" title="' + escapeHtml(title) + '">' + escapeHtml(title) + '</span>' +
              '<button type="button" class="button button-primary button-small" data-wpphoto-pick="' + escapeHtml(slug) + '">导入选用</button>' +
              '</div></article>'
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
    if (btnInline) btnInline.classList.toggle('button-primary', activeMode === 'inline');
    if (btnIframe) btnIframe.classList.toggle('button-primary', activeMode === 'iframe');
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

    modalEl.innerHTML =
      '<div class="wpphoto-picker-dialog">' +
      '<div class="wpphoto-picker-bar">' +
      '<h2 class="wpphoto-picker-bar__title">' + escapeHtml(cfg.buttonLabel || '从文派图库选图') + '</h2>' +
      '<div class="wpphoto-picker-bar__actions">' +
      '<button type="button" class="button button-small button-primary" id="wpphoto-mode-inline">站内检索</button>' +
      '<button type="button" class="button button-small" id="wpphoto-mode-iframe">完整选图器</button>' +
      '<button type="button" class="button button-small" id="wpphoto-picker-close">关闭</button>' +
      '</div></div>' +
      '<div class="wpphoto-picker-body">' +
      '<div class="wpphoto-picker-inline" id="wpphoto-picker-inline">' +
      '<div class="wpphoto-picker-search">' +
      '<input type="search" class="regular-text" id="wpphoto-picker-q" placeholder="搜索可商用高清实拍，如 极简 / 建筑 / 桌面 / 山脉">' +
      '<button type="button" class="button button-primary" id="wpphoto-picker-go">检索素材</button>' +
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

  // Listen for `postMessage` selection events from MotuPhotos embed picker iframe.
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

    // A. Gutenberg Block Editor top toolbar.
    var editorToolbar = document.querySelector('.editor-header__toolbar, .edit-post-header-toolbar');
    if (editorToolbar && !editorToolbar.querySelector('.wpphoto-picker-trigger')) {
      var edBtn = document.createElement('button');
      edBtn.type = 'button';
      edBtn.className = 'components-button is-secondary wpphoto-picker-trigger';
      edBtn.textContent = label;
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

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
