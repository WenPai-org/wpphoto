/**
 * WPPhoto (文派图库) Tab 2 (`图标库`) interactive controller for WordPress 7.2 Icons API.
 *
 * Handles:
 * - One-click pack toggle (`POST /wpphoto/v1/icons/pack`)
 * - On-demand single-icon search (`GET /wpphoto/v1/icons/search`) and install (`POST /wpphoto/v1/icons/install`)
 * - Removing individual registered icons (`POST /wpphoto/v1/icons/remove`)
 */
(function () {
  'use strict';

  var core = window.WPPhotoAdmin;
  if (!core) {
    return;
  }

  function initIconsLibrary() {
    var root = document.querySelector('[data-wpphoto-icons-library]');
    if (!root) {
      return;
    }

    var searchInput = document.getElementById('wpphoto-lib-search-q');
    var searchBtn = document.getElementById('wpphoto-lib-search-btn');
    var statusEl = document.getElementById('wpphoto-lib-search-status');
    var resultsEl = document.getElementById('wpphoto-lib-search-results');
    var installedWrap = document.getElementById('wpphoto-lib-installed-wrap');
    var countPill = document.getElementById('wpphoto-lib-count-pill');

    function refreshInstalledList() {
      return core.restFetch('/icons/state', { method: 'GET' }).then(function (data) {
        if (!data) {
          return;
        }
        var icons = Array.isArray(data.icons) ? data.icons : [];
        var maxIcons = data.limits && data.limits.max_icons ? data.limits.max_icons : 120;
        if (countPill) {
          countPill.textContent = icons.length + ' / ' + maxIcons + ' 枚';
        }
        if (!installedWrap) {
          return;
        }
        if (icons.length === 0) {
          installedWrap.innerHTML =
            '<p class="description">尚未加入任何图标，点击上方精选图标集或搜索单枚图标即可启用。</p>';
          return;
        }
        installedWrap.innerHTML =
          '<div class="wpphoto-picker-grid" id="wpphoto-lib-installed-grid">' +
          icons
            .map(function (it) {
              return (
                '<div class="wpphoto-picker-grid__item" data-wpphoto-installed-item="' +
                core.escapeText(it.name) +
                '">' +
                (it.svg || '') +
                '<span>' +
                core.escapeText(it.label || it.icon) +
                '</span>' +
                '<span class="wpphoto-picker-grid__lic">' +
                core.escapeText(it.name) +
                '</span>' +
                '<button type="button" class="btn btn-ghost btn-sm" data-wpphoto-remove-icon="' +
                core.escapeText(it.name) +
                '">移除</button>' +
                '</div>'
              );
            })
            .join('') +
          '</div>';
      });
    }

    function runSearch() {
      var q = searchInput ? searchInput.value.trim() : '';
      if (!q) {
        if (statusEl) {
          statusEl.textContent = '请输入关键词后点击搜索。';
        }
        return;
      }
      if (statusEl) {
        statusEl.textContent = '正在检索可商用矢量图标';
      }
      if (searchBtn) {
        core.setButtonBusy(searchBtn, true, '正在搜索');
      }
      core
        .restFetch('/icons/search?q=' + encodeURIComponent(q) + '&limit=12', { method: 'GET' })
        .then(function (data) {
          if (searchBtn) {
            core.setButtonBusy(searchBtn, false, '', '搜索图标');
          }
          var items = data && Array.isArray(data.items) ? data.items : [];
          if (!resultsEl) {
            return;
          }
          if (items.length === 0) {
            resultsEl.innerHTML = '';
            if (statusEl) {
              statusEl.textContent = '未找到匹配的商用图标，请尝试英文词或更简短的关键词。';
            }
            return;
          }
          if (statusEl) {
            statusEl.textContent = '找到 ' + items.length + ' 枚可商用图标，点击即可加入编辑器图标库。';
          }
          resultsEl.innerHTML = items
            .map(function (it) {
              var btnLabel = it.installed ? '已加入' : '加入图标库';
              var btnCls = it.installed ? 'btn btn-ghost btn-sm' : 'btn btn-secondary btn-sm';
              var disabled = it.installed ? ' disabled' : '';
              return (
                '<div class="wpphoto-picker-grid__item">' +
                '<img src="' +
                core.escapeText(it.svg_url) +
                '" width="24" height="24" alt="' +
                core.escapeText(it.label) +
                '" loading="lazy">' +
                '<span>' +
                core.escapeText(it.label) +
                '</span>' +
                '<span class="wpphoto-picker-grid__lic">' +
                core.escapeText(it.set + ' · ' + it.license) +
                '</span>' +
                '<button type="button" class="' +
                btnCls +
                '" data-wpphoto-install-set="' +
                core.escapeText(it.set) +
                '" data-wpphoto-install-icon="' +
                core.escapeText(it.icon) +
                '" data-wpphoto-install-label="' +
                core.escapeText(it.label) +
                '"' +
                disabled +
                '>' +
                btnLabel +
                '</button>' +
                '</div>'
              );
            })
            .join('');
        })
        .catch(function (err) {
          if (searchBtn) {
            core.setButtonBusy(searchBtn, false, '', '搜索图标');
          }
          if (statusEl) {
            statusEl.textContent = (err && err.message) || '暂时无法检索在线图标，请稍后重试。';
          }
        });
    }

    if (searchBtn) {
      searchBtn.addEventListener('click', runSearch);
    }
    if (searchInput) {
      searchInput.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter') {
          ev.preventDefault();
          runSearch();
        }
      });
    }

    root.addEventListener('click', function (ev) {
      var packBtn = ev.target && ev.target.closest ? ev.target.closest('[data-wpphoto-pack]') : null;
      if (packBtn) {
        ev.preventDefault();
        var pack = packBtn.getAttribute('data-wpphoto-pack') || '';
        var enabled = packBtn.getAttribute('data-wpphoto-enabled') === '1';
        var nextEnable = !enabled;
        core.setButtonBusy(packBtn, true, nextEnable ? '正在加入' : '正在停用');
        core
          .restFetch('/icons/pack', {
            method: 'POST',
            body: JSON.stringify({ pack: pack, enable: nextEnable }),
          })
          .then(function () {
            core.notify(nextEnable ? '图标集已加入站点图标库，可在编辑器「图标」区块中直接使用。' : '已停用该精选图标集。');
            window.location.reload();
          })
          .catch(function (err) {
            core.setButtonBusy(packBtn, false, '', enabled ? '停用该集' : '加入图标库');
            core.notify((err && err.message) || '暂时无法更新图标集，请稍后重试。', 'bad');
          });
        return;
      }

      var installBtn = ev.target && ev.target.closest ? ev.target.closest('[data-wpphoto-install-icon]') : null;
      if (installBtn) {
        ev.preventDefault();
        var set = installBtn.getAttribute('data-wpphoto-install-set') || '';
        var icon = installBtn.getAttribute('data-wpphoto-install-icon') || '';
        var label = installBtn.getAttribute('data-wpphoto-install-label') || icon;
        core.setButtonBusy(installBtn, true, '正在加入');
        core
          .restFetch('/icons/install', {
            method: 'POST',
            body: JSON.stringify({ set: set, icon: icon, label: label }),
          })
          .then(function () {
            core.setButtonBusy(installBtn, false, '', '已加入');
            installBtn.className = 'btn btn-ghost btn-sm';
            installBtn.disabled = true;
            core.notify('图标已加入编辑器图标库。');
            refreshInstalledList();
          })
          .catch(function (err) {
            core.setButtonBusy(installBtn, false, '', '加入图标库');
            core.notify((err && err.message) || '暂时无法加入该图标，请稍后重试。', 'bad');
          });
        return;
      }

      var removeBtn = ev.target && ev.target.closest ? ev.target.closest('[data-wpphoto-remove-icon]') : null;
      if (removeBtn) {
        ev.preventDefault();
        var fqn = removeBtn.getAttribute('data-wpphoto-remove-icon') || '';
        core.setButtonBusy(removeBtn, true, '正在移除');
        core
          .restFetch('/icons/remove', {
            method: 'POST',
            body: JSON.stringify({ name: fqn }),
          })
          .then(function () {
            core.notify('已从站点图标库移除该图标。');
            refreshInstalledList();
          })
          .catch(function (err) {
            core.setButtonBusy(removeBtn, false, '', '移除');
            core.notify((err && err.message) || '暂时无法移除该图标，请稍后重试。', 'bad');
          });
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initIconsLibrary);
  } else {
    initIconsLibrary();
  }
})();
