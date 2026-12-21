/**
 * WPPhoto (文派图库) Tab 2 (`图标` -> `发现图标` & `本站已启用`) interactive controller.
 *
 * - `发现图标`: instant SVG icon grid with set filter (`精选`/`Lucide`/`Remix`/`Tabler`/`Phosphor`),
 *   live search via `GET /wpphoto/v1/icons/search`, 1-click toggle add/remove in WordPress 7.2 Core Icons API,
 *   and optional whole-pack toggle when a specific set is selected.
 * - `本站已启用`: manage/remove active icons + drag-and-drop SVG/ZIP package import into WP 7.2.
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
    var packBtn = document.getElementById('wpphoto-lib-pack-btn');
    var statusEl = document.getElementById('wpphoto-lib-search-status');
    var resultsEl = document.getElementById('wpphoto-lib-search-results');
    var installedWrap = document.getElementById('wpphoto-lib-installed-wrap');
    var countPill = document.getElementById('wpphoto-lib-count-pill');
    var dropzone = document.getElementById('wpphoto-icons-dropzone');
    var uploadInput = document.getElementById('wpphoto-icons-upload');
    var uploadStatus = document.getElementById('wpphoto-icons-upload-status');

    var enabledPacks = [];

    function selectedSet() {
      var checked = root.querySelector('input[name="wpphoto_icon_set"]:checked');
      return checked ? checked.value : 'all';
    }

    function syncPackButton() {
      if (!packBtn) {
        return;
      }
      var s = selectedSet();
      if (!s || s === 'all') {
        packBtn.hidden = true;
        return;
      }
      var isOn = enabledPacks.indexOf(s) !== -1;
      packBtn.hidden = false;
      packBtn.setAttribute('data-wpphoto-pack', s);
      packBtn.setAttribute('data-wpphoto-enabled', isOn ? '1' : '0');
      packBtn.textContent = isOn ? '停用该集' : '整套加入';
    }

    function renderGridItems(items) {
      if (!resultsEl) {
        return;
      }
      if (!Array.isArray(items) || items.length === 0) {
        resultsEl.innerHTML = '';
        if (statusEl) {
          statusEl.textContent = '未找到匹配的商用图标，请尝试更换关键词或切换到「精选」。';
        }
        return;
      }
      resultsEl.innerHTML = items
        .map(function (it) {
          var isOn = Boolean(it.installed);
          var btnLabel = isOn ? '已加入' : '加入';
          var btnCls = isOn ? 'btn btn-ghost btn-sm' : 'btn btn-secondary btn-sm';
          var itemCls = 'wpphoto-picker-grid__item' + (isOn ? ' is-selected' : '');
          return (
            '<div class="' + itemCls + '" data-wpphoto-icon-tile="' + core.escapeText(it.fqn) + '">' +
            '<img src="' + core.escapeText(it.svg_url) + '" width="24" height="24" alt="' + core.escapeText(it.label) + '" loading="lazy">' +
            '<span>' + core.escapeText(it.label) + '</span>' +
            '<span class="wpphoto-picker-grid__lic">' + core.escapeText((it.set_name || it.set) + ' · ' + it.license) + '</span>' +
            '<button type="button" class="' + btnCls + '" data-wpphoto-toggle-icon="' + core.escapeText(it.fqn) +
            '" data-wpphoto-set="' + core.escapeText(it.set) +
            '" data-wpphoto-icon="' + core.escapeText(it.icon) +
            '" data-wpphoto-label="' + core.escapeText(it.label) +
            '" data-wpphoto-installed="' + (isOn ? '1' : '0') + '">' + btnLabel + '</button>' +
            '</div>'
          );
        })
        .join('');
    }

    function loadIcons() {
      if (!resultsEl) {
        return;
      }
      var q = searchInput ? searchInput.value.trim() : '';
      var setVal = selectedSet();
      syncPackButton();
      if (statusEl) {
        statusEl.textContent = q ? '正在检索可商用矢量图标' : '正在加载精选图标';
      }
      if (searchBtn && q) {
        core.setButtonBusy(searchBtn, true, '搜索中');
      }
      var params = new URLSearchParams();
      params.set('limit', '24');
      if (q) {
        params.set('q', q);
      }
      if (setVal && setVal !== 'all') {
        params.set('set', setVal);
      }
      core
        .restFetch('/icons/search?' + params.toString(), { method: 'GET' })
        .then(function (data) {
          if (searchBtn) {
            core.setButtonBusy(searchBtn, false, '', '搜索图标');
          }
          var items = data && Array.isArray(data.items) ? data.items : [];
          renderGridItems(items);
          if (statusEl && items.length > 0) {
            statusEl.textContent = q
              ? '找到 ' + items.length + ' 枚可商用图标，点击即可加入编辑器图标库。'
              : '已展示 ' + items.length + ' 枚常用精选图标，可点击单枚加入或输入关键词搜索 28 万枚图标。';
          }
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

    function refreshInstalledList() {
      return core.restFetch('/icons/state', { method: 'GET' }).then(function (data) {
        if (!data) {
          return;
        }
        enabledPacks = Array.isArray(data.packs) ? data.packs : [];
        syncPackButton();
        var icons = Array.isArray(data.icons) ? data.icons : [];
        if (countPill) {
          countPill.textContent = icons.length + ' 枚';
        }
        if (!installedWrap) {
          return;
        }
        if (icons.length === 0) {
          installedWrap.innerHTML =
            '<p class="description">尚未加入任何图标，可在「发现图标」点选启用或拖入本地 SVG 图标包。</p>';
          return;
        }
        installedWrap.innerHTML =
          '<div class="wpphoto-picker-grid" id="wpphoto-lib-installed-grid">' +
          icons
            .map(function (it) {
              var setLabel = it.set ? it.set.charAt(0).toUpperCase() + it.set.slice(1) : '墨图图标';
              return (
                '<div class="wpphoto-picker-grid__item" data-wpphoto-installed-item="' + core.escapeText(it.name) + '">' +
                (it.svg || '') +
                '<span>' + core.escapeText(it.label || it.icon) + '</span>' +
                '<span class="wpphoto-picker-grid__lic">' + core.escapeText(setLabel) + '</span>' +
                '<button type="button" class="btn btn-ghost btn-sm" data-wpphoto-remove-icon="' + core.escapeText(it.name) + '">移除</button>' +
                '</div>'
              );
            })
            .join('') +
          '</div>';
      });
    }

    function uploadSvgOrZip(fileList) {
      if (!fileList || fileList.length === 0) {
        return;
      }
      var fd = new FormData();
      for (var i = 0; i < fileList.length; i += 1) {
        fd.append('files[]', fileList[i], fileList[i].name);
      }
      if (uploadStatus) {
        uploadStatus.textContent = '正在解析并安全净化矢量图标';
      }
      var base = (core.cfg.restBase || '/wp-json/wpphoto/v1').replace(/\/$/, '');
      window
        .fetch(base + '/package/inspect', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'X-WP-Nonce': core.cfg.restNonce || '' },
          body: fd,
        })
        .then(function (res) {
          return res.json().then(function (data) {
            if (!res.ok) {
              throw new Error((data && data.message) || '暂时无法解析图标文件。');
            }
            return data;
          });
        })
        .then(function (inspected) {
          if (!inspected || !inspected.token) {
            throw new Error('未识别出有效的矢量图标文件。');
          }
          return core.restFetch('/package/apply', {
            method: 'POST',
            body: JSON.stringify({ token: inspected.token, target: 'icons' }),
          });
        })
        .then(function (applied) {
          var cnt = (applied && applied.registered_count) || 0;
          if (uploadStatus) {
            uploadStatus.textContent = '已成功将 ' + cnt + ' 枚矢量图标加入编辑器「墨图图标」分类。';
          }
          core.notify('已导入 ' + cnt + ' 枚矢量图标至编辑器图标库。');
          refreshInstalledList();
        })
        .catch(function (err) {
          if (uploadStatus) {
            uploadStatus.textContent = (err && err.message) || '导入图标失败，请确认文件为有效 SVG 或 ZIP 压缩包。';
          }
          core.notify((err && err.message) || '导入图标失败。', 'bad');
        });
    }

    if (searchBtn) {
      searchBtn.addEventListener('click', loadIcons);
    }
    if (searchInput) {
      searchInput.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter') {
          ev.preventDefault();
          loadIcons();
        }
      });
    }
    root.querySelectorAll('input[name="wpphoto_icon_set"]').forEach(function (radio) {
      radio.addEventListener('change', loadIcons);
    });

    if (uploadInput) {
      uploadInput.addEventListener('change', function () {
        uploadSvgOrZip(uploadInput.files);
        uploadInput.value = '';
      });
    }
    if (dropzone) {
      ['dragenter', 'dragover'].forEach(function (evName) {
        dropzone.addEventListener(evName, function (ev) {
          ev.preventDefault();
          dropzone.classList.add('is-dragover');
        });
      });
      ['dragleave', 'drop'].forEach(function (evName) {
        dropzone.addEventListener(evName, function (ev) {
          ev.preventDefault();
          dropzone.classList.remove('is-dragover');
          if (evName === 'drop' && ev.dataTransfer && ev.dataTransfer.files) {
            uploadSvgOrZip(ev.dataTransfer.files);
          }
        });
      });
    }

    root.addEventListener('click', function (ev) {
      var pBtn = ev.target && ev.target.closest ? ev.target.closest('[data-wpphoto-pack]') : null;
      if (pBtn) {
        ev.preventDefault();
        var pack = pBtn.getAttribute('data-wpphoto-pack') || '';
        var enabled = pBtn.getAttribute('data-wpphoto-enabled') === '1';
        var nextEnable = !enabled;
        core.setButtonBusy(pBtn, true, nextEnable ? '加入中' : '停用中');
        core
          .restFetch('/icons/pack', {
            method: 'POST',
            body: JSON.stringify({ pack: pack, enable: nextEnable }),
          })
          .then(function () {
            core.notify(nextEnable ? '该图标集已加入编辑器图标库。' : '已停用该精选图标集。');
            return refreshInstalledList().then(loadIcons);
          })
          .catch(function (err) {
            core.setButtonBusy(pBtn, false, '', enabled ? '停用该集' : '整套加入');
            core.notify((err && err.message) || '暂时无法更新图标集，请稍后重试。', 'bad');
          });
        return;
      }

      var toggleBtn = ev.target && ev.target.closest ? ev.target.closest('[data-wpphoto-toggle-icon]') : null;
      if (toggleBtn) {
        ev.preventDefault();
        var fqn = toggleBtn.getAttribute('data-wpphoto-toggle-icon') || '';
        var isInstalled = toggleBtn.getAttribute('data-wpphoto-installed') === '1';
        var tile = toggleBtn.closest('[data-wpphoto-icon-tile]');
        if (isInstalled) {
          core.setButtonBusy(toggleBtn, true, '移除中');
          core
            .restFetch('/icons/remove', { method: 'POST', body: JSON.stringify({ name: fqn }) })
            .then(function () {
              core.setButtonBusy(toggleBtn, false, '', '加入');
              toggleBtn.className = 'btn btn-secondary btn-sm';
              toggleBtn.setAttribute('data-wpphoto-installed', '0');
              if (tile) { tile.classList.remove('is-selected'); }
              core.notify('已从编辑器图标库移除。');
            })
            .catch(function (err) {
              core.setButtonBusy(toggleBtn, false, '', '已加入');
              core.notify((err && err.message) || '移除失败。', 'bad');
            });
        } else {
          var set = toggleBtn.getAttribute('data-wpphoto-set') || '';
          var icon = toggleBtn.getAttribute('data-wpphoto-icon') || '';
          var label = toggleBtn.getAttribute('data-wpphoto-label') || icon;
          core.setButtonBusy(toggleBtn, true, '加入中');
          core
            .restFetch('/icons/install', { method: 'POST', body: JSON.stringify({ set: set, icon: icon, label: label }) })
            .then(function () {
              core.setButtonBusy(toggleBtn, false, '', '已加入');
              toggleBtn.className = 'btn btn-ghost btn-sm';
              toggleBtn.setAttribute('data-wpphoto-installed', '1');
              if (tile) { tile.classList.add('is-selected'); }
              core.notify('已加入编辑器图标库。');
            })
            .catch(function (err) {
              core.setButtonBusy(toggleBtn, false, '', '加入');
              core.notify((err && err.message) || '暂时无法加入该图标。', 'bad');
            });
        }
        return;
      }

      var removeBtn = ev.target && ev.target.closest ? ev.target.closest('[data-wpphoto-remove-icon]') : null;
      if (removeBtn) {
        ev.preventDefault();
        var rmFqn = removeBtn.getAttribute('data-wpphoto-remove-icon') || '';
        core.setButtonBusy(removeBtn, true, '移除中');
        core
          .restFetch('/icons/remove', { method: 'POST', body: JSON.stringify({ name: rmFqn }) })
          .then(function () {
            core.notify('已从站点图标库移除该图标。');
            refreshInstalledList();
          })
          .catch(function (err) {
            core.setButtonBusy(removeBtn, false, '', '移除');
            core.notify((err && err.message) || '移除失败。', 'bad');
          });
      }
    });

    refreshInstalledList().then(function () {
      if (resultsEl) {
        loadIcons();
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initIconsLibrary);
  } else {
    initIconsLibrary();
  }
})();
