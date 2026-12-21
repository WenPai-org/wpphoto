/**
 * WPPhoto (文派图库) Tab 3 (`图标` -> `发现图标` & `本站已启用`) interactive controller.
 *
 * Connects directly to live Motuicons REST v1 proxy endpoints:
 * - `GET /wpphoto/v1/icons/sets` (live commercial-safe icon sets for dropdown)
 * - `GET /wpphoto/v1/icons/search` (inline sanitized SVG search with `q`, `style`, `set`)
 * - `POST /wpphoto/v1/icons/{install,remove}` (tiered daily API quota on remote installs)
 * - Local SVG/ZIP drag-and-drop import into WP 7.2 Core Icons API (0 API quota consumed)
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
    var setSelect = document.getElementById('wpphoto-lib-set-select');
    var quotaEl = document.getElementById('wpphoto-icon-quota-inline');
    var statusEl = document.getElementById('wpphoto-lib-search-status');
    var resultsEl = document.getElementById('wpphoto-lib-search-results');
    var installedWrap = document.getElementById('wpphoto-lib-installed-wrap');
    var countPill = document.getElementById('wpphoto-lib-count-pill');
    var dropzone = document.getElementById('wpphoto-icons-dropzone');
    var uploadInput = document.getElementById('wpphoto-icons-upload');
    var uploadStatus = document.getElementById('wpphoto-icons-upload-status');

    var totalSetsCount = 0;

    function selectedStyle() {
      var checked = root.querySelector('input[name="wpphoto_icon_style"]:checked');
      return checked ? checked.value : 'all';
    }

    function updateQuotaBadge(q) {
      if (!quotaEl || !q) {
        return;
      }
      quotaEl.textContent =
        '今日直装剩余 ' + Number(q.daily_remaining || 0) + ' / ' + Number(q.daily_cap || 10) + ' 枚';
    }

    function formatNumber(n) {
      var num = Number(n) || 0;
      return num >= 1000 ? num.toLocaleString('en-US') : String(num);
    }

    function loadSets() {
      if (!setSelect) {
        return Promise.resolve();
      }
      return core
        .restFetch('/icons/sets?limit=30', { method: 'GET' })
        .then(function (data) {
          var sets = data && Array.isArray(data.sets) ? data.sets : [];
          totalSetsCount = Number((data && data.total_permissive) || sets.length || 0);
          var prev = setSelect.value || '';
          var opts = ['<option value="">全部图标集</option>'];
          sets.forEach(function (s) {
            if (!s || !s.id) {
              return;
            }
            var label = (s.name || s.id) + (s.total ? ' (' + formatNumber(s.total) + ')' : '');
            opts.push(
              '<option value="' + core.escapeText(s.id) + '">' + core.escapeText(label) + '</option>'
            );
          });
          setSelect.innerHTML = opts.join('');
          if (prev) {
            setSelect.value = prev;
          }
        })
        .catch(function () {
          // Keep default "全部图标集" option silently if upstream sets list fails.
        });
    }

    function renderGridItems(items) {
      if (!resultsEl) {
        return;
      }
      if (!Array.isArray(items) || items.length === 0) {
        resultsEl.innerHTML = '';
        if (statusEl) {
          statusEl.textContent = '未找到匹配的矢量图标，请更换关键词或切换风格与图标集。';
        }
        return;
      }
      resultsEl.innerHTML = items
        .map(function (it) {
          var isOn = Boolean(it.installed);
          var btnLabel = isOn ? '已加入' : '加入';
          var btnCls = isOn ? 'btn btn-ghost btn-sm' : 'btn btn-secondary btn-sm';
          var itemCls = 'wpphoto-picker-grid__item' + (isOn ? ' is-selected' : '');
          var graphic = it.svg
            ? '<span class="wpphoto-picker-grid__svg">' + it.svg + '</span>'
            : '<img src="' + core.escapeText(it.svg_url) + '" width="24" height="24" alt="' + core.escapeText(it.label) + '" loading="lazy">';
          var setName = it.set_name || it.set;
          return (
            '<div class="' + itemCls + '" data-wpphoto-icon-tile="' + core.escapeText(it.fqn) + '">' +
            graphic +
            '<span>' + core.escapeText(it.label) + '</span>' +
            '<span class="wpphoto-picker-grid__lic">' + core.escapeText(setName + ' · ' + it.license) + '</span>' +
            '<button type="button" class="' + btnCls + '" data-wpphoto-toggle-icon="' + core.escapeText(it.fqn) +
            '" data-wpphoto-set="' + core.escapeText(it.set) +
            '" data-wpphoto-set-name="' + core.escapeText(setName) +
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
      var styleVal = selectedStyle();
      var setVal = setSelect ? setSelect.value : '';
      if (statusEl) {
        statusEl.textContent = q ? '正在检索墨图爱可矢量图标' : '正在加载热门矢量图标';
      }
      if (searchBtn && q) {
        core.setButtonBusy(searchBtn, true, '搜索中');
      }
      var params = new URLSearchParams();
      params.set('limit', '24');
      if (q) {
        params.set('q', q);
      }
      if (styleVal && styleVal !== 'all') {
        params.set('style', styleVal);
      }
      if (setVal) {
        params.set('set', setVal);
      }
      core
        .restFetch('/icons/search?' + params.toString(), { method: 'GET' })
        .then(function (data) {
          if (searchBtn) {
            core.setButtonBusy(searchBtn, false, '', '搜索');
          }
          if (data && data.icon_quota) {
            updateQuotaBadge(data.icon_quota);
          }
          var items = data && Array.isArray(data.items) ? data.items : [];
          renderGridItems(items);
          if (statusEl && items.length > 0) {
            var setsSuffix = totalSetsCount > 0 ? '，覆盖 ' + totalSetsCount + ' 套开源图标集' : '';
            statusEl.textContent = q
              ? '找到 ' + items.length + ' 枚矢量图标，点击即可加入编辑器图标库。'
              : '已加载 ' + items.length + ' 枚常用矢量图标' + setsSuffix + '；网页下载拖入「本站已启用」不占站内额度。';
          }
        })
        .catch(function (err) {
          if (searchBtn) {
            core.setButtonBusy(searchBtn, false, '', '搜索');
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
        if (data.icon_quota) {
          updateQuotaBadge(data.icon_quota);
        }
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
              var setLabel = it.set_label || it.set || '墨图图标';
              return (
                '<div class="wpphoto-picker-grid__item" data-wpphoto-installed-item="' + core.escapeText(it.name) + '">' +
                '<span class="wpphoto-picker-grid__svg">' + (it.svg || '') + '</span>' +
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
            uploadStatus.textContent = '已成功将 ' + cnt + ' 枚矢量图标加入编辑器「墨图图标」分类（不占站内 API 额度）。';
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
    root.querySelectorAll('input[name="wpphoto_icon_style"]').forEach(function (radio) {
      radio.addEventListener('change', loadIcons);
    });
    if (setSelect) {
      setSelect.addEventListener('change', loadIcons);
    }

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
            .then(function (data) {
              core.setButtonBusy(toggleBtn, false, '', '加入');
              toggleBtn.className = 'btn btn-secondary btn-sm';
              toggleBtn.setAttribute('data-wpphoto-installed', '0');
              if (tile) { tile.classList.remove('is-selected'); }
              if (data && data.icon_quota) { updateQuotaBadge(data.icon_quota); }
              core.notify('已从编辑器图标库移除。');
            })
            .catch(function (err) {
              core.setButtonBusy(toggleBtn, false, '', '已加入');
              core.notify((err && err.message) || '移除失败。', 'bad');
            });
        } else {
          var set = toggleBtn.getAttribute('data-wpphoto-set') || '';
          var setName = toggleBtn.getAttribute('data-wpphoto-set-name') || '';
          var icon = toggleBtn.getAttribute('data-wpphoto-icon') || '';
          var label = toggleBtn.getAttribute('data-wpphoto-label') || icon;
          core.setButtonBusy(toggleBtn, true, '加入中');
          core
            .restFetch('/icons/install', {
              method: 'POST',
              body: JSON.stringify({ set: set, set_name: setName, icon: icon, label: label }),
            })
            .then(function (data) {
              core.setButtonBusy(toggleBtn, false, '', '已加入');
              toggleBtn.className = 'btn btn-ghost btn-sm';
              toggleBtn.setAttribute('data-wpphoto-installed', '1');
              if (tile) { tile.classList.add('is-selected'); }
              if (data && data.icon_quota) { updateQuotaBadge(data.icon_quota); }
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

    if (resultsEl) {
      Promise.all([loadSets(), refreshInstalledList()]).then(loadIcons);
    } else {
      refreshInstalledList();
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initIconsLibrary);
  } else {
    initIconsLibrary();
  }
})();
