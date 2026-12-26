/**
 * WPPhoto (文派图库) Tab 3 (`图标` -> `发现图标` & `本站已启用`) interactive controller.
 *
 * Connects directly to live Motuicons REST v1 proxy endpoints:
 * - `GET /wpphoto/v1/icons/sets` (live commercial-safe icon sets for dropdown)
 * - `GET /wpphoto/v1/icons/search` (inline sanitized SVG search, 60 items = 10x6 seamless hairline grid)
 * - Click-cell direct toggle into WordPress 7.2 Core Icons API (`POST /icons/{install,remove}`)
 * - Unrestricted local SVG / web ZIP drag-and-drop import (0 API quota consumed)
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
        '今日剩余 ' + Number(q.daily_remaining || 0) + ' / ' + Number(q.daily_cap || 10) + ' 枚';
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
          // Keep default option silently if upstream sets list fails.
        });
    }

    function renderGridItems(items) {
      if (!resultsEl) {
        return;
      }
      if (!Array.isArray(items) || items.length === 0) {
        resultsEl.innerHTML =
          '<div class="wpphoto-picker-iconwall__empty">未找到匹配的矢量图标，请更换关键词或切换风格与图标集。</div>';
        if (statusEl) {
          statusEl.textContent = '未找到匹配图标。';
        }
        return;
      }
      resultsEl.innerHTML = items
        .map(function (it) {
          var isOn = Boolean(it.installed);
          var cellCls = 'wpphoto-picker-iconcell' + (isOn ? ' is-selected' : '');
          var actText = isOn ? '已加入' : '+ 加入';
          var graphic = it.svg
            ? '<span class="wpphoto-picker-grid__svg">' + it.svg + '</span>'
            : '<img src="' + core.escapeText(it.svg_url) + '" width="24" height="24" alt="" loading="lazy">';
          var setName = it.set_name || it.set;
          var tip = it.label + ' · ' + setName + ' (' + (it.license || 'MIT') + ')';
          return (
            '<button type="button" class="' + cellCls + '" title="' + core.escapeText(tip) + '"' +
            ' data-wpphoto-toggle-icon="' + core.escapeText(it.fqn) + '"' +
            ' data-wpphoto-set="' + core.escapeText(it.set) + '"' +
            ' data-wpphoto-set-name="' + core.escapeText(setName) + '"' +
            ' data-wpphoto-icon="' + core.escapeText(it.icon) + '"' +
            ' data-wpphoto-label="' + core.escapeText(it.label) + '"' +
            ' data-wpphoto-installed="' + (isOn ? '1' : '0') + '">' +
            '<span class="wpphoto-picker-iconcell__act">' + actText + '</span>' +
            graphic +
            '<span class="wpphoto-picker-iconcell__name">' + core.escapeText(it.label) + '</span>' +
            '<span class="wpphoto-picker-grid__lic">' + core.escapeText(setName) + '</span>' +
            '</button>'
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
        statusEl.textContent = q ? '正在检索开源矢量图标' : '正在加载常用开源图标';
      }
      if (searchBtn && q) {
        core.setButtonBusy(searchBtn, true, '搜索中');
      }
      var params = new URLSearchParams();
      params.set('limit', '60');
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
              ? '找到 ' + items.length + ' 枚矢量图标，点击图标格子即可加入或移除。'
              : '已展示 ' + items.length + ' 枚常用矢量图标' + setsSuffix + '，点击格子即刻加入编辑器。';
          }
        })
        .catch(function (err) {
          if (searchBtn) {
            core.setButtonBusy(searchBtn, false, '', '搜索');
          }
          var errMsg = (err && err.message) || '暂时无法检索在线图标，请稍后重试。';
          if (statusEl) {
            statusEl.textContent = errMsg;
          }
          if (resultsEl) {
            resultsEl.innerHTML =
              '<div class="wpphoto-picker-iconwall__empty">' + core.escapeText(errMsg) + '</div>';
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
            '<div class="wenpai-empty"><p class="wenpai-empty__text">尚未加入任何图标</p><p class="wenpai-empty__meta">可在「发现图标」点选启用或拖入本地 SVG 图标包。</p></div>';
          return;
        }
        installedWrap.innerHTML =
          '<div class="wpphoto-picker-iconwall" id="wpphoto-lib-installed-grid">' +
          icons
            .map(function (it) {
              var setLabel = it.set_label || it.set || '墨图图标';
              var lbl = it.label || it.icon;
              return (
                '<button type="button" class="wpphoto-picker-iconcell is-selected"' +
                ' data-wpphoto-installed-item="' + core.escapeText(it.name) + '"' +
                ' data-wpphoto-remove-icon="' + core.escapeText(it.name) + '"' +
                ' title="' + core.escapeText(lbl + ' · ' + setLabel) + '">' +
                '<span class="wpphoto-picker-iconcell__act">移除</span>' +
                '<span class="wpphoto-picker-grid__svg">' + (it.svg || '') + '</span>' +
                '<span class="wpphoto-picker-iconcell__name">' + core.escapeText(lbl) + '</span>' +
                '<span class="wpphoto-picker-grid__lic">' + core.escapeText(setLabel) + '</span>' +
                '</button>'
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
      var cell = ev.target && ev.target.closest ? ev.target.closest('[data-wpphoto-toggle-icon]') : null;
      if (cell) {
        ev.preventDefault();
        if (cell.disabled) {
          return;
        }
        var fqn = cell.getAttribute('data-wpphoto-toggle-icon') || '';
        var isInstalled = cell.getAttribute('data-wpphoto-installed') === '1';
        var actEl = cell.querySelector('.wpphoto-picker-iconcell__act');
        cell.disabled = true;
        if (actEl) { actEl.textContent = isInstalled ? '移除中' : '加入中'; }
        if (isInstalled) {
          core
            .restFetch('/icons/remove', { method: 'POST', body: JSON.stringify({ name: fqn }) })
            .then(function (data) {
              cell.disabled = false;
              cell.setAttribute('data-wpphoto-installed', '0');
              cell.classList.remove('is-selected');
              if (actEl) { actEl.textContent = '+ 加入'; }
              if (data && data.icon_quota) { updateQuotaBadge(data.icon_quota); }
              core.notify('已从编辑器图标库移除。');
            })
            .catch(function (err) {
              cell.disabled = false;
              if (actEl) { actEl.textContent = '已加入'; }
              core.notify((err && err.message) || '移除失败。', 'bad');
            });
        } else {
          var set = cell.getAttribute('data-wpphoto-set') || '';
          var setName = cell.getAttribute('data-wpphoto-set-name') || '';
          var icon = cell.getAttribute('data-wpphoto-icon') || '';
          var label = cell.getAttribute('data-wpphoto-label') || icon;
          core
            .restFetch('/icons/install', {
              method: 'POST',
              body: JSON.stringify({ set: set, set_name: setName, icon: icon, label: label }),
            })
            .then(function (data) {
              cell.disabled = false;
              cell.setAttribute('data-wpphoto-installed', '1');
              cell.classList.add('is-selected');
              if (actEl) { actEl.textContent = '已加入'; }
              if (data && data.icon_quota) { updateQuotaBadge(data.icon_quota); }
              core.notify('已加入编辑器图标库。');
            })
            .catch(function (err) {
              cell.disabled = false;
              if (actEl) { actEl.textContent = '+ 加入'; }
              core.notify((err && err.message) || '暂时无法加入该图标。', 'bad');
            });
        }
        return;
      }

      var rmCell = ev.target && ev.target.closest ? ev.target.closest('[data-wpphoto-remove-icon]') : null;
      if (rmCell) {
        ev.preventDefault();
        if (rmCell.disabled) {
          return;
        }
        var rmFqn = rmCell.getAttribute('data-wpphoto-remove-icon') || '';
        var rmAct = rmCell.querySelector('.wpphoto-picker-iconcell__act');
        rmCell.disabled = true;
        if (rmAct) { rmAct.textContent = '移除中'; }
        core
          .restFetch('/icons/remove', { method: 'POST', body: JSON.stringify({ name: rmFqn }) })
          .then(function () {
            core.notify('已从站点图标库移除该图标。');
            refreshInstalledList();
          })
          .catch(function (err) {
            rmCell.disabled = false;
            if (rmAct) { rmAct.textContent = '移除'; }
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
