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
              setButtonBusy(keySave, false, '', '保存校验');
              var inlineEl = document.getElementById('wpphoto-quota-inline');
              if (inlineEl && data) {
                inlineEl.textContent = '今日剩余 ' + Number(data.daily_remaining || 0) + ' / ' + Number(data.daily_cap || 5) + ' 张';
              }
              var iconInlineEl = document.getElementById('wpphoto-icon-quota-inline');
              if (iconInlineEl && data && data.icon_quota) {
                iconInlineEl.textContent = '今日剩余 ' + Number(data.icon_quota.daily_remaining || 0) + ' / ' + Number(data.icon_quota.daily_cap || 10) + ' 枚';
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
                var qNotice = document.getElementById('wpphoto-quota-notice');
                if (qNotice && data && Number(data.daily_remaining || 0) > 0) { qNotice.hidden = true; }
                keyBox.hidden = true;
                notify(val ? 'API 密钥已生效，站内图库与图标额度已提升。' : '已清除 API 密钥。');
                if (document.querySelector('[data-wpphoto-overview]')) {
                  window.setTimeout(function () { window.location.reload(); }, 500);
                }
              }
            })
            .catch(function (err) {
              setButtonBusy(keySave, false, '', '保存校验');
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
          ? ' <a href="' + escapeText(cfg.advGalleryUrl) + '">去填写密钥</a>'
          : '';
        var devLink = !cfg.hideLinks && cfg.developersUrl
          ? ' · <a href="' + escapeText(cfg.developersUrl) + '" target="_blank" rel="noopener noreferrer">获取免费密钥 <span aria-hidden="true">↗</span></a>'
          : '';
        hintBox.innerHTML =
          '站内直接导入 4K 原图需先配置 API 密钥，在墨图图库网页下载原图不受影响。' + advLink + devLink;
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

    // 3. Overview zero-blocking Daily Pick async hydrate + 1-click import.
    var dailyCard = document.getElementById('wpphoto-daily-card');
    var dailyBody = document.getElementById('wpphoto-daily-body');
    if (dailyCard && dailyBody) {
      if (dailyCard.getAttribute('data-needs-fetch') === '1' && !cfg.offlineMode) {
        restFetch('/daily', { method: 'GET' })
          .then(function (data) {
            var today = data && data.today ? data.today : data;
            var asset = today && today.asset ? today.asset : null;
            if (!asset || !asset.slug) {
              dailyBody.innerHTML = '<p class="description">今日推荐图暂不可用，稍后自动重试。</p>';
              return;
            }
            var thumb = resolveAssetUrl(asset.previewUrl || asset.thumbUrl || asset.url || '');
            var title = asset.titleZh || asset.title || '今日推荐图';
            var metaParts = [];
            if (asset.width && asset.height) { metaParts.push(asset.width + '×' + asset.height); }
            metaParts.push(formatLicense(asset.license));
            var dateStr = today && today.pickDate ? String(today.pickDate) : '';
            var webUrl = (cfg.motuBaseUrl || 'https://photos.motucloud.com').replace(/\/$/, '') + '/photo/' + encodeURIComponent(asset.slug) + '?from=wpphoto';
            var webBtn = cfg.hideLinks
              ? ''
              : '<a class="btn btn-ghost btn-sm" href="' + escapeText(webUrl) + '" target="_blank" rel="noopener noreferrer">查看原图 ↗</a>';
            dailyBody.innerHTML =
              '<div class="wpphoto-picker-daily__media"><img src="' + escapeText(thumb) + '" alt="' + escapeText(title) + '" loading="lazy" decoding="async"></div>' +
              '<div class="wpphoto-picker-daily__info">' +
              '<h3 class="wpphoto-picker-daily__title">' + escapeText(title) + '</h3>' +
              (dateStr ? '<span class="wpphoto-picker-grid__meta">' + escapeText(dateStr) + '</span>' : '') +
              '</div>';
            var footActs = document.getElementById('wpphoto-daily-foot-acts');
            if (footActs) {
              footActs.innerHTML =
                '<button type="button" class="btn btn-primary btn-sm" data-wpphoto-daily-import="' + escapeText(asset.slug) + '">导入图库</button>' + webBtn;
            }
            var footMeta = document.getElementById('wpphoto-daily-foot-meta');
            if (footMeta) {
              footMeta.textContent = metaParts.join(' · ');
            }
          })
          .catch(function () {
            dailyBody.innerHTML = '<p class="description">暂时无法加载今日推荐图，不影响本地功能使用。</p>';
          });
      }

      dailyCard.addEventListener('click', function (ev) {
        var btn = ev.target && ev.target.closest ? ev.target.closest('[data-wpphoto-daily-import]') : null;
        if (!btn) { return; }
        ev.preventDefault();
        var slug = btn.getAttribute('data-wpphoto-daily-import') || '';
        if (!slug) { return; }
        setButtonBusy(btn, true, '导入中');
        restFetch('/import', { method: 'POST', body: JSON.stringify({ slug: slug, variant: cfg.defaultVariant || 'preview_1280' }) })
          .then(function (res) {
            setButtonBusy(btn, false, '', '已入库');
            btn.className = 'btn btn-secondary btn-sm';
            if (res && res.attachment_id && cfg.mediaEditBase) {
              var link = document.createElement('a');
              link.className = 'btn btn-secondary btn-sm';
              link.href = cfg.mediaEditBase + encodeURIComponent(res.attachment_id);
              link.target = '_blank';
              link.rel = 'noopener noreferrer';
              link.textContent = '查看媒体';
              btn.replaceWith(link);
            }
            notify('今日推荐图已导入本站媒体库。');
          })
          .catch(function (err) {
            setButtonBusy(btn, false, '', '导入图库');
            notify((err && err.message) || '导入失败，请稍后重试。', 'bad');
          });
      });
    }

    // 4. Silently pre-warm Discover Gallery cache while user views Overview so tab switch is instant.
    if (document.querySelector('[data-wpphoto-overview]') && !cfg.offlineMode && !cfg.discoverWarm) {
      window.setTimeout(function () {
        var qs = 'limit=12&page=1&category=photo&sort=quality' + (cfg.commercialSafe ? '&commercialSafe=1' : '');
        restFetch('/search?' + qs, { method: 'GET' }).catch(function () {});
      }, 600);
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
    },
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initSharedControls);
  } else {
    initSharedControls();
  }
})();
