/**
 * WPPhoto (文派图库) Tab 2 (`图标` -> `站点图标`) simplified ZIP importer & live preview controller.
 *
 * Accepts `motucloud_favicon_kit.zip` (parsed server-side via `/wpphoto/v1/package/inspect`)
 * or a single PNG/SVG/WebP/JPEG image, updates browser-tab preview and theme color,
 * and applies directly to WordPress site icon via `/wpphoto/v1/package/apply` or `/wpphoto/v1/site-icon`.
 */
(function () {
  'use strict';

  var core = window.WPPhotoAdmin;
  if (!core) {
    return;
  }
  var cfg = core.cfg;

  function initFaviconImporter() {
    var studio = document.querySelector('[data-wpphoto-favicon-studio]');
    if (!studio) {
      return;
    }

    var dropzone = document.getElementById('wpphoto-favicon-dropzone');
    var fileInput = document.getElementById('wpphoto-favicon-file');
    var parseStatus = document.getElementById('wpphoto-favicon-parse-status');
    var colorPicker = document.getElementById('wpphoto-favicon-color-picker');
    var colorHex = document.getElementById('wpphoto-favicon-color-hex');
    var svgToggle = document.getElementById('wpphoto-favicon-svg-toggle');
    var hero = document.getElementById('wpphoto-favicon-hero');
    var mini = document.getElementById('wpphoto-favicon-mini');
    var statusPill = document.getElementById('wpphoto-favicon-status-pill');
    var feedback = document.getElementById('wpphoto-favicon-feedback');
    var applyBtn = document.getElementById('wpphoto-favicon-apply-btn');
    var cravatarBtn = document.getElementById('wpphoto-cravatar-check-btn');
    var cravatarDomain = document.getElementById('wpphoto-cravatar-domain');
    var cravatarResult = document.getElementById('wpphoto-cravatar-result');

    var state = {
      mode: 'none', // 'zip' | 'single'
      token: '',
      pngDataUrl: '',
      svgMarkup: '',
      themeColor: (colorHex && colorHex.value) || '#3858E9',
      sourceLabel: '',
    };

    function normalizeHex(raw) {
      var s = String(raw || '').trim();
      return /^#[0-9A-Fa-f]{6}$/.test(s) ? s.toUpperCase() : '';
    }

    function updateMetaList(sourceText, svgText, hexText) {
      var list = document.getElementById('wpphoto-favicon-meta-list');
      if (!list) {
        return;
      }
      var vals = list.querySelectorAll('.wenpai-status-list__val, dd');
      if (vals[0] && sourceText) {
        vals[0].textContent = sourceText;
      }
      if (vals[1] && svgText) {
        vals[1].textContent = svgText;
      }
      if (vals[2] && hexText) {
        vals[2].textContent = hexText;
      }
    }

    function renderPreview(previewSrc) {
      if (!previewSrc) {
        return;
      }
      if (hero) {
        hero.innerHTML = '<img src="' + core.escapeText(previewSrc) + '" alt="站点图标预览" width="96" height="96">';
      }
      if (mini) {
        mini.innerHTML = '<img src="' + core.escapeText(previewSrc) + '" alt="" width="16" height="16">';
      }
      if (applyBtn) {
        applyBtn.disabled = false;
      }
    }

    function rasterizeTo512Png(imgUrl) {
      return new Promise(function (resolve, reject) {
        var img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = function () {
          var canvas = document.createElement('canvas');
          canvas.width = 512;
          canvas.height = 512;
          var ctx = canvas.getContext('2d');
          var side = Math.min(img.naturalWidth || 512, img.naturalHeight || 512);
          var sx = Math.max(0, Math.floor(((img.naturalWidth || side) - side) / 2));
          var sy = Math.max(0, Math.floor(((img.naturalHeight || side) - side) / 2));
          ctx.drawImage(img, sx, sy, side, side, 0, 0, 512, 512);
          resolve(canvas.toDataURL('image/png'));
        };
        img.onerror = function () {
          reject(new Error('暂时无法解析该图片文件，请更换清晰的 PNG 或 SVG 文件。'));
        };
        img.src = imgUrl;
      });
    }

    function handleZipFile(file) {
      var fd = new FormData();
      fd.append('file', file, file.name);
      if (parseStatus) {
        parseStatus.textContent = '正在识别墨图站点图标压缩包';
      }
      var base = (cfg.restBase || '/wp-json/wpphoto/v1').replace(/\/$/, '');
      window
        .fetch(base + '/package/inspect', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'X-WP-Nonce': cfg.restNonce || '' },
          body: fd,
        })
        .then(function (res) {
          return res.json().then(function (data) {
            if (!res.ok) {
              throw new Error((data && data.message) || '压缩包识别失败。');
            }
            return data;
          });
        })
        .then(function (data) {
          if (!data || data.type !== 'favicon_kit' || !data.favicon || !data.favicon.png_preview) {
            throw new Error('该压缩包未识别为站点图标套装，请确认包含 512px PNG 或前往「工具」页导入图片包。');
          }
          state.mode = 'zip';
          state.token = data.token;
          state.pngDataUrl = data.favicon.png_preview;
          state.svgMarkup = data.favicon.svg_markup || '';
          state.sourceLabel = '墨图图标包 · ' + file.name;
          if (data.favicon.theme_color) {
            state.themeColor = data.favicon.theme_color;
            if (colorHex) { colorHex.value = state.themeColor; }
            if (colorPicker) { colorPicker.value = state.themeColor.toLowerCase(); }
          }
          if (svgToggle) {
            svgToggle.checked = Boolean(data.favicon.has_svg);
          }
          renderPreview(state.pngDataUrl);
          updateMetaList(
            state.sourceLabel,
            data.favicon.has_svg ? '已识别矢量 SVG 图标' : '纯 PNG 图标包',
            state.themeColor
          );
          if (parseStatus) {
            parseStatus.textContent = '已识别完整图标套装（共 ' + data.file_count + ' 个文件），确认右侧预览后点击「设为站点图标」即可生效。';
          }
          if (feedback) {
            feedback.textContent = '';
          }
        })
        .catch(function (err) {
          if (parseStatus) {
            parseStatus.textContent = (err && err.message) || '无法识别该压缩包。';
          }
          core.notify((err && err.message) || '无法识别该压缩包。', 'bad');
        });
    }

    function handleSingleImage(file) {
      var isSvg = file.type === 'image/svg+xml' || /\.svg$/i.test(file.name);
      if (parseStatus) {
        parseStatus.textContent = '正在读取并生成 512px 预览';
      }
      var loadPromise = isSvg
        ? file.text().then(function (svgText) {
            var dataUrl = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svgText);
            return rasterizeTo512Png(dataUrl).then(function (png) {
              return { png: png, svg: svgText };
            });
          })
        : new Promise(function (resolve, reject) {
            var reader = new FileReader();
            reader.onload = function (ev) {
              var raw = ev.target && typeof ev.target.result === 'string' ? ev.target.result : '';
              rasterizeTo512Png(raw).then(function (png) { resolve({ png: png, svg: '' }); }, reject);
            };
            reader.onerror = function () { reject(new Error('读取图片失败。')); };
            reader.readAsDataURL(file);
          });

      loadPromise
        .then(function (res) {
          state.mode = 'single';
          state.token = '';
          state.pngDataUrl = res.png;
          state.svgMarkup = res.svg;
          state.sourceLabel = '本地图片 · ' + file.name;
          if (svgToggle) {
            svgToggle.checked = Boolean(res.svg);
          }
          renderPreview(res.png);
          updateMetaList(state.sourceLabel, res.svg ? '已包含矢量 SVG' : '位图 PNG', state.themeColor);
          if (parseStatus) {
            parseStatus.textContent = '已就绪，点击右侧「设为站点图标」即可应用到当前网站。';
          }
        })
        .catch(function (err) {
          if (parseStatus) {
            parseStatus.textContent = (err && err.message) || '图片读取失败。';
          }
        });
    }

    function handleSelectedFile(file) {
      if (!file) {
        return;
      }
      if (/\.zip$/i.test(file.name) || file.type === 'application/zip') {
        handleZipFile(file);
      } else {
        handleSingleImage(file);
      }
    }

    if (fileInput) {
      fileInput.addEventListener('change', function () {
        if (fileInput.files && fileInput.files[0]) {
          handleSelectedFile(fileInput.files[0]);
        }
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
          if (evName === 'drop' && ev.dataTransfer && ev.dataTransfer.files && ev.dataTransfer.files[0]) {
            handleSelectedFile(ev.dataTransfer.files[0]);
          }
        });
      });
    }

    if (cfg.prefillAttachment) {
      rasterizeTo512Png(cfg.prefillAttachment)
        .then(function (png) {
          state.mode = 'single';
          state.pngDataUrl = png;
          state.svgMarkup = '';
          state.sourceLabel = '媒体库已选图片';
          renderPreview(png);
          updateMetaList(state.sourceLabel, '位图 PNG', state.themeColor);
        })
        .catch(function () {});
    }

    if (colorPicker) {
      colorPicker.addEventListener('input', function () {
        var hex = normalizeHex(colorPicker.value);
        if (hex) {
          state.themeColor = hex;
          if (colorHex) { colorHex.value = hex; }
          updateMetaList('', '', hex);
        }
      });
    }
    if (colorHex) {
      colorHex.addEventListener('input', function () {
        var hex = normalizeHex(colorHex.value);
        if (hex) {
          state.themeColor = hex;
          if (colorPicker) { colorPicker.value = hex.toLowerCase(); }
          updateMetaList('', '', hex);
        }
      });
    }

    if (applyBtn) {
      applyBtn.addEventListener('click', function () {
        var includeSvg = !svgToggle || Boolean(svgToggle.checked);
        core.setButtonBusy(applyBtn, true, '正在保存');
        var req =
          state.mode === 'zip' && state.token
            ? core.restFetch('/package/apply', {
                method: 'POST',
                body: JSON.stringify({
                  token: state.token,
                  target: 'favicon',
                  theme_color: state.themeColor,
                  include_svg: includeSvg,
                }),
              })
            : core.restFetch('/site-icon', {
                method: 'POST',
                body: JSON.stringify({
                  png_data_url: state.pngDataUrl,
                  svg_markup: includeSvg ? state.svgMarkup : '',
                  theme_color: state.themeColor,
                }),
              });

        req
          .then(function (res) {
            core.setButtonBusy(applyBtn, false, '', '设为站点图标');
            state.token = '';
            if (statusPill) {
              statusPill.textContent = '已设置';
              statusPill.className = 'pill ok';
            }
            if (feedback) {
              feedback.textContent = '站点图标已保存并应用到当前网站。';
            }
            if (res && res.attachment_id) {
              updateMetaList('已绑定站点图标附件 #' + res.attachment_id, res.has_svg ? '已包含高清矢量图标' : '仅位图', state.themeColor);
            }
            core.notify('站点图标已更新生效。');
          })
          .catch(function (err) {
            core.setButtonBusy(applyBtn, false, '', '设为站点图标');
            if (feedback) {
              feedback.textContent = (err && err.message) || '保存站点图标失败，请重试。';
            }
            core.notify((err && err.message) || '保存站点图标失败。', 'bad');
          });
      });
    }

    if (cravatarBtn) {
      cravatarBtn.addEventListener('click', function () {
        if (cfg.offlineMode || cfg.apiCravatarProbe === false) {
          if (cravatarResult) { cravatarResult.textContent = '当前处于离线模式或已停用在线检测。'; }
          return;
        }
        var rawUrl = cravatarDomain ? cravatarDomain.value.trim() : cfg.siteUrl || '';
        var host = '';
        try {
          host = new URL(rawUrl).hostname;
        } catch (e) {
          host = rawUrl.replace(/^https?:\/\//i, '').split('/')[0];
        }
        if (!host) {
          if (cravatarResult) { cravatarResult.textContent = '请填写有效的网站域名后再试。'; }
          return;
        }
        core.setButtonBusy(cravatarBtn, true, '检测中');
        var probe = new Image();
        var done = function (ok) {
          core.setButtonBusy(cravatarBtn, false, '', '检测同步状态');
          if (cravatarResult) {
            cravatarResult.textContent = ok
              ? '已同步：' + host + ' 图标镜像可正常访问。'
              : '暂未命中初认镜像缓存，本站本地站点图标不受影响。';
          }
        };
        probe.onload = function () { done(true); };
        probe.onerror = function () { done(false); };
        probe.src = 'https://cravatar.com/favicon/' + encodeURIComponent(host) + '?s=64&t=' + Date.now();
      });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initFaviconImporter);
  } else {
    initFaviconImporter();
  }
})();
