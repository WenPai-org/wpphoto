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
          primaryBtn.textContent = '设为图标';
          primaryBtn.setAttribute('data-target', 'favicon');
        } else if (data.type === 'svg_pack') {
          primaryBtn.textContent = '加入图标';
          primaryBtn.setAttribute('data-target', 'icons');
        } else {
          primaryBtn.textContent = '存入媒体';
          primaryBtn.setAttribute('data-target', 'media');
        }
      }
      if (secondaryBtn) {
        if (data.type === 'svg_pack') {
          secondaryBtn.hidden = false;
          secondaryBtn.disabled = false;
          secondaryBtn.textContent = '存入媒体';
          secondaryBtn.setAttribute('data-target', 'media');
        } else {
          secondaryBtn.hidden = true;
        }
      }
      if (statusEl) {
        statusEl.textContent = '已自动识别为「' + data.type_label + '」，请确认文件清单后点击下方按钮开始入库。';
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

  function initSiteAudit() {
    var root = document.querySelector('[data-wpphoto-site-audit]');
    var runBtn = document.getElementById('wpphoto-audit-run');
    var statusEl = document.getElementById('wpphoto-audit-status');
    var resEl = document.getElementById('wpphoto-audit-results');
    if (!root || !runBtn || !resEl) {
      return;
    }

    function renderGroup(title, items, rowRenderer) {
      var html = '<div class="wenpai-stack wenpai-stack--xs"><div class="wpphoto-picker-grid__title">' + core.escapeText(title) + '（' + items.length + '）</div>';
      if (!items.length) {
        html += '<p class="description">未发现异常项。</p></div>';
        return html;
      }
      html += '<div class="wpphoto-batch-list">' + items.map(rowRenderer).join('') + '</div></div>';
      return html;
    }

    runBtn.addEventListener('click', function () {
      core.setButtonBusy(runBtn, true, '体检中');
      if (statusEl) {
        statusEl.textContent = '正在扫描最近已发布内容与本地大图，请稍候';
      }
      core
        .restFetch('/audit/scan', { method: 'POST', body: JSON.stringify({}) })
        .then(function (data) {
          core.setButtonBusy(runBtn, false, '', '重新体检');
          var counts = (data && data.counts) || {};
          if (statusEl) {
            statusEl.textContent =
              '已扫描 ' +
              ((data && data.scanned_posts) || 0) +
              ' 篇内容与 ' +
              ((data && data.scanned_media) || 0) +
              ' 张图片：缺特色图 ' +
              (counts.missing_featured || 0) +
              ' 篇 · 外部热链 ' +
              (counts.external_hotlinks || 0) +
              ' 篇 · 本地大图 ' +
              (counts.oversized_local || 0) +
              ' 张。';
          }

          var blocks = [];
          blocks.push(
            renderGroup('缺少特色图的内容', (data && data.missing_featured) || [], function (it) {
              var act = it.edit_url
                ? '<a class="btn btn-ghost btn-sm" href="' + core.escapeText(it.edit_url) + '" target="_blank" rel="noopener noreferrer">去配图</a>'
                : '';
              return (
                '<div class="wpphoto-batch-list__row">' +
                '<span class="wpphoto-picker-grid__title">' + core.escapeText(it.title) + '</span>' +
                act +
                '</div>'
              );
            })
          );
          blocks.push(
            renderGroup('含外部热链图片的内容', (data && data.external_hotlinks) || [], function (it) {
              var act = it.edit_url
                ? '<a class="btn btn-ghost btn-sm" href="' + core.escapeText(it.edit_url) + '" target="_blank" rel="noopener noreferrer">查看文章</a>'
                : '';
              return (
                '<div class="wpphoto-batch-list__row">' +
                '<div><span class="wpphoto-picker-grid__title">' + core.escapeText(it.title) + '</span>' +
                '<div class="wpphoto-picker-grid__meta">' + core.escapeText((it.count || 1) + ' 处外链 · 示例域名 ' + (it.sampleHost || '-')) + '</div></div>' +
                act +
                '</div>'
              );
            })
          );
          blocks.push(
            renderGroup('体积较大的本地图片', (data && data.oversized_local) || [], function (it) {
              var act = it.edit_url
                ? '<a class="btn btn-ghost btn-sm" href="' + core.escapeText(it.edit_url) + '" target="_blank" rel="noopener noreferrer">查看媒体</a>'
                : '';
              var tag = it.offloaded ? '已上云' : '仅本地';
              return (
                '<div class="wpphoto-batch-list__row">' +
                '<div><span class="wpphoto-picker-grid__title">' + core.escapeText(it.title || '本地图片') + '</span>' +
                '<div class="wpphoto-picker-grid__meta">' + core.escapeText((it.size_text || '') + ' · ' + tag) + '</div></div>' +
                act +
                '</div>'
              );
            })
          );

          var wpsss = (data && data.wpsss) || {};
          var hideLinks = Boolean(core.cfg && core.cfg.hideLinks);
          if ((counts.oversized_local || 0) > 0 && wpsss.state !== 'connected' && (!hideLinks || wpsss.state === 'unconfigured')) {
            var wpsssHref = wpsss.state === 'unconfigured' ? (wpsss.settings_url || '') : (!hideLinks ? (wpsss.install_url || '') : '');
            var wpsssCta = wpsssHref
              ? ' <a href="' + core.escapeText(wpsssHref) + '"' + (wpsss.state === 'unconfigured' ? '' : ' target="_blank" rel="noopener noreferrer"') + '>' +
                (wpsss.state === 'unconfigured' ? '打开文派智储设置' : '了解文派智储 <span aria-hidden="true">↗</span>') +
                '</a>'
              : '';
            blocks.push(
              '<p class="description">发现较多本地大图，建议搭配文派智储自动同步至对象存储以减轻服务器带宽压力。' + wpsssCta + '</p>'
            );
          }

          resEl.innerHTML = '<div class="wenpai-stack">' + blocks.join('') + '</div>';
          resEl.hidden = false;
        })
        .catch(function (err) {
          core.setButtonBusy(runBtn, false, '', '开始体检');
          if (statusEl) {
            statusEl.textContent = (err && err.message) || '暂时无法完成体检，请稍后重试。';
          }
          core.notify((err && err.message) || '体检失败。', 'bad');
        });
    });
  }

  function bootToolbox() {
    initPackageImporter();
    initSiteAudit();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootToolbox);
  } else {
    bootToolbox();
  }
})();
