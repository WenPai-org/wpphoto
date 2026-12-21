/**
 * WPPhoto (文派图库) Tab 4 (`工具` -> `工具包入库`) MotuCloud ZIP & batch package recognizer UI.
 *
 * Sends dropped ZIP / media / SVG files to `POST /wpphoto/v1/package/inspect`,
 * displays auto-detected package type (`图标包` / `矢量集` / `图片包`) and file manifest,
 * and triggers 1-click apply (`POST /wpphoto/v1/package/apply`).
 */
(function () {
  'use strict';

  var core = window.WPPhotoAdmin;
  if (!core) {
    return;
  }

  function initPackageImporter() {
    var root = document.querySelector('[data-wpphoto-package-importer]');
    if (!root) {
      return;
    }

    var dropzone = document.getElementById('wpphoto-pkg-dropzone');
    var fileInput = document.getElementById('wpphoto-pkg-files');
    var statusEl = document.getElementById('wpphoto-pkg-status');
    var summaryEl = document.getElementById('wpphoto-pkg-summary');
    var actionsEl = document.getElementById('wpphoto-pkg-actions');
    var primaryBtn = document.getElementById('wpphoto-pkg-apply-primary');
    var secondaryBtn = document.getElementById('wpphoto-pkg-apply-secondary');
    var clearBtn = document.getElementById('wpphoto-pkg-clear');

    var staged = null;

    function clearStage() {
      staged = null;
      if (summaryEl) {
        summaryEl.hidden = true;
        summaryEl.innerHTML = '';
      }
      if (actionsEl) {
        actionsEl.hidden = true;
      }
      if (statusEl) {
        statusEl.textContent = '';
      }
    }

    function renderStaged(data) {
      staged = data;
      if (!summaryEl || !actionsEl) {
        return;
      }
      var files = Array.isArray(data.files) ? data.files : [];
      var rowsHtml = '';

      // Header summary row
      var headThumb = data.favicon && data.favicon.png_preview
        ? '<img class="wpphoto-batch-list__thumb" src="' + core.escapeText(data.favicon.png_preview) + '" alt="图标预览">'
        : '';
      var headDesc = data.package_name + ' · 共识别 ' + data.file_count + ' 个文件';
      if (data.truncated) {
        headDesc += '（已按当前上限截断，原包 ' + data.total_detected + ' 个文件）';
      }
      rowsHtml +=
        '<div class="wpphoto-batch-list__row">' +
        '<div class="wpphoto-batch-list__lead">' +
        (headThumb ? '<span class="wpphoto-batch-list__thumb-btn">' + headThumb + '</span>' : '') +
        '<div><span class="wpphoto-picker-grid__title">' + core.escapeText(data.type_label) + '</span>' +
        '<div class="wpphoto-picker-grid__meta">' + core.escapeText(headDesc) + '</div></div></div>' +
        (data.type_pill_html || '<span class="wpphoto-picker-grid__meta">' + core.escapeText(data.type_pill) + '</span>') +
        '</div>';

      // Up to 12 itemized file rows for crisp scanning
      var previewList = files.slice(0, 12);
      rowsHtml += previewList
        .map(function (f) {
          var meta = core.formatBytes(f.bytes || 0);
          if (f.width && f.height) {
            meta += ' · ' + f.width + '×' + f.height;
          }
          return (
            '<div class="wpphoto-batch-list__row">' +
            '<span class="wpphoto-picker-grid__title">' + core.escapeText(f.name) + '</span>' +
            '<span class="wpphoto-picker-grid__meta">' + core.escapeText(meta) + '</span>' +
            '</div>'
          );
        })
        .join('');

      if (files.length > 12) {
        rowsHtml +=
          '<div class="wpphoto-batch-list__row">' +
          '<span class="wpphoto-picker-grid__meta">其余 ' + (files.length - 12) + ' 个文件将在点击导入时一并处理。</span>' +
          '</div>';
      }

      summaryEl.innerHTML = rowsHtml;
      summaryEl.hidden = false;
      actionsEl.hidden = false;

      if (primaryBtn) {
        primaryBtn.disabled = false;
        if (data.type === 'favicon_kit') {
          primaryBtn.textContent = '一键设为站点图标';
          primaryBtn.setAttribute('data-target', 'favicon');
        } else if (data.type === 'svg_pack') {
          primaryBtn.textContent = '加入编辑器图标库';
          primaryBtn.setAttribute('data-target', 'icons');
        } else {
          primaryBtn.textContent = '全部存入媒体库';
          primaryBtn.setAttribute('data-target', 'media');
        }
      }
      if (secondaryBtn) {
        if (data.type === 'svg_pack') {
          secondaryBtn.hidden = false;
          secondaryBtn.disabled = false;
          secondaryBtn.textContent = '改为存入媒体库';
          secondaryBtn.setAttribute('data-target', 'media');
        } else {
          secondaryBtn.hidden = true;
        }
      }
      if (statusEl) {
        statusEl.textContent = '已自动识别为「' + data.type_label + '」，请确认文件清单后点击下方按钮一键入库。';
      }
    }

    function inspectFiles(fileList) {
      if (!fileList || fileList.length === 0) {
        return;
      }
      var fd = new FormData();
      for (var i = 0; i < fileList.length; i += 1) {
        fd.append('files[]', fileList[i], fileList[i].name);
      }
      if (statusEl) {
        statusEl.textContent = '正在解包识别文件类型与尺寸';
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
              throw new Error((data && data.message) || '文件包识别失败。');
            }
            return data;
          });
        })
        .then(function (data) {
          renderStaged(data);
        })
        .catch(function (err) {
          clearStage();
          if (statusEl) {
            statusEl.textContent = (err && err.message) || '文件包识别失败，请检查文件格式。';
          }
          core.notify((err && err.message) || '文件包识别失败。', 'bad');
        });
    }

    function executeApply(btn) {
      if (!staged || !staged.token || !btn) {
        return;
      }
      var target = btn.getAttribute('data-target') || 'media';
      var origLabel = btn.textContent;
      core.setButtonBusy(btn, true, '正在导入');
      core
        .restFetch('/package/apply', {
          method: 'POST',
          body: JSON.stringify({ token: staged.token, target: target }),
        })
        .then(function (res) {
          core.setButtonBusy(btn, false, '', origLabel);
          var msg = '已完成导入。';
          if (target === 'favicon') {
            msg = '站点图标套装已成功应用到当前网站。';
          } else if (target === 'icons') {
            msg = '已将 ' + ((res && res.registered_count) || 0) + ' 枚矢量图标加入编辑器「墨图图标」分类。';
          } else if (res && res.offloaded_count > 0) {
            msg = '已将 ' + res.imported_count + ' 个文件存入媒体库，其中 ' + res.offloaded_count + ' 个已自动同步至云存储。';
          } else {
            msg = '已将 ' + ((res && res.imported_count) || 0) + ' 个文件批量存入本站媒体库。';
          }
          clearStage();
          if (statusEl) {
            statusEl.textContent = msg;
          }
          core.notify(msg);
        })
        .catch(function (err) {
          core.setButtonBusy(btn, false, '', origLabel);
          core.notify((err && err.message) || '导入失败，请重新拖入文件包后再试。', 'bad');
        });
    }

    if (fileInput) {
      fileInput.addEventListener('change', function () {
        inspectFiles(fileInput.files);
        fileInput.value = '';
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
            inspectFiles(ev.dataTransfer.files);
          }
        });
      });
    }
    if (primaryBtn) {
      primaryBtn.addEventListener('click', function () { executeApply(primaryBtn); });
    }
    if (secondaryBtn) {
      secondaryBtn.addEventListener('click', function () { executeApply(secondaryBtn); });
    }
    if (clearBtn) {
      clearBtn.addEventListener('click', clearStage);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initPackageImporter);
  } else {
    initPackageImporter();
  }
})();
