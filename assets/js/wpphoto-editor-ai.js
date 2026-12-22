/**
 * WPPhoto Editor AI Smart Recommendation extension (`wpphoto-editor-ai.js`).
 *
 * Loaded only when WPMind (文派心思) is active and ready. Adds a non-intrusive
 * `智能配图` tab inside the existing editor picker modal so writers can click once
 * to recommend placement-matched MotuPhotos candidates (plus same-series siblings)
 * based on the current Gutenberg post title and opening paragraphs.
 */
(function () {
  'use strict';

  var api = window.wpphotoPickerInternal;
  if (!api || !api.cfg || !api.cfg.wpmind || !api.cfg.wpmind.ready) {
    return;
  }

  var cfg = api.cfg;
  var wired = false;
  var activeSlot = 'web_blog_cover';

  function readEditorContext() {
    var title = '';
    var excerpt = '';
    var detectedSlot = '';

    try {
      if (window.wp && window.wp.data && typeof window.wp.data.select === 'function') {
        var ed = window.wp.data.select('core/editor');
        if (ed) {
          if (typeof ed.getEditedPostAttribute === 'function') {
            title = String(ed.getEditedPostAttribute('title') || '').trim();
            excerpt = String(ed.getEditedPostAttribute('excerpt') || '').trim();
          }
          if (!excerpt && typeof ed.getEditedPostContent === 'function') {
            var rawHtml = String(ed.getEditedPostContent() || '');
            var div = document.createElement('div');
            div.innerHTML = rawHtml;
            excerpt = (div.textContent || div.innerText || '').replace(/\s+/g, ' ').trim().slice(0, 500);
          }
        }
        var be = window.wp.data.select('core/block-editor');
        if (be && typeof be.getSelectedBlock === 'function') {
          var sel = be.getSelectedBlock();
          if (sel && sel.name === 'core/cover') {
            detectedSlot = 'web_hero';
          }
        }
      }
    } catch (e) {
      // Fall back to empty context cleanly.
    }

    return {
      title: title,
      excerpt: excerpt,
      detectedSlot: detectedSlot,
    };
  }

  function renderCards(grid, items) {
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
          ? '<a class="wpphoto-picker-tile__orig" href="' + api.escapeHtml(webUrl) + '" target="_blank" rel="noopener noreferrer">原图</a>'
          : '';
        return (
          '<article class="wpphoto-picker-tile">' +
          '<div class="wpphoto-picker-tile__media">' +
          (thumb ? '<img class="wpphoto-picker-tile__img" src="' + api.escapeHtml(thumb) + '" alt="' + api.escapeHtml(title) + '" loading="lazy">' : '') +
          '</div>' +
          '<div class="wpphoto-picker-tile__body">' +
          '<div class="wpphoto-picker-tile__title" title="' + api.escapeHtml(title) + '">' + api.escapeHtml(title) + '</div>' +
          '<div class="wpphoto-picker-tile__foot">' +
          '<span class="wpphoto-picker-tile__meta">' + api.escapeHtml(dim + ' · ' + lic) + '</span>' +
          '<div class="wpphoto-picker-tile__btns">' +
          origLink +
          '<button type="button" class="wpphoto-picker-tile__orig" data-wpphoto-ai-sib="' + api.escapeHtml(slug) + '">同系列</button>' +
          '<button type="button" class="button button-primary button-small" data-wpphoto-ai-pick="' + api.escapeHtml(slug) + '">导入选用</button>' +
          '</div></div></div></article>'
        );
      })
      .join('');

    grid.querySelectorAll('[data-wpphoto-ai-pick]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        api.importAndInsert(btn.getAttribute('data-wpphoto-ai-pick'), btn);
      });
    });
    grid.querySelectorAll('[data-wpphoto-ai-sib]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        loadSiblings(btn.getAttribute('data-wpphoto-ai-sib'), grid);
      });
    });
  }

  function loadSiblings(slug, grid) {
    if (!slug || !grid) return;
    var status = document.getElementById('wpphoto-ai-status');
    if (status) status.textContent = '正在查找同风格套图';
    api
      .restFetch('/intelligence/siblings/' + encodeURIComponent(slug) + '?limit=6', { method: 'GET' })
      .then(function (data) {
        var items = (data && Array.isArray(data.items) && data.items) || [];
        if (!items.length) {
          if (status) status.textContent = '暂未找到更多同系列图片，可返回重新推荐。';
          return;
        }
        if (status) status.textContent = '已展示 ' + items.length + ' 张同风格套图，适合整页统一视觉。';
        renderCards(grid, items);
      })
      .catch(function (err) {
        if (status) status.textContent = (err && err.message) || '暂时无法读取同系列套图。';
      });
  }

  function runPostRecommend(modal) {
    var status = modal.querySelector('#wpphoto-ai-status');
    var grid = modal.querySelector('#wpphoto-ai-results');
    var goBtn = modal.querySelector('#wpphoto-ai-go');
    if (!grid) return;

    var ctx = readEditorContext();
    if (goBtn) {
      goBtn.disabled = true;
      goBtn.textContent = '匹配中';
    }
    if (status) {
      status.textContent = ctx.title ? '正在结合《' + ctx.title + '》内容挑选高清配图' : '正在结合本站风格挑选高清配图';
    }

    api
      .restFetch('/intelligence/recommend-post', {
        method: 'POST',
        body: JSON.stringify({
          title: ctx.title,
          excerpt: ctx.excerpt,
          slot: activeSlot,
          limit: 6,
        }),
      })
      .then(function (data) {
        if (goBtn) {
          goBtn.disabled = false;
          goBtn.textContent = '按本文内容推荐';
        }
        var items = (data && Array.isArray(data.items) && data.items) || [];
        if (!items.length) {
          grid.innerHTML = '';
          if (status) status.textContent = '未找到匹配配图，请尝试切换目标版位或使用站内检索。';
          return;
        }
        var reason = (data && data.reason) ? data.reason : '已结合文章内容与版位完成推荐';
        var kw = (data && data.query) ? '（检索词：' + data.query + '）' : '';
        if (status) status.textContent = reason + kw;
        renderCards(grid, items);
      })
      .catch(function (err) {
        if (goBtn) {
          goBtn.disabled = false;
          goBtn.textContent = '按本文内容推荐';
        }
        if (status) status.textContent = (err && err.message) || '智能荐图暂时不可用，请切换到「站内检索」。';
      });
  }

  function enhanceModal() {
    var modal = api.getModal();
    if (!modal || wired) {
      return;
    }
    var seg = modal.querySelector('.wpphoto-picker-seg');
    var body = modal.querySelector('.wpphoto-picker-body');
    if (!seg || !body) {
      return;
    }
    wired = true;

    var aiBtn = document.createElement('button');
    aiBtn.type = 'button';
    aiBtn.className = 'wpphoto-picker-seg__btn';
    aiBtn.id = 'wpphoto-mode-ai';
    aiBtn.textContent = '智能荐图';
    seg.insertBefore(aiBtn, seg.firstChild);

    var aiPanel = document.createElement('div');
    aiPanel.className = 'wpphoto-picker-inline';
    aiPanel.id = 'wpphoto-picker-ai';
    aiPanel.hidden = true;
    aiPanel.innerHTML =
      '<div class="wpphoto-picker-search">' +
      '<div class="wpphoto-picker-chips" id="wpphoto-ai-slots">' +
      '<button type="button" class="wpphoto-picker-chip is-active" data-slot="web_blog_cover">文章题图</button>' +
      '<button type="button" class="wpphoto-picker-chip" data-slot="web_inline">正文配图</button>' +
      '<button type="button" class="wpphoto-picker-chip" data-slot="web_hero">首屏大图</button>' +
      '<button type="button" class="wpphoto-picker-chip" data-slot="web_dark_cta">深色区</button>' +
      '</div>' +
      '<button type="button" class="button button-primary" id="wpphoto-ai-go">按本文内容推荐</button>' +
      '</div>' +
      '<p class="wpphoto-picker-status" id="wpphoto-ai-status">点击「按本文内容推荐」，根据文章标题与正文挑选高清配图。</p>' +
      '<div class="wpphoto-picker-results" id="wpphoto-ai-results"></div>';
    body.insertBefore(aiPanel, body.firstChild);

    function showAiTab() {
      var inlineWrap = modal.querySelector('#wpphoto-picker-inline');
      var frameEl = modal.querySelector('#wpphoto-picker-frame');
      if (inlineWrap) inlineWrap.hidden = true;
      if (frameEl) frameEl.hidden = true;
      aiPanel.hidden = false;
      seg.querySelectorAll('.wpphoto-picker-seg__btn').forEach(function (b) {
        b.classList.toggle('is-active', b === aiBtn);
      });
      var ctx = readEditorContext();
      if (ctx.detectedSlot) {
        activeSlot = ctx.detectedSlot;
        aiPanel.querySelectorAll('[data-slot]').forEach(function (c) {
          c.classList.toggle('is-active', c.getAttribute('data-slot') === activeSlot);
        });
      }
    }

    aiBtn.addEventListener('click', showAiTab);

    ['#wpphoto-mode-inline', '#wpphoto-mode-iframe'].forEach(function (sel) {
      var btn = modal.querySelector(sel);
      if (btn) {
        btn.addEventListener('click', function () {
          aiPanel.hidden = true;
          aiBtn.classList.remove('is-active');
        });
      }
    });

    aiPanel.querySelectorAll('[data-slot]').forEach(function (chip) {
      chip.addEventListener('click', function () {
        activeSlot = chip.getAttribute('data-slot') || 'web_blog_cover';
        aiPanel.querySelectorAll('[data-slot]').forEach(function (c) {
          c.classList.toggle('is-active', c === chip);
        });
      });
    });

    aiPanel.querySelector('#wpphoto-ai-go').addEventListener('click', function () {
      runPostRecommend(modal);
    });
  }

  var origOpen = window.wpphotoOpenPicker;
  if (typeof origOpen === 'function') {
    window.wpphotoOpenPicker = function (context) {
      origOpen(context);
      enhanceModal();
    };
  }
})();
